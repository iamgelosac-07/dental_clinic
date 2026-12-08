<?php
/**
 * Patient Appointment Request Module
 * Location: dental_clinic/frontend/patient/appointments/request.php
 */
require_once __DIR__ . '/../../../backend/config/session.php';
require_once __DIR__ . '/../../../backend/config/database.php';
require_once __DIR__ . '/../../../backend/config/notifications.php';
requirePatientAuth();

$db = getDB();
$userId = get_auth_user_id();

// Resolve patient record
$ptStmt = $db->prepare("SELECT * FROM patients WHERE user_id = ? OR email = ? LIMIT 1");
$ptStmt->execute([$userId, $_SESSION['email'] ?? '']);
$patient = $ptStmt->fetch();

if (!$patient) {
    header("Location: appointments.php");
    exit;
}

$patientId = (int)$patient['id'];

// AJAX: Fetch Available Time Slots for Dentist on Date
if (isset($_GET['ajax']) && $_GET['ajax'] === 'get_slots') {
    header('Content-Type: application/json');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    sync_all_clinic_records();
    $dentistId = (int)($_GET['dentist_id'] ?? 0);
    $date      = $_GET['date'] ?? '';

    if (!$dentistId || empty($date)) {
        echo json_encode(['success' => false, 'message' => 'Dentist and date are required.']);
        exit;
    }

    $dayOfWeek = date('l', strtotime($date));

    // Clinic is closed on Mondays; Open Tuesday to Sunday
    if ($dayOfWeek === 'Monday') {
        echo json_encode([
            'success'   => false,
            'is_closed' => true,
            'day'       => 'Monday',
            'schedule'  => 'Closed on Mondays (Clinic open Tuesday to Sunday, 9:00 AM - 5:00 PM)',
            'message'   => 'The clinic is closed on Mondays. Please select an appointment date from Tuesday to Sunday.',
            'slots'     => []
        ]);
        exit;
    }

    // Get Dentist User details to identify specialization
    $dentistStmt = $db->prepare("SELECT id, full_name, email FROM users WHERE id = ? LIMIT 1");
    $dentistStmt->execute([$dentistId]);
    $dentistUser = $dentistStmt->fetch(PDO::FETCH_ASSOC);

    $dentistName = $dentistUser ? $dentistUser['full_name'] : '';
    $isEndodontist = (stripos($dentistName, 'endo') !== false || $dentistId === 3);
    $isOrthodontist = (stripos($dentistName, 'ortho') !== false || $dentistId === 2);

    // 1. Check Dentist Schedule for this Day of Week
    $schedStmt = $db->prepare("
        SELECT * FROM dentist_schedules 
        WHERE dentist_id = ? AND day_of_week = ? AND is_active = 1 
        LIMIT 1
    ");
    $schedStmt->execute([$dentistId, $dayOfWeek]);
    $schedule = $schedStmt->fetch();

    // 2. Fetch Existing Booked Appointments for this Dentist on this Date
    $bookedStmt = $db->prepare("
        SELECT start_time, end_time, appointment_code, dentist_id 
        FROM appointments 
        WHERE dentist_id = ?
          AND appointment_date = ? 
          AND status NOT IN ('Cancelled', 'Rejected')
    ");
    $bookedStmt->execute([$dentistId, $date]);
    $bookedAppointments = $bookedStmt->fetchAll(PDO::FETCH_ASSOC);

    $scheduleText = "Clinic Hours: 9:00 AM - 5:00 PM";
    $definedSlots = [];

    if ($isEndodontist) {
        // Endodontist: 1-hour ratio from 9:00 AM to 5:00 PM
        // Lunch break: 12:00 PM - 12:30 PM
        // Resume appointment: 12:30 PM - 1:30 PM, 1:30 PM - 2:30 PM
        // Afternoon break: 2:30 PM - 3:00 PM
        // Resume next appointment: 3:00 PM - 4:00 PM, 4:00 PM - 5:00 PM
        $scheduleText = "Operating: 9:00 AM - 5:00 PM (1-Hr Ratio • Lunch: 12:00 PM - 12:30 PM • Break: 2:30 PM - 3:00 PM)";
        $definedSlots = [
            ['start' => '09:00:00', 'end' => '10:00:00'],
            ['start' => '10:00:00', 'end' => '11:00:00'],
            ['start' => '11:00:00', 'end' => '12:00:00'],
            ['start' => '12:00:00', 'end' => '12:30:00', 'is_break' => true, 'break_label' => 'Lunch Break'],
            ['start' => '12:30:00', 'end' => '13:30:00'],
            ['start' => '13:30:00', 'end' => '14:30:00'],
            ['start' => '14:30:00', 'end' => '15:00:00', 'is_break' => true, 'break_label' => 'Break Time'],
            ['start' => '15:00:00', 'end' => '16:00:00'],
            ['start' => '16:00:00', 'end' => '17:00:00'],
        ];
    } elseif ($isOrthodontist) {
        // Orthodontist: 1-hour ratio from 9:00 AM to 5:00 PM
        // Lunch break: 11:30 AM - 12:30 PM
        // Afternoon break: 3:30 PM - 4:00 PM
        $scheduleText = "Operating: 9:00 AM - 5:00 PM (1-Hr Ratio • Lunch: 11:30 AM - 12:30 PM • Break: 3:30 PM - 4:00 PM)";
        $definedSlots = [
            ['start' => '09:00:00', 'end' => '10:00:00'],
            ['start' => '10:00:00', 'end' => '11:00:00'],
            ['start' => '11:30:00', 'end' => '12:30:00', 'is_break' => true, 'break_label' => 'Lunch Break'],
            ['start' => '12:30:00', 'end' => '13:30:00'],
            ['start' => '13:30:00', 'end' => '14:30:00'],
            ['start' => '14:30:00', 'end' => '15:30:00'],
            ['start' => '15:30:00', 'end' => '16:00:00', 'is_break' => true, 'break_label' => 'Break Time'],
            ['start' => '16:00:00', 'end' => '17:00:00'],
        ];
    } else {
        $startTimeStr = $schedule ? $schedule['start_time'] : '09:00:00';
        $endTimeStr   = $schedule ? $schedule['end_time'] : '17:00:00';
        $slotMinutes  = $schedule ? (int)$schedule['slot_duration_minutes'] : 60;
        $breakStart   = $schedule['break_start'] ?? '12:00:00';
        $breakEnd     = $schedule['break_end'] ?? '13:00:00';

        $scheduleText = $schedule ? "Operating: " . date('h:i A', strtotime($startTimeStr)) . " - " . date('h:i A', strtotime($endTimeStr)) : "Default Clinic Hours: 9:00 AM - 5:00 PM";

        $current = strtotime($date . ' ' . $startTimeStr);
        $endLimit = strtotime($date . ' ' . $endTimeStr);

        while (($current + ($slotMinutes * 60)) <= $endLimit) {
            $slotStart = date('H:i:s', $current);
            $slotEnd   = date('H:i:s', $current + ($slotMinutes * 60));
            $isLunch   = ($slotStart >= $breakStart && $slotStart < $breakEnd);

            if ($isLunch) {
                $definedSlots[] = [
                    'start'       => $slotStart,
                    'end'         => $slotEnd,
                    'is_break'    => true,
                    'break_label' => 'Lunch Break'
                ];
            } else {
                $definedSlots[] = [
                    'start' => $slotStart,
                    'end'   => $slotEnd
                ];
            }
            $current += ($slotMinutes * 60);
        }
    }

    $slots = [];
    $now = time();

    foreach ($definedSlots as $def) {
        $slotStart = $def['start'];
        $slotEnd   = $def['end'];
        $slotLabel = date('h:i A', strtotime($date . ' ' . $slotStart)) . ' - ' . date('h:i A', strtotime($date . ' ' . $slotEnd));
        $isBreak   = !empty($def['is_break']);
        $breakName = $def['break_label'] ?? 'Break';

        $slotStartTimestamp = strtotime($date . ' ' . $slotStart);
        $slotEndTimestamp   = strtotime($date . ' ' . $slotEnd);

        // Check conflicts with any booked appointment on this date & time slot
        $isBooked = false;
        foreach ($bookedAppointments as $b) {
            $bStartTs = strtotime($date . ' ' . $b['start_time']);
            $bEndTs   = !empty($b['end_time']) ? strtotime($date . ' ' . $b['end_time']) : ($bStartTs + 3600);
            if ($bEndTs <= $bStartTs) {
                $bEndTs = $bStartTs + 3600;
            }
            if ($slotStartTimestamp === $bStartTs || ($slotStartTimestamp < $bEndTs && $slotEndTimestamp > $bStartTs)) {
                $isBooked = true;
                break;
            }
        }

        // Check if slot falls in past (past date or start time already passed today in Asia/Manila)
        $isPast = ($date < date('Y-m-d')) || ($date === date('Y-m-d') && $slotStartTimestamp <= $now);

        $available = (!$isBreak && !$isBooked && !$isPast);
        $reason = $isBreak ? $breakName : ($isBooked ? 'Already Booked' : ($isPast ? 'Past Slot' : 'Available'));

        $slots[] = [
            'start'     => $slotStart,
            'end'       => $slotEnd,
            'label'     => $slotLabel,
            'available' => $available,
            'reason'    => $reason
        ];
    }

    echo json_encode([
        'success'   => true,
        'day'       => $dayOfWeek,
        'schedule'  => $scheduleText,
        'slots'     => $slots
    ]);
    exit;
}

// POST: Process Appointment Request
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    sync_all_clinic_records();

    $dentistId   = (int)($_POST['dentist_id'] ?? 0);
    $serviceType = trim($_POST['service_type'] ?? '');
    $apptDate    = trim($_POST['appointment_date'] ?? '');
    $startTime   = trim($_POST['start_time'] ?? '');
    $endTime     = trim($_POST['end_time'] ?? '');
    $notes       = trim($_POST['notes'] ?? '');

    $today = date('Y-m-d');
    $dayOfWeek = date('l', strtotime($apptDate));

    if ($dayOfWeek === 'Monday') {
        set_flash('error', 'The clinic is closed on Mondays. Please select an appointment date from Tuesday to Sunday.');
    } elseif (!$dentistId || empty($serviceType) || empty($apptDate) || empty($startTime)) {
        set_flash('error', 'Please select a dentist, service, date, and an available preferred time slot.');
    } elseif ($apptDate < $today) {
        set_flash('error', 'Cannot request appointment dates in the past.');
    } else {
        $startTime = date('H:i:s', strtotime($startTime));
        if (empty($endTime) || strtotime($endTime) <= strtotime($startTime)) {
            $endTime = date('H:i:s', strtotime($startTime . ' +60 minutes'));
        } else {
            $endTime = date('H:i:s', strtotime($endTime));
        }

        if (strtotime($apptDate . ' ' . $startTime) <= time()) {
            set_flash('error', 'Cannot book a time slot that has already passed. Please select an upcoming time slot.');
        } else {
        $db->beginTransaction();
        try {
            // Strict Server-Side Double-Booking & Conflict Validation for the selected Dentist (locks matching rows)
            $conflictStmt = $db->prepare("
                SELECT id, appointment_code, start_time, end_time 
                FROM appointments 
                WHERE dentist_id = ?
                  AND appointment_date = ? 
                  AND status NOT IN ('Cancelled', 'Rejected')
                  AND (
                      start_time = ?
                      OR (start_time < ? AND IF(end_time IS NULL OR end_time <= start_time, ADDTIME(start_time, '01:00:00'), end_time) > ?)
                  )
                LIMIT 1
                FOR UPDATE
            ");
            $conflictStmt->execute([$dentistId, $apptDate, $startTime, $endTime, $startTime]);
            $conflict = $conflictStmt->fetch(PDO::FETCH_ASSOC);

            if ($conflict) {
                $db->rollBack();
                $slotDisplay = date('h:i A', strtotime($startTime)) . ' - ' . date('h:i A', strtotime($endTime));
                $dateDisplay = date('M d, Y', strtotime($apptDate));
                set_flash('error', "Booking cannot proceed: The time slot {$slotDisplay} on {$dateDisplay} is already booked by another patient. Please select a different time slot.");
            } else {
                $year = date('Y');
                $nextSeq = (int)$db->query("SELECT COALESCE(MAX(id), 0) + 1 FROM appointments")->fetchColumn();
                $apptCode = sprintf("APT-%s-%04d", $year, $nextSeq);
                $chkCodeStmt = $db->prepare("SELECT COUNT(*) FROM appointments WHERE appointment_code = ?");
                while (true) {
                    $chkCodeStmt->execute([$apptCode]);
                    if ((int)$chkCodeStmt->fetchColumn() === 0) break;
                    $nextSeq++;
                    $apptCode = sprintf("APT-%s-%04d", $year, $nextSeq);
                }

                $insStmt = $db->prepare("
                    INSERT INTO appointments (
                        appointment_code, patient_id, dentist_id, appointment_date,
                        start_time, end_time, service_type, status, notes, created_by
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, 'Pending', ?, ?)
                ");
                $insStmt->execute([
                    $apptCode, $patientId, $dentistId, $apptDate,
                    $startTime, $endTime, $serviceType, $notes, $userId
                ]);
                $newApptId = (int)$db->lastInsertId();

                // Track in appointment history
                $histStmt = $db->prepare("
                    INSERT INTO appointment_history (appointment_id, previous_status, new_status, changed_by, change_reason)
                    VALUES (?, NULL, 'Pending', ?, 'Appointment request submitted online by patient')
                ");
                $histStmt->execute([$newApptId, $userId]);

                // Create initial In-App Notification for Patient
                $fDate = date('M d, Y', strtotime($apptDate));
                $fTime = date('h:i A', strtotime($startTime));
                
                // Get Dentist Name
                $rawDocName = $db->query("SELECT full_name FROM users WHERE id = {$dentistId}")->fetchColumn() ?: 'Specialist';
                $dName = (stripos($rawDocName, 'Dr.') === 0 || stripos($rawDocName, 'Dra.') === 0) ? $rawDocName : 'Dr. ' . $rawDocName;

                send_patient_notification(
                    $patientId,
                    $newApptId,
                    'REQUEST_SUBMITTED',
                    'Appointment Request Submitted',
                    "Your dental appointment request for '{$serviceType}' with {$dName} on {$fDate} at {$fTime} has been submitted and is awaiting approval by our reception team. Reference: {$apptCode}."
                );

                $db->commit();
                log_activity('APPOINTMENT_REQUEST', 'appointments', $newApptId, "Patient requested appointment {$apptCode} for {$apptDate}");
                set_flash('success', "Your appointment request {$apptCode} has been submitted! Our clinic staff will review and approve your schedule shortly.");
                header("Location: appointments.php?tab=pending");
                exit;
            }
        } catch (Exception $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            set_flash('error', 'Appointment request failed: ' . $e->getMessage());
        }
        }
    }
}

// Fetch Dentists & Active Services
$dentists = $db->query("SELECT id, full_name, email FROM users WHERE role = 'Dentist' AND status = 'Active' ORDER BY full_name ASC")->fetchAll();
$services = $db->query("SELECT service_name, duration_minutes, standard_fee AS cost FROM services WHERE is_active = 1 ORDER BY service_name ASC")->fetchAll();

$defaultApptDate = date('Y-m-d', strtotime('+1 day'));
if (date('l', strtotime($defaultApptDate)) === 'Monday') {
    $defaultApptDate = date('Y-m-d', strtotime('+2 days'));
}

$pageTitle = 'Request Dental Appointment';
$activeNav = 'request';
require_once __DIR__ . '/../shared/header.php';
?>

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
<style>
.flatpickr-day.flatpickr-disabled,
.flatpickr-day.flatpickr-disabled:hover {
    color: #cbd5e1 !important;
    background: #f8fafc !important;
    text-decoration: line-through;
    cursor: not-allowed !important;
}
.flatpickr-day.selected {
    background: #7c3aed !important;
    border-color: #7c3aed !important;
}
</style>

<div style="max-width: 900px; margin: 0 auto;">
    <!-- Page Header -->
    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:24px; flex-wrap:wrap; gap:12px;">
        <div>
            <h1 style="font-size:22px; font-weight:800; color:#0f172a; margin:0 0 4px;">Request Dental Appointment</h1>
            <p style="font-size:13px; color:#64748b; margin:0;">Select your preferred dentist, procedure, and available time slot.</p>
        </div>
        <a href="appointments.php" class="btn btn-secondary btn-sm" style="display:inline-flex; align-items:center; gap:6px;">
            <span class="material-symbols-outlined" style="font-size:16px;">calendar_month</span>
            My Appointments
        </a>
    </div>

    <!-- Booking Form Card -->
    <div class="card" style="box-shadow: 0 4px 6px -1px rgba(0,0,0,0.05), 0 2px 4px -2px rgba(0,0,0,0.05);">
        <div class="card-body" style="padding: 28px;">
            <!-- Patient Profile Auto-Fill Banner -->
            <div style="background:#faf8ff; border:1px solid #ede9fe; border-radius:12px; padding:16px 20px; margin-bottom:24px; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:16px;">
                <div style="display:flex; align-items:center; gap:14px;">
                    <div style="width:44px; height:44px; border-radius:50%; background:#f3e8ff; color:#7c3aed; display:flex; align-items:center; justify-content:center; font-weight:800;">
                        <span class="material-symbols-outlined">person</span>
                    </div>
                    <div>
                        <div style="font-size:11px; text-transform:uppercase; color:#64748b; font-weight:700; letter-spacing:0.5px;">Patient Account Details</div>
                        <div style="font-size:15px; font-weight:800; color:#1e1b4b;">
                            <?= htmlspecialchars($patient['first_name'] . ' ' . $patient['last_name']) ?>
                        </div>
                    </div>
                </div>
                <div style="font-size:12px; color:#475569; text-align:right;">
                    <div>Contact: <strong><?= htmlspecialchars($patient['contact_number']) ?></strong></div>
                    <div>Email: <strong><?= htmlspecialchars($patient['email']) ?></strong></div>
                </div>
            </div>

            <form action="request.php" method="POST" id="appointmentRequestForm">
                <?= csrf_field() ?>
                <input type="hidden" name="end_time" id="inputEndTime" value="">

                <div style="display:grid; grid-template-columns: 1fr 1fr; gap:20px; margin-bottom:20px;">
                    <!-- Preferred Dentist Selection -->
                    <div class="form-group">
                        <label for="selectDentist" class="form-label" style="font-weight:700;">
                            Preferred Dentist <span style="color:#ef4444;">*</span>
                        </label>
                        <select name="dentist_id" id="selectDentist" class="form-control" required onchange="loadAvailableSlots()">
                            <option value="">-- Choose Dental Specialist --</option>
                            <?php foreach ($dentists as $d): ?>
                                <option value="<?= $d['id'] ?>" <?= (isset($dentistId) && (int)$dentistId === (int)$d['id']) ? 'selected' : '' ?>><?= ((stripos($d['full_name'], 'Dr.') === 0 || stripos($d['full_name'], 'Dra.') === 0) ? '' : 'Dr. ') . htmlspecialchars($d['full_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <small style="font-size:11px; color:#64748b;">Schedule availability will be loaded based on the chosen doctor.</small>
                    </div>

                    <!-- Dental Service / Reason for Visit -->
                    <div class="form-group">
                        <label for="selectService" class="form-label" style="font-weight:700;">
                            Dental Service / Reason for Visit <span style="color:#ef4444;">*</span>
                        </label>
                        <select name="service_type" id="selectService" class="form-control" required>
                            <option value="">-- Select Service --</option>
                            <?php foreach ($services as $s): ?>
                                <option value="<?= htmlspecialchars($s['service_name']) ?>" <?= (isset($serviceType) && $serviceType === $s['service_name']) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($s['service_name']) ?>
                                </option>
                            <?php endforeach; ?>
                            <option value="General Consultation &amp; Check-up" <?= (isset($serviceType) && $serviceType === 'General Consultation & Check-up') ? 'selected' : '' ?>>General Consultation &amp; Check-up</option>
                            <option value="Emergency Tooth Pain Consultation" <?= (isset($serviceType) && $serviceType === 'Emergency Tooth Pain Consultation') ? 'selected' : '' ?>>Emergency Tooth Pain Consultation</option>
                            <option value="Orthodontic Consultation" <?= (isset($serviceType) && $serviceType === 'Orthodontic Consultation') ? 'selected' : '' ?>>Orthodontic Consultation</option>
                        </select>
                    </div>
                </div>

                <div style="display:grid; grid-template-columns: 1fr 1.5fr; gap:20px; margin-bottom:20px;">
                    <!-- Preferred Appointment Date -->
                    <div class="form-group">
                        <label for="inputDate" class="form-label" style="font-weight:700;">
                            Preferred Appointment Date <span style="color:#ef4444;">*</span>
                        </label>
                        <input type="text" 
                               name="appointment_date" 
                               id="inputDate" 
                               class="form-control" 
                               min="<?= date('Y-m-d') ?>" 
                               value="<?= htmlspecialchars(!empty($apptDate) ? $apptDate : $defaultApptDate) ?>" 
                               required 
                               onchange="loadAvailableSlots()">
                        <div id="scheduleNoteText" style="font-size:11px; color:#7c3aed; margin-top:4px; font-weight:600;"></div>
                        <small style="font-size:11px; color:#64748b; margin-top:3px; display:block;">
                            Clinic schedule: Open Tuesday to Sunday (9:00 AM – 5:00 PM). Closed on Mondays.
                        </small>
                    </div>

                    <!-- Available Time Slot Selection -->
                    <div class="form-group">
                        <label class="form-label" style="font-weight:700;">
                            Preferred Time Slot <span style="color:#ef4444;">*</span>
                        </label>
                        <input type="hidden" name="start_time" id="inputStartTime" required>

                        <div id="slotConflictAlert" style="display:none; margin-bottom:8px; background:#fef2f2; border:1px solid #fecaca; color:#dc2626; border-radius:8px; padding:10px 12px; font-size:12px; font-weight:700; align-items:center; gap:8px;">
                            <span class="material-symbols-outlined" style="font-size:18px; flex-shrink:0;">block</span>
                            <span id="slotConflictAlertText"></span>
                        </div>

                        <div id="slotsContainer" style="min-height: 110px; background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px; padding:12px; display:flex; flex-wrap:wrap; gap:8px; align-items:center;">
                            <span style="font-size:12px; color:#94a3b8;">Please select a dentist and appointment date to load real-time open slots.</span>
                        </div>
                        <small style="font-size:11px; color:#64748b; margin-top:4px; display:block;">
                            Green slots are open for online booking. Red/gray slots are already booked by another patient or outside clinic hours.
                        </small>
                    </div>
                </div>

                <!-- Additional Notes / Symptoms -->
                <div class="form-group" style="margin-bottom:24px;">
                    <label for="inputNotes" class="form-label" style="font-weight:700;">
                        Additional Notes or Symptoms (Optional)
                    </label>
                    <textarea name="notes" 
                              id="inputNotes" 
                              rows="3" 
                              class="form-control" 
                              placeholder="Describe any tooth discomfort, allergies, or questions for the dental team..."><?= htmlspecialchars($notes ?? '') ?></textarea>
                </div>

                <!-- Form Submit Actions -->
                <div style="display:flex; justify-content:flex-end; align-items:center; gap:12px;">
                    <a href="appointments.php" class="btn btn-secondary">
                        Cancel
                    </a>
                    <button type="submit" class="btn btn-primary" id="submitRequestBtn" style="min-width: 180px;">
                        <span class="material-symbols-outlined">send</span>
                        Submit Request
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
var isSubmittingVerified = false;

function showSlotAlert(msg) {
    var alertBox = document.getElementById('slotConflictAlert');
    var alertText = document.getElementById('slotConflictAlertText');
    if (alertBox && alertText) {
        alertText.textContent = msg;
        alertBox.style.display = 'flex';
    }
}

function hideSlotAlert() {
    var alertBox = document.getElementById('slotConflictAlert');
    if (alertBox) {
        alertBox.style.display = 'none';
    }
}

function notifyBookedSlot(slotLabel, reason) {
    document.getElementById('inputStartTime').value = '';
    document.getElementById('inputEndTime').value = '';
    document.querySelectorAll('.slot-pill-btn').forEach(function(b) {
        b.style.background = '#f0fdf4';
        b.style.borderColor = '#86efac';
        b.style.color = '#166534';
    });
    if (reason === 'Already Booked') {
        showSlotAlert('Cannot proceed: The time slot ' + slotLabel + ' is already booked by another patient. Please select a different available time slot.');
    } else {
        showSlotAlert('Cannot proceed: The time slot ' + slotLabel + ' is unavailable (' + reason + '). Please select an open green slot.');
    }
}

function loadAvailableSlots() {
    var dentistId = document.getElementById('selectDentist').value;
    var date = document.getElementById('inputDate').value;
    var container = document.getElementById('slotsContainer');
    var note = document.getElementById('scheduleNoteText');
    var startTimeInput = document.getElementById('inputStartTime');
    var endTimeInput = document.getElementById('inputEndTime');

    startTimeInput.value = '';
    endTimeInput.value = '';
    hideSlotAlert();

    if (!date) {
        container.innerHTML = '<span style="font-size:12px; color:#94a3b8;">Please select an appointment date.</span>';
        if (note) note.textContent = '';
        return;
    }

    // Check client-side if chosen date falls on Monday
    var selectedDay = new Date(date + 'T00:00:00').getDay();
    if (selectedDay === 1) { // 1 = Monday
        container.innerHTML = '<div style="width:100%; font-size:12px; color:#dc2626; background:#fef2f2; border:1px solid #fecaca; border-radius:8px; padding:10px 14px; font-weight:600; display:flex; align-items:center; gap:8px;"><span class="material-symbols-outlined" style="font-size:18px;">event_busy</span> The clinic is closed on Mondays. Please choose any date from Tuesday to Sunday.</div>';
        if (note) note.textContent = 'Monday • Clinic Closed (Open Tuesday to Sunday)';
        return;
    }

    if (!dentistId) {
        container.innerHTML = '<span style="font-size:12px; color:#94a3b8;">Please select a dentist to load real-time open slots.</span>';
        if (note) note.textContent = '';
        return;
    }

    container.innerHTML = '<span style="font-size:12px; color:#7c3aed; display:flex; align-items:center; gap:6px;"><span class="material-symbols-outlined" style="animation:spin 1s linear infinite; font-size:16px;">progress_activity</span> Checking dentist schedule...</span>';

    fetch('request.php?ajax=get_slots&dentist_id=' + encodeURIComponent(dentistId) + '&date=' + encodeURIComponent(date) + '&_t=' + Date.now(), { cache: 'no-store' })
        .then(function(res) { return res.json(); })
        .then(function(data) {
            if (!data.success) {
                container.innerHTML = '<div style="width:100%; font-size:12px; color:#dc2626; background:#fef2f2; border:1px solid #fecaca; border-radius:8px; padding:10px 14px; font-weight:600; display:flex; align-items:center; gap:8px;"><span class="material-symbols-outlined" style="font-size:18px;">event_busy</span> ' + data.message + '</div>';
                if (note && data.schedule) {
                    note.textContent = data.day + ' • ' + data.schedule;
                }
                return;
            }

            if (note) {
                note.textContent = data.day + ' • ' + data.schedule;
            }

            if (!data.slots || data.slots.length === 0) {
                container.innerHTML = '<span style="font-size:12px; color:#ef4444;">No consultation slots available on this date. Please pick another date.</span>';
                return;
            }

            var html = '';
            var hasAvailable = false;
            data.slots.forEach(function(slot) {
                if (slot.available) {
                    hasAvailable = true;
                    html += '<button type="button" class="slot-pill-btn available-slot" onclick="selectSlot(this, \'' + slot.start + '\', \'' + slot.end + '\')" style="background:#f0fdf4; border:1px solid #86efac; color:#166534; padding:6px 12px; border-radius:8px; font-size:12px; font-weight:600; cursor:pointer;">' +
                            slot.label + 
                            '</button>';
                } else if (slot.reason === 'Already Booked') {
                    html += '<button type="button" onclick="notifyBookedSlot(\'' + slot.label + '\', \'Already Booked\')" style="background:#fef2f2; border:1px solid #fca5a5; color:#dc2626; padding:6px 12px; border-radius:8px; font-size:12px; font-weight:600; cursor:not-allowed; opacity:0.85;" title="Already Booked by another patient">' +
                            slot.label + ' (Already Booked)' +
                            '</button>';
                } else {
                    html += '<button type="button" onclick="notifyBookedSlot(\'' + slot.label + '\', \'' + slot.reason + '\')" style="background:#f1f5f9; border:1px solid #e2e8f0; color:#94a3b8; padding:6px 12px; border-radius:8px; font-size:12px; cursor:not-allowed;" title="' + slot.reason + '">' +
                            slot.label + ' (' + slot.reason + ')' +
                            '</button>';
                }
            });

            if (!hasAvailable) {
                html = '<div style="width:100%; font-size:12px; color:#d97706; padding:8px 0;">All slots on this date are occupied. Please try another date.</div>' + html;
            }

            container.innerHTML = html;
        })
        .catch(function(err) {
            container.innerHTML = '<span style="font-size:12px; color:#ef4444;">Error checking slot availability.</span>';
        });
}

function selectSlot(btn, start, end) {
    hideSlotAlert();
    document.querySelectorAll('.slot-pill-btn').forEach(function(b) {
        b.style.background = '#f0fdf4';
        b.style.borderColor = '#86efac';
        b.style.color = '#166534';
    });
    btn.style.background = '#7c3aed';
    btn.style.borderColor = '#7c3aed';
    btn.style.color = '#ffffff';

    document.getElementById('inputStartTime').value = start;
    document.getElementById('inputEndTime').value = end;
}

document.addEventListener('DOMContentLoaded', function() {
    var dateInput = document.getElementById('inputDate');
    if (dateInput && typeof flatpickr === 'function') {
        flatpickr(dateInput, {
            dateFormat: 'Y-m-d',
            altInput: true,
            altFormat: 'M d, Y',
            minDate: 'today',
            disableMobile: true,
            disable: [
                function(date) {
                    return date.getDay() === 1;
                }
            ],
            onChange: function() {
                loadAvailableSlots();
            }
        });
    }

    if (document.getElementById('selectDentist').value && document.getElementById('inputDate').value) {
        loadAvailableSlots();
    }

    var form = document.getElementById('appointmentRequestForm');
    if (form) {
        form.addEventListener('submit', function(e) {
            if (isSubmittingVerified) return;

            var dentistId = document.getElementById('selectDentist').value;
            var date = document.getElementById('inputDate').value;
            var startTime = document.getElementById('inputStartTime').value;

            if (!startTime) {
                e.preventDefault();
                showSlotAlert('Please select an available (green) Preferred Time Slot before submitting your request.');
                return;
            }

            // Live pre-submit verification to block duplicate booking if another patient booked while page was open
            e.preventDefault();
            var submitBtn = document.getElementById('submitRequestBtn');
            if (submitBtn) submitBtn.disabled = true;

            fetch('request.php?ajax=get_slots&dentist_id=' + encodeURIComponent(dentistId) + '&date=' + encodeURIComponent(date) + '&_t=' + Date.now(), { cache: 'no-store' })
                .then(function(res) { return res.json(); })
                .then(function(data) {
                    var matchingSlot = null;
                    if (data && data.slots) {
                        for (var i = 0; i < data.slots.length; i++) {
                            if (data.slots[i].start === startTime) {
                                matchingSlot = data.slots[i];
                                break;
                            }
                        }
                    }

                    if (!matchingSlot || !matchingSlot.available) {
                        if (submitBtn) submitBtn.disabled = false;
                        loadAvailableSlots();
                        var label = matchingSlot ? matchingSlot.label : startTime;
                        var msg = (matchingSlot && matchingSlot.reason === 'Past Slot')
                            ? 'Cannot proceed: The time slot ' + label + ' has already passed. Please select an upcoming available time slot.'
                            : 'Cannot proceed: The time slot ' + label + ' is no longer available. Please select a different available time slot.';
                        showSlotAlert(msg);
                        return;
                    }

                    isSubmittingVerified = true;
                    form.submit();
                })
                .catch(function() {
                    isSubmittingVerified = true;
                    form.submit();
                });
        });
    }

    // Real-time slot refresh every 30s so expired slots lock automatically while page stays open
    setInterval(function() {
        var dentistId = document.getElementById('selectDentist') ? document.getElementById('selectDentist').value : '';
        var date = document.getElementById('inputDate') ? document.getElementById('inputDate').value : '';
        if (dentistId && date) {
            loadAvailableSlots();
        }
    }, 30000);
});
</script>
<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>

<?php require_once __DIR__ . '/../shared/footer.php'; ?>
