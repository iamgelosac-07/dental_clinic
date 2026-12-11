<?php
/**
 * Receptionist Appointments Management Module
 * Location: dental_clinic/frontend/receptionist/appointments/appointments.php
 */
$pageTitle = 'Manage Appointments';
$activeNav = 'appointments';

require_once __DIR__ . '/../../../backend/config/session.php';
require_once __DIR__ . '/../../../backend/config/database.php';
require_once __DIR__ . '/../../../backend/config/notifications.php';
requireReceptionistAuth();

$db = getDB();

// -------------------------------------------------------------
// POST Request Actions
// -------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    // Book New Appointment Action (Connected to Admin, Dentist Schedules, & Patient Portal)
    if ($action === 'book_appointment') {
        $patientId   = (int)($_POST['patient_id'] ?? 0);
        $dentistId   = (int)($_POST['dentist_id'] ?? 0);
        $serviceType = trim($_POST['service_type'] ?? '');
        $apptDate    = trim($_POST['appointment_date'] ?? '');
        $startTime   = trim($_POST['start_time'] ?? '');
        $endTime     = trim($_POST['end_time'] ?? '');
        $initStatus  = in_array($_POST['status'] ?? 'Confirmed', ['Confirmed', 'Pending', 'Approved']) ? $_POST['status'] : 'Confirmed';
        $notes       = trim($_POST['notes'] ?? '');

        if ($patientId <= 0 || $dentistId <= 0 || empty($serviceType) || empty($apptDate) || empty($startTime)) {
            set_flash('error', 'Please select Patient, Dentist, Service, Date, and Start Time.');
            header("Location: appointments.php?action=new");
            exit;
        }

        if (empty($endTime) || strtotime($endTime) <= strtotime($startTime)) {
            $endTime = date('H:i:s', strtotime($startTime . ' +45 minutes'));
        }

        // Check Dentist Schedule availability for that day of week
        $dayOfWeek = (int)date('w', strtotime($apptDate));
        $schedStmt = $db->prepare("SELECT * FROM dentist_schedules WHERE dentist_id = ? AND day_of_week = ? LIMIT 1");
        $schedStmt->execute([$dentistId, $dayOfWeek]);
        $docSched = $schedStmt->fetch(PDO::FETCH_ASSOC);
        if ($docSched && (int)$docSched['is_active'] === 0) {
            set_flash('error', 'Selected Dentist is marked Off-Duty on ' . date('l', strtotime($apptDate)) . 's. Check Dentist Schedules.');
            header("Location: appointments.php?action=new&patient_id={$patientId}&dentist_id={$dentistId}");
            exit;
        }

        // Check overlapping appointments for this Dentist
        $confStmt = $db->prepare("
            SELECT appointment_code FROM appointments
            WHERE dentist_id = ? AND appointment_date = ?
              AND status NOT IN ('Cancelled', 'Rejected', 'No-Show')
              AND (start_time < ? AND end_time > ?)
            LIMIT 1
        ");
        $confStmt->execute([$dentistId, $apptDate, $endTime, $startTime]);
        $conflict = $confStmt->fetchColumn();
        if ($conflict) {
            set_flash('error', "Time slot conflict with existing appointment ({$conflict}) for this Dentist.");
            header("Location: appointments.php?action=new&patient_id={$patientId}&dentist_id={$dentistId}&date={$apptDate}");
            exit;
        }

        $db->beginTransaction();
        try {
            $year = date('Y');
            $nextSeq = (int)$db->query("SELECT COALESCE(MAX(id), 0) + 1 FROM appointments")->fetchColumn();
            $apptCode = sprintf("APT-%s-%04d", $year, $nextSeq);
            $chkCode = $db->prepare("SELECT COUNT(*) FROM appointments WHERE appointment_code = ?");
            while (true) {
                $chkCode->execute([$apptCode]);
                if ((int)$chkCode->fetchColumn() === 0) break;
                $nextSeq++;
                $apptCode = sprintf("APT-%s-%04d", $year, $nextSeq);
            }

            $ins = $db->prepare("
                INSERT INTO appointments
                    (appointment_code, patient_id, dentist_id, appointment_date, start_time, end_time, service_type, status, notes, created_by)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $ins->execute([
                $apptCode, $patientId, $dentistId, $apptDate, $startTime, $endTime,
                $serviceType, $initStatus, $notes, (int)$_SESSION['user_id']
            ]);
            $newApptId = (int)$db->lastInsertId();

            // Record status history
            $db->prepare("INSERT INTO appointment_history (appointment_id, previous_status, new_status, changed_by, change_reason) VALUES (?, NULL, ?, ?, 'Appointment booked at Front Desk')")
               ->execute([$newApptId, $initStatus, (int)$_SESSION['user_id']]);

            // Auto-assign patient to Dentist so Dentist sees them in My Patients
            $db->prepare("INSERT IGNORE INTO patient_assignments (patient_id, dentist_id, assigned_by, assignment_date, notes, status) VALUES (?, ?, ?, CURDATE(), 'Assigned via Front Desk appointment booking', 'Active')")
               ->execute([$patientId, $dentistId, (int)$_SESSION['user_id']]);

            // Notify Dentist
            $db->prepare("INSERT INTO notifications (user_id, patient_id, appointment_id, notification_type, title, message) VALUES (?, ?, ?, 'System', ?, ?)")
               ->execute([
                   $dentistId,
                   $patientId,
                   $newApptId,
                   "New Appointment Scheduled ({$apptCode})",
                   "Front Desk booked {$serviceType} on " . date('M d, Y', strtotime($apptDate)) . " at " . date('g:i A', strtotime($startTime)) . "."
               ]);

            $db->commit();

            if (function_exists('send_patient_notification')) {
                send_patient_notification(
                    $patientId,
                    $newApptId,
                    'Approval',
                    "Appointment Confirmed ({$apptCode})",
                    "Your dental appointment for {$serviceType} is scheduled on " . date('M d, Y', strtotime($apptDate)) . " at " . date('g:i A', strtotime($startTime)) . "."
                );
            }

            log_activity('BOOK_APPOINTMENT', 'appointments', $newApptId, "Front Desk booked appointment {$apptCode} for patient ID {$patientId}");
            set_flash('success', "Appointment {$apptCode} booked and synced with Dentist & Admin schedules.");
        } catch (Exception $e) {
            $db->rollBack();
            set_flash('error', 'Failed to book appointment: ' . $e->getMessage());
        }
        header("Location: appointments.php");
        exit;
    }

    // Reschedule Appointment Action
    if ($action === 'reschedule_appointment') {
        $apptId    = (int)($_POST['appointment_id'] ?? 0);
        $dentistId = (int)($_POST['dentist_id'] ?? 0);
        $newDate   = trim($_POST['appointment_date'] ?? '');
        $startTime = trim($_POST['start_time'] ?? '');
        $endTime   = trim($_POST['end_time'] ?? '');
        $reason    = trim($_POST['reschedule_reason'] ?? 'Rescheduled at Front Desk');

        auto_cancel_expired_appointments($db);

        $fetchStmt = $db->prepare("SELECT * FROM appointments WHERE id = ?");
        $fetchStmt->execute([$apptId]);
        $appt = $fetchStmt->fetch(PDO::FETCH_ASSOC);

        if ($appt && !empty($newDate) && !empty($startTime)) {
            $startTime = date('H:i:s', strtotime($startTime));
            if (empty($endTime) || strtotime($endTime) <= strtotime($startTime)) {
                $endTime = date('H:i:s', strtotime($startTime . ' +60 minutes'));
            } else {
                $endTime = date('H:i:s', strtotime($endTime));
            }
            $targetDentist = $dentistId > 0 ? $dentistId : (int)$appt['dentist_id'];

            if (date('l', strtotime($newDate)) === 'Monday') {
                set_flash('error', 'The clinic is closed on Mondays. Please select a date from Tuesday to Sunday.');
            } elseif (strtotime($newDate . ' ' . $startTime) <= time()) {
                set_flash('error', 'Cannot reschedule to a date or time that has already passed (Asia/Manila time).');
            } elseif ($startTime < '09:00:00' || $endTime > '17:00:00') {
                set_flash('error', 'Rescheduled time must be within clinic operating hours (9:00 AM - 5:00 PM).');
            } else {
                $db->beginTransaction();
                $conflictStmt = $db->prepare("
                    SELECT appointment_code FROM appointments
                    WHERE dentist_id = ?
                      AND appointment_date = ?
                      AND id != ?
                      AND status NOT IN ('Cancelled', 'Rejected')
                      AND start_time < ?
                      AND IF(end_time IS NULL OR end_time <= start_time, ADDTIME(start_time, '01:00:00'), end_time) > ?
                    LIMIT 1
                    FOR UPDATE
                ");
                $conflictStmt->execute([$targetDentist, $newDate, $apptId, $endTime, $startTime]);
                $conflict = $conflictStmt->fetch(PDO::FETCH_ASSOC);

                if ($conflict) {
                    $db->rollBack();
                    set_flash('error', "Schedule conflict: Selected dentist already has appointment {$conflict['appointment_code']} during that time slot.");
                } else {
                    $upd = $db->prepare("
                        UPDATE appointments
                        SET dentist_id = ?, appointment_date = ?, start_time = ?, end_time = ?, status = 'Rescheduled', updated_at = NOW()
                        WHERE id = ?
                    ");
                    $upd->execute([$targetDentist, $newDate, $startTime, $endTime, $apptId]);

                    $hist = $db->prepare("INSERT INTO appointment_history (appointment_id, previous_status, new_status, changed_by, change_reason) VALUES (?, ?, 'Rescheduled', ?, ?)");
                    $hist->execute([$apptId, $appt['status'], (int)$_SESSION['user_id'], $reason]);

                    $db->commit();

                    if (function_exists('send_patient_notification')) {
                        send_patient_notification(
                            (int)$appt['patient_id'],
                            $apptId,
                            'Reschedule',
                            "Appointment Rescheduled ({$appt['appointment_code']})",
                            "Your appointment has been moved to " . date('M d, Y', strtotime($newDate)) . " at " . date('g:i A', strtotime($startTime)) . "."
                        );
                    }
                    if (function_exists('schedule_reminders_for_appointment')) {
                        schedule_reminders_for_appointment($apptId);
                    }

                    log_activity('RESCHEDULE_APPOINTMENT', 'appointments', $apptId, "Rescheduled {$appt['appointment_code']} to {$newDate} {$startTime}");
                    set_flash('success', "Appointment {$appt['appointment_code']} rescheduled to " . date('M d, Y', strtotime($newDate)) . " at " . date('g:i A', strtotime($startTime)) . ".");
                }
            }
        }
        session_write_close();
        header("Location: appointments.php");
        exit;
    }

    // Fast Check-in Action
    if ($action === 'fast_checkin') {
        $apptId = (int)($_POST['appointment_id'] ?? 0);
        $fetchStmt = $db->prepare("SELECT * FROM appointments WHERE id = ?");
        $fetchStmt->execute([$apptId]);
        $appt = $fetchStmt->fetch(PDO::FETCH_ASSOC);

        if ($appt) {
            $db->beginTransaction();
            $upd = $db->prepare("UPDATE appointments SET status = 'Checked-in', check_in_time = NOW(), checked_in_by = ?, updated_at = NOW() WHERE id = ?");
            $upd->execute([$_SESSION['user_id'], $apptId]);

            $hist = $db->prepare("INSERT INTO appointment_history (appointment_id, previous_status, new_status, changed_by, change_reason) VALUES (?, ?, 'Checked-in', ?, 'Checked in at front desk')");
            $hist->execute([$apptId, $appt['status'], $_SESSION['user_id']]);

            if (!empty($appt['dentist_id'])) {
                $db->prepare("INSERT IGNORE INTO patient_assignments (patient_id, dentist_id, assigned_by, assignment_date, notes, status) VALUES (?, ?, ?, CURDATE(), 'Assigned upon Front Desk check-in', 'Active')")
                   ->execute([(int)$appt['patient_id'], (int)$appt['dentist_id'], (int)$_SESSION['user_id']]);
                $db->prepare("INSERT INTO notifications (user_id, patient_id, appointment_id, notification_type, title, message) VALUES (?, ?, ?, 'System', ?, ?)")
                   ->execute([
                       (int)$appt['dentist_id'],
                       (int)$appt['patient_id'],
                       $apptId,
                       "Patient Checked In ({$appt['appointment_code']})",
                       "Patient has checked in at the Front Desk for {$appt['service_type']}."
                   ]);
            }

            $db->commit();
            log_activity('CHECKIN_APPOINTMENT', 'appointments', $apptId, "Checked in patient at reception desk");
            set_flash('success', "Patient checked in and Dentist notified.");
        }
        header("Location: appointments.php");
        exit;
    }

    // Cancel Action
    if ($action === 'cancel_appointment') {
        $apptId = (int)($_POST['appointment_id'] ?? 0);
        $reason = trim($_POST['cancellation_reason'] ?? 'Cancelled at reception desk.');

        $fetchStmt = $db->prepare("SELECT * FROM appointments WHERE id = ?");
        $fetchStmt->execute([$apptId]);
        $appt = $fetchStmt->fetch(PDO::FETCH_ASSOC);

        if ($appt) {
            $db->beginTransaction();
            $upd = $db->prepare("UPDATE appointments SET status = 'Cancelled', cancellation_reason = ?, updated_at = NOW() WHERE id = ?");
            $upd->execute([$reason, $apptId]);

            $hist = $db->prepare("INSERT INTO appointment_history (appointment_id, previous_status, new_status, changed_by, change_reason) VALUES (?, ?, 'Cancelled', ?, ?)");
            $hist->execute([$apptId, $appt['status'], $_SESSION['user_id'], $reason]);

            $db->commit();
            log_activity('CANCEL_APPOINTMENT', 'appointments', $apptId, "Cancelled at reception. Reason: {$reason}");
            set_flash('success', "Appointment cancelled.");
        }
        header("Location: appointments.php");
        exit;
    }

    // Update Status Action
    if ($action === 'update_status') {
        $apptId    = (int)($_POST['appointment_id'] ?? 0);
        $newStatus = trim($_POST['status'] ?? '');
        $allowed   = ['Pending', 'Approved', 'Confirmed', 'In Progress', 'Completed', 'Cancelled', 'Rejected', 'Rescheduled', 'No-Show'];

        if (in_array($newStatus, $allowed)) {
            $fetchStmt = $db->prepare("SELECT * FROM appointments WHERE id = ?");
            $fetchStmt->execute([$apptId]);
            $appt = $fetchStmt->fetch(PDO::FETCH_ASSOC);

            if ($appt) {
                $db->beginTransaction();
                $checkInExtra = "";
                $params = [$newStatus];
                if ($newStatus === 'Checked-in') {
                    $checkInExtra = ", check_in_time = NOW(), checked_in_by = ?";
                    $params[] = $_SESSION['user_id'];
                }
                $params[] = $apptId;

                $upd = $db->prepare("UPDATE appointments SET status = ? $checkInExtra, updated_at = NOW() WHERE id = ?");
                $upd->execute($params);

                $hist = $db->prepare("INSERT INTO appointment_history (appointment_id, previous_status, new_status, changed_by, change_reason) VALUES (?, ?, ?, ?, 'Status updated at reception desk')");
                $hist->execute([$apptId, $appt['status'], $newStatus, $_SESSION['user_id']]);

                if ($newStatus === 'Checked-in' && !empty($appt['dentist_id'])) {
                    $db->prepare("INSERT IGNORE INTO patient_assignments (patient_id, dentist_id, assigned_by, assignment_date, notes, status) VALUES (?, ?, ?, CURDATE(), 'Assigned upon Front Desk check-in', 'Active')")
                       ->execute([(int)$appt['patient_id'], (int)$appt['dentist_id'], (int)$_SESSION['user_id']]);
                    $db->prepare("INSERT INTO notifications (user_id, patient_id, appointment_id, notification_type, title, message) VALUES (?, ?, ?, 'System', ?, ?)")
                       ->execute([
                           (int)$appt['dentist_id'],
                           (int)$appt['patient_id'],
                           $apptId,
                           "Patient Checked In ({$appt['appointment_code']})",
                           "Patient arrived at Front Desk for {$appt['service_type']}."
                       ]);
                }

                $db->commit();

                if ($newStatus === 'Completed' && function_exists('sync_appointment_bill')) {
                    sync_appointment_bill($apptId, (int)$_SESSION['user_id']);
                }

                if (in_array($newStatus, ['Confirmed', 'Approved']) && function_exists('send_patient_notification')) {
                    send_patient_notification(
                        (int)$appt['patient_id'],
                        $apptId,
                        'Approval',
                        "Appointment Confirmed ({$appt['appointment_code']})",
                        "Your appointment for {$appt['service_type']} on " . date('M d, Y', strtotime($appt['appointment_date'])) . " at " . date('g:i A', strtotime($appt['start_time'])) . " is confirmed."
                    );
                }

                log_activity('UPDATE_APPOINTMENT_STATUS', 'appointments', $apptId, "Status updated to {$newStatus}");
                set_flash('success', "Appointment status updated to {$newStatus}.");
            }
        }
        header("Location: appointments.php");
        exit;
    }
}

// -------------------------------------------------------------
// GET Data Retrieval
// -------------------------------------------------------------
$search        = trim($_GET['search'] ?? '');
$statusFilter  = trim($_GET['status'] ?? '');
$dentistFilter = (int)($_GET['dentist_id'] ?? 0);
$presetFilter  = trim($_GET['preset'] ?? '');
$dateFrom      = trim($_GET['date_from'] ?? '');
$dateTo        = trim($_GET['date_to'] ?? '');
$legacyDate    = trim($_GET['date'] ?? '');

if (!empty($legacyDate) && empty($dateFrom) && empty($dateTo) && empty($presetFilter)) {
    $dateFrom = $legacyDate;
    $dateTo   = $legacyDate;
}

if ($presetFilter === 'today') {
    $dateFrom = date('Y-m-d');
    $dateTo   = date('Y-m-d');
} elseif ($presetFilter === 'this_week') {
    $dateFrom = date('Y-m-d', strtotime('monday this week'));
    $dateTo   = date('Y-m-d', strtotime('sunday this week'));
} elseif ($presetFilter === 'this_month') {
    $dateFrom = date('Y-m-01');
    $dateTo   = date('Y-m-t');
} elseif ($presetFilter === 'all') {
    $dateFrom = '';
    $dateTo   = '';
}

if (!empty($dateFrom) && !empty($dateTo) && $dateFrom > $dateTo) {
    $tmp = $dateFrom;
    $dateFrom = $dateTo;
    $dateTo = $tmp;
}

$query = "
    SELECT a.*,
           p.patient_code, CONCAT(p.first_name, ' ', p.last_name) AS patient_name, p.contact_number AS patient_phone,
           u.full_name AS dentist_name
    FROM appointments a
    JOIN patients p ON a.patient_id = p.id
    JOIN users u ON a.dentist_id = u.id
    WHERE 1=1
";
$params = [];

if (!empty($search)) {
    $query .= " AND (a.appointment_code LIKE ? OR p.patient_code LIKE ? OR p.first_name LIKE ? OR p.last_name LIKE ? OR a.service_type LIKE ?)";
    $like = "%{$search}%";
    $params = array_merge($params, [$like, $like, $like, $like, $like]);
}

if (!empty($statusFilter)) {
    $query .= " AND a.status = ?";
    $params[] = $statusFilter;
}

if ($dentistFilter > 0) {
    $query .= " AND a.dentist_id = ?";
    $params[] = $dentistFilter;
}

if (!empty($dateFrom) && !empty($dateTo)) {
    $query .= " AND a.appointment_date BETWEEN ? AND ?";
    $params[] = $dateFrom;
    $params[] = $dateTo;
} elseif (!empty($dateFrom)) {
    $query .= " AND a.appointment_date >= ?";
    $params[] = $dateFrom;
} elseif (!empty($dateTo)) {
    $query .= " AND a.appointment_date <= ?";
    $params[] = $dateTo;
}

$query .= " ORDER BY a.appointment_date DESC, a.start_time DESC";

$stmt = $db->prepare($query);
$stmt->execute($params);
$appointments = $stmt->fetchAll(PDO::FETCH_ASSOC);

$dentists = $db->query("SELECT id, full_name FROM users WHERE role = 'Dentist' AND status = 'Active' ORDER BY full_name ASC")->fetchAll(PDO::FETCH_ASSOC);
$patientsDropdown = $db->query("SELECT id, patient_code, first_name, last_name, contact_number FROM patients WHERE is_archived = 0 ORDER BY last_name ASC, first_name ASC")->fetchAll(PDO::FETCH_ASSOC);
$servicesDropdown = $db->query("SELECT service_name, standard_fee, duration_minutes FROM services WHERE is_active = 1 ORDER BY category ASC, service_name ASC")->fetchAll(PDO::FETCH_ASSOC);

$preselectedPatientId = (int)($_GET['patient_id'] ?? 0);
$preselectedDentistId = (int)($_GET['dentist_id'] ?? 0);
$preselectedDate      = trim($_GET['date'] ?? date('Y-m-d'));
$autoOpenBooking      = (($_GET['action'] ?? '') === 'new' || $preselectedPatientId > 0);

function getBadgeClass($status) {
    $s = strtolower(trim(str_replace(' ', '-', $status)));
    return 'badge-' . $s;
}

require_once __DIR__ . '/../shared/header.php';
?>

<!-- Appointment Management Module Sub-Navigation -->
<div class="module-subnav">
    <div class="module-subnav-links">
        <a href="<?= $baseUrl ?>receptionist/appointments/appointments.php" class="module-subnav-tab active">
            <span class="material-symbols-outlined" style="font-size:18px;">event_available</span>
            <span>Manage Appointments (<?= count($appointments) ?>)</span>
        </a>
        <a href="<?= $baseUrl ?>receptionist/appointments/calendar.php" class="module-subnav-tab">
            <span class="material-symbols-outlined" style="font-size:18px;">calendar_month</span>
            <span>Appointment Calendar</span>
        </a>
        <a href="<?= $baseUrl ?>receptionist/appointments/history.php" class="module-subnav-tab">
            <span class="material-symbols-outlined" style="font-size:18px;">history</span>
            <span>Status Audit History</span>
        </a>
        <a href="<?= $baseUrl ?>receptionist/schedules/schedules.php" class="module-subnav-tab">
            <span class="material-symbols-outlined" style="font-size:18px;">calendar_clock</span>
            <span>Dentist Schedules</span>
        </a>
    </div>
    <button type="button" class="btn btn-teal btn-sm" onclick="openModal('bookApptModal')">
        <span class="material-symbols-outlined" style="font-size:16px;">add</span>
        <span>Book New Appointment</span>
    </button>
</div>

<!-- Receptionist Header Bar -->
<div class="card" style="margin-bottom:20px;">
    <div class="print-only-rec-appts-header">
        <h2><?= htmlspecialchars(get_clinic_setting('clinic_name', 'D.O.C Clinic')) ?></h2>
        <p>Patient Appointment Schedule &bull; Generated <?= date('M j, Y • g:i A') ?></p>
    </div>

    <div class="card-header" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;">
        <div>
            <h2 class="card-title">
                <span class="material-symbols-outlined" style="color:var(--primary);">event_available</span>
                <span>Manage Patient Appointments (<?= count($appointments) ?>)</span>
            </h2>
            <p style="font-size:13px;color:var(--text-secondary);margin-top:4px;">
                Schedule visits, approve online requests, perform check-ins, and coordinate with Dentist &amp; Admin calendars.
            </p>
        </div>

        <div class="rec-appts-header-actions" style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
            <button type="button" class="btn btn-teal" onclick="openModal('bookApptModal')">
                <span class="material-symbols-outlined">calendar_add_on</span>
                <span>Book Appointment</span>
            </button>
            <a href="calendar.php" class="btn btn-outline">
                <span class="material-symbols-outlined">calendar_month</span>
                <span>Calendar View</span>
            </a>
            <button type="button" class="btn btn-outline" onclick="printReceptionistAppointments()">
                <span class="material-symbols-outlined">print</span>
                <span>Print Schedule</span>
            </button>
        </div>
    </div>

    <!-- Filters -->
    <form method="GET" action="appointments.php" id="recApptFilterForm" class="filter-bar" style="display:flex;flex-direction:column;align-items:stretch;gap:12px;padding:16px 24px;border-bottom:1px solid var(--border);background:#faf8ff;">
        <input type="hidden" name="preset" id="recPresetInput" value="<?= htmlspecialchars($presetFilter) ?>">

        <!-- Row 1: Quick Period Buttons (Today, This Week, This Month, All) & Date Range (Start Date / End Date) -->
        <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;width:100%;">
            <div style="display:inline-flex;align-items:center;gap:6px;flex-wrap:wrap;">
                <?php
                $activePreset = $presetFilter;
                if (empty($activePreset) && empty($dateFrom) && empty($dateTo)) {
                    $activePreset = 'all';
                }
                ?>
                <button type="button"
                        class="btn btn-sm <?= $activePreset === 'today' ? 'btn-primary' : 'btn-outline' ?>"
                        onclick="applyRecDatePreset('today')">
                    Today
                </button>
                <button type="button"
                        class="btn btn-sm <?= $activePreset === 'this_week' ? 'btn-primary' : 'btn-outline' ?>"
                        onclick="applyRecDatePreset('this_week')">
                    This Week
                </button>
                <button type="button"
                        class="btn btn-sm <?= $activePreset === 'this_month' ? 'btn-primary' : 'btn-outline' ?>"
                        onclick="applyRecDatePreset('this_month')">
                    This Month
                </button>
                <button type="button"
                        class="btn btn-sm <?= $activePreset === 'all' ? 'btn-primary' : 'btn-outline' ?>"
                        onclick="applyRecDatePreset('all')">
                    All
                </button>
            </div>

            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                <div style="display:flex;align-items:center;gap:6px;">
                    <label for="recDateFrom" style="font-size:12px;font-weight:700;color:var(--text-secondary);">Start Date:</label>
                    <input type="date" name="date_from" id="recDateFrom" class="form-control" style="width:155px;height:38px;font-size:13px;" value="<?= htmlspecialchars($dateFrom) ?>">
                </div>

                <div style="display:flex;align-items:center;gap:6px;">
                    <label for="recDateTo" style="font-size:12px;font-weight:700;color:var(--text-secondary);">End Date:</label>
                    <input type="date" name="date_to" id="recDateTo" class="form-control" style="width:155px;height:38px;font-size:13px;" value="<?= htmlspecialchars($dateTo) ?>">
                </div>

                <button type="submit" class="btn btn-primary btn-sm" onclick="document.getElementById('recPresetInput').value='custom';" style="height:38px;padding:0 14px;">
                    <span class="material-symbols-outlined" style="font-size:16px;">filter_alt</span>
                    <span>Apply Date</span>
                </button>
            </div>
        </div>

        <!-- Row 2: Search, Status Filter, Doctor Filter & Reset -->
        <div style="display:flex;gap:12px;align-items:center;flex-wrap:wrap;width:100%;">
            <div class="search-input-wrapper" style="flex:1;min-width:220px;position:relative;">
                <span class="material-symbols-outlined" style="position:absolute;left:12px;top:50%;transform:translateY(-50%);color:var(--text-muted);">search</span>
                <input type="text" name="search" class="form-control search-input" style="padding-left:38px;width:100%;" value="<?= htmlspecialchars($search) ?>" placeholder="Search patient, code, procedure...">
            </div>

            <div style="min-width: 160px;">
                <select name="status" class="form-select" onchange="this.form.submit()">
                    <option value="">All Statuses</option>
                    <option value="Confirmed" <?= $statusFilter === 'Confirmed' ? 'selected' : '' ?>>Confirmed</option>
                    <option value="Pending" <?= $statusFilter === 'Pending' ? 'selected' : '' ?>>Pending</option>
                    <option value="In Progress" <?= $statusFilter === 'In Progress' ? 'selected' : '' ?>>In Progress</option>
                    <option value="Completed" <?= $statusFilter === 'Completed' ? 'selected' : '' ?>>Completed</option>
                    <option value="Rescheduled" <?= $statusFilter === 'Rescheduled' ? 'selected' : '' ?>>Rescheduled</option>
                    <option value="Cancelled" <?= $statusFilter === 'Cancelled' ? 'selected' : '' ?>>Cancelled</option>
                    <option value="No-Show" <?= $statusFilter === 'No-Show' ? 'selected' : '' ?>>No-Show</option>
                </select>
            </div>

            <div style="min-width: 190px;">
                <select name="dentist_id" class="form-select" onchange="this.form.submit()">
                    <option value="">All Doctors</option>
                    <?php foreach ($dentists as $d): ?>
                        <option value="<?= $d['id'] ?>" <?= $dentistFilter == $d['id'] ? 'selected' : '' ?>><?= htmlspecialchars($d['full_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <?php if (!empty($search) || !empty($statusFilter) || $dentistFilter > 0 || !empty($dateFrom) || !empty($dateTo) || (!empty($presetFilter) && $presetFilter !== 'all')): ?>
                <a href="appointments.php" class="btn btn-outline btn-sm" style="height:42px;padding:0 14px;display:inline-flex;align-items:center;justify-content:center;" title="Clear Filters">
                    <span class="material-symbols-outlined" style="font-size:16px;">close</span>
                    <span>Reset</span>
                </a>
            <?php endif; ?>
        </div>
    </form>

    <!-- Data Table -->
    <div class="table-responsive">
        <table class="data-table" id="recAppointmentsTable">
            <thead>
                <tr>
                    <th>Ref Code</th>
                    <th>Patient</th>
                    <th>Attending Doctor</th>
                    <th>Schedule</th>
                    <th>Service Type</th>
                    <th>Status</th>
                    <th style="text-align:right;">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($appointments)): ?>
                    <tr>
                        <td colspan="7" style="text-align:center;padding:36px;color:var(--text-muted);">
                            <span class="material-symbols-outlined" style="font-size:36px;display:block;margin-bottom:8px;">event_busy</span>
                            No appointments matched your search filter criteria.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($appointments as $apt): ?>
                        <tr>
                            <td>
                                <strong style="font-family:monospace;color:var(--primary);"><?= htmlspecialchars($apt['appointment_code']) ?></strong>
                            </td>
                            <td>
                                <div style="font-weight:700;color:var(--text-primary);"><?= htmlspecialchars($apt['patient_name']) ?></div>
                                <div style="font-size:11px;color:var(--text-muted);"><?= htmlspecialchars($apt['patient_code']) ?> &bull; <?= htmlspecialchars($apt['patient_phone']) ?></div>
                            </td>
                            <td>
                                <span style="font-weight:600;color:var(--text-secondary);"><?= htmlspecialchars($apt['dentist_name']) ?></span>
                            </td>
                            <td>
                                <div style="font-weight:600;color:var(--text-primary);"><?= date('M j, Y', strtotime($apt['appointment_date'])) ?></div>
                                <div style="font-size:12px;color:var(--text-muted);"><?= date('g:i A', strtotime($apt['start_time'])) ?> - <?= date('g:i A', strtotime($apt['end_time'])) ?></div>
                            </td>
                            <td>
                                <span style="font-size:13px;color:var(--text-secondary);"><?= htmlspecialchars($apt['service_type']) ?></span>
                            </td>
                            <td>
                                <span class="badge <?= getBadgeClass($apt['status']) ?>">
                                    <?= htmlspecialchars($apt['status']) ?>
                                </span>
                            </td>
                            <td>
                                <div class="table-action-group" style="justify-content:flex-end;display:flex;gap:6px;">
                                    <?php if (in_array($apt['status'], ['Confirmed', 'Approved', 'Rescheduled'])): ?>
                                        <form method="POST" action="appointments.php" style="display:inline;">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="fast_checkin">
                                            <input type="hidden" name="appointment_id" value="<?= $apt['id'] ?>">
                                            <button type="submit" class="btn btn-teal btn-sm" title="Check-in Patient">
                                                <span class="material-symbols-outlined" style="font-size:16px;">how_to_reg</span>
                                                <span>Check In</span>
                                            </button>
                                        </form>
                                    <?php endif; ?>

                                    <!-- Reschedule Modal Trigger -->
                                    <?php if (!in_array($apt['status'], ['Cancelled', 'Completed'])): ?>
                                        <button type="button"
                                                class="btn btn-outline btn-sm"
                                                title="Reschedule Appointment"
                                                onclick="openRescheduleModal(<?= (int)$apt['id'] ?>, '<?= htmlspecialchars($apt['appointment_code']) ?>', <?= (int)$apt['dentist_id'] ?>, '<?= htmlspecialchars($apt['appointment_date']) ?>', '<?= htmlspecialchars(substr($apt['start_time'], 0, 5)) ?>', '<?= htmlspecialchars(substr($apt['end_time'], 0, 5)) ?>')">
                                            <span class="material-symbols-outlined" style="font-size:16px;color:#7c3aed;">edit_calendar</span>
                                        </button>
                                    <?php endif; ?>

                                    <!-- Status Modal Trigger -->
                                    <button type="button" 
                                            class="btn btn-outline btn-sm" 
                                            title="Update Status"
                                            onclick="openStatusModal(<?= $apt['id'] ?>, '<?= htmlspecialchars($apt['status']) ?>', '<?= htmlspecialchars($apt['appointment_code']) ?>')">
                                        <span class="material-symbols-outlined" style="font-size:16px;">published_with_changes</span>
                                    </button>

                                    <?php if (!in_array($apt['status'], ['Cancelled', 'Completed'])): ?>
                                        <button type="button" 
                                                class="btn btn-outline btn-sm" 
                                                title="Cancel"
                                                onclick="openCancelModal(<?= $apt['id'] ?>, '<?= htmlspecialchars($apt['appointment_code']) ?>')">
                                            <span class="material-symbols-outlined" style="font-size:16px;color:var(--danger);">cancel</span>
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal: Update Status -->
<div class="modal-overlay" id="recStatusModal">
    <div class="modal-box">
        <div class="modal-header">
            <h3 class="modal-title">Update Visit Status</h3>
            <button type="button" class="modal-close-btn" onclick="closeModal('recStatusModal')">
                <span class="material-symbols-outlined">close</span>
            </button>
        </div>
        <form method="POST" action="appointments.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update_status">
            <input type="hidden" id="rec_status_appt_id" name="appointment_id" value="">
            <div class="modal-body">
                <div style="background:var(--bg-subtle);padding:12px;border-radius:var(--radius-md);margin-bottom:14px;font-size:13px;">
                    Appointment: <strong id="rec_status_code" style="color:var(--primary);"></strong>
                </div>
                <div class="form-group">
                    <label class="form-label">Status *</label>
                    <select id="rec_status_select" name="status" class="form-select" required>
                        <option value="Confirmed">Confirmed</option>
                        <option value="In Progress">In Progress</option>
                        <option value="Completed">Completed</option>
                        <option value="Rescheduled">Rescheduled</option>
                        <option value="Cancelled">Cancelled</option>
                        <option value="No-Show">No-Show</option>
                    </select>
                </div>
            </div>
            <div class="modal-footer" style="display:flex;justify-content:flex-end;gap:10px;padding:16px;border-top:1px solid var(--border);">
                <button type="button" class="btn btn-outline" onclick="closeModal('recStatusModal')">Cancel</button>
                <button type="submit" class="btn btn-teal">Save</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Cancel Appointment -->
<div class="modal-overlay" id="recCancelModal">
    <div class="modal-box">
        <div class="modal-header">
            <h3 class="modal-title" style="color:var(--danger);">Cancel Appointment</h3>
            <button type="button" class="modal-close-btn" onclick="closeModal('recCancelModal')">
                <span class="material-symbols-outlined">close</span>
            </button>
        </div>
        <form method="POST" action="appointments.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="cancel_appointment">
            <input type="hidden" id="rec_cancel_appt_id" name="appointment_id" value="">
            <div class="modal-body">
                <div style="background:#fef2f2;border:1px solid #fee2e2;padding:12px;border-radius:var(--radius-md);margin-bottom:14px;font-size:13px;color:#991b1b;">
                    Cancel appointment <strong id="rec_cancel_code"></strong>?
                </div>
                <div class="form-group">
                    <label class="form-label">Cancellation Reason</label>
                    <textarea name="cancellation_reason" class="form-control" rows="3" placeholder="Reason for cancellation..."></textarea>
                </div>
            </div>
            <div class="modal-footer" style="display:flex;justify-content:flex-end;gap:10px;padding:16px;border-top:1px solid var(--border);">
                <button type="button" class="btn btn-outline" onclick="closeModal('recCancelModal')">Dismiss</button>
                <button type="submit" class="btn btn-danger">Confirm Cancel</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Book New Appointment -->
<div class="modal-overlay" id="bookApptModal">
    <div class="modal-box modal-lg">
        <div class="modal-header">
            <h3 class="modal-title">Book New Patient Appointment</h3>
            <button type="button" class="modal-close-btn" onclick="closeModal('bookApptModal')">
                <span class="material-symbols-outlined">close</span>
            </button>
        </div>
        <form method="POST" action="appointments.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="book_appointment">
            <div class="modal-body">
                <div class="form-row">
                    <div class="form-group" style="flex:1.5;">
                        <label class="form-label">Select Patient *</label>
                        <select name="patient_id" class="form-control" required>
                            <option value="">-- Choose Registered Patient --</option>
                            <?php foreach ($patientsDropdown as $pt): ?>
                                <option value="<?= (int)$pt['id'] ?>" <?= ($preselectedPatientId === (int)$pt['id']) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($pt['last_name'] . ', ' . $pt['first_name'] . ' (' . $pt['patient_code'] . ')') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group" style="flex:1.5;">
                        <label class="form-label">Assign Attending Dentist *</label>
                        <select name="dentist_id" class="form-control" required>
                            <?php foreach ($dentists as $d): ?>
                                <option value="<?= (int)$d['id'] ?>" <?= ($preselectedDentistId === (int)$d['id']) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($d['full_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group" style="flex:1.5;">
                        <label class="form-label">Dental Procedure / Service *</label>
                        <select name="service_type" class="form-control" required>
                            <?php if (!empty($servicesDropdown)): ?>
                                <?php foreach ($servicesDropdown as $srv): ?>
                                    <option value="<?= htmlspecialchars($srv['service_name']) ?>">
                                        <?= htmlspecialchars($srv['service_name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <option value="Comprehensive Oral Examination & Consultation">Comprehensive Oral Examination &amp; Consultation</option>
                                <option value="Root Canal Therapy (Endodontics)">Root Canal Therapy (Endodontics)</option>
                                <option value="Oral Prophylaxis (Scaling & Polishing)">Oral Prophylaxis (Scaling &amp; Polishing)</option>
                                <option value="Composite Tooth Restoration (Filling)">Composite Tooth Restoration (Filling)</option>
                            <?php endif; ?>
                        </select>
                    </div>
                    <div class="form-group" style="flex:1;">
                        <label class="form-label">Initial Booking Status</label>
                        <select name="status" class="form-control">
                            <option value="Confirmed">Confirmed</option>
                            <option value="Pending">Pending Approval</option>
                        </select>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group" style="flex:1;">
                        <label class="form-label">Appointment Date *</label>
                        <input type="date" name="appointment_date" class="form-control" value="<?= htmlspecialchars($preselectedDate ?: date('Y-m-d')) ?>" required>
                    </div>
                    <div class="form-group" style="flex:1;">
                        <label class="form-label">Start Time *</label>
                        <input type="time" name="start_time" class="form-control" value="09:00" required>
                    </div>
                    <div class="form-group" style="flex:1;">
                        <label class="form-label">End Time *</label>
                        <input type="time" name="end_time" class="form-control" value="09:45" required>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label">Front Desk Notes / Chief Complaint</label>
                    <textarea name="notes" class="form-control" rows="2" placeholder="Patient symptoms, recall notes, or special requests..."></textarea>
                </div>
            </div>
            <div class="modal-footer" style="display:flex;justify-content:flex-end;gap:10px;padding:16px;border-top:1px solid var(--border);">
                <button type="button" class="btn btn-outline" onclick="closeModal('bookApptModal')">Cancel</button>
                <button type="submit" class="btn btn-teal">
                    <span class="material-symbols-outlined">event_available</span>
                    <span>Confirm &amp; Book Appointment</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Reschedule Appointment -->
<div class="modal-overlay" id="rescheduleApptModal">
    <div class="modal-box">
        <div class="modal-header">
            <h3 class="modal-title">Reschedule Appointment</h3>
            <button type="button" class="modal-close-btn" onclick="closeModal('rescheduleApptModal')">
                <span class="material-symbols-outlined">close</span>
            </button>
        </div>
        <form method="POST" action="appointments.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="reschedule_appointment">
            <input type="hidden" id="resched_appt_id" name="appointment_id" value="">
            <div class="modal-body">
                <div style="background:#f5f3ff;padding:10px 12px;border-radius:8px;margin-bottom:14px;font-size:13px;border:1px solid #ddd6fe;">
                    Rescheduling: <strong id="resched_appt_code" style="color:#6d28d9;"></strong>
                </div>
                <div class="form-group">
                    <label class="form-label">Attending Dentist *</label>
                    <select id="resched_dentist_id" name="dentist_id" class="form-control" required>
                        <?php foreach ($dentists as $d): ?>
                            <option value="<?= (int)$d['id'] ?>"><?= htmlspecialchars($d['full_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-row">
                    <div class="form-group" style="flex:1;">
                        <label class="form-label">New Date *</label>
                        <input type="date" id="resched_date" name="appointment_date" class="form-control" min="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="form-group" style="flex:1;">
                        <label class="form-label">Start Time *</label>
                        <input type="time" id="resched_start" name="start_time" class="form-control" min="09:00" max="16:00" required onchange="syncReschedEndTime()">
                    </div>
                    <div class="form-group" style="flex:1;">
                        <label class="form-label">End Time *</label>
                        <input type="time" id="resched_end" name="end_time" class="form-control" min="10:00" max="17:00" required>
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label">Reason for Rescheduling</label>
                    <input type="text" name="reschedule_reason" class="form-control" value="Patient requested new schedule at Front Desk">
                </div>
            </div>
            <div class="modal-footer" style="display:flex;justify-content:flex-end;gap:10px;padding:16px;border-top:1px solid var(--border);">
                <button type="button" class="btn btn-outline" onclick="closeModal('rescheduleApptModal')">Cancel</button>
                <button type="submit" class="btn btn-teal">Save New Schedule</button>
            </div>
        </form>
    </div>
</div>

<script>
function openStatusModal(id, status, code) {
    document.getElementById('rec_status_appt_id').value = id;
    document.getElementById('rec_status_code').textContent = code;
    document.getElementById('rec_status_select').value = status;
    openModal('recStatusModal');
}
function openCancelModal(id, code) {
    document.getElementById('rec_cancel_appt_id').value = id;
    document.getElementById('rec_cancel_code').textContent = code;
    openModal('recCancelModal');
}
function syncReschedEndTime() {
    var startEl = document.getElementById('resched_start');
    var endEl = document.getElementById('resched_end');
    if (!startEl || !endEl || !startEl.value) return;
    var parts = startEl.value.split(':');
    if (parts.length < 2) return;
    var h = parseInt(parts[0], 10);
    var m = parseInt(parts[1], 10);
    if (isNaN(h) || isNaN(m)) return;
    var endH = Math.min(23, h + 1);
    endEl.value = String(endH).padStart(2, '0') + ':' + String(m).padStart(2, '0');
}
function openRescheduleModal(id, code, dentistId, dateStr, startStr, endStr) {
    document.getElementById('resched_appt_id').value = id;
    document.getElementById('resched_appt_code').textContent = code;
    document.getElementById('resched_dentist_id').value = dentistId;
    document.getElementById('resched_date').value = dateStr;
    document.getElementById('resched_start').value = startStr;
    document.getElementById('resched_end').value = endStr;
    openModal('rescheduleApptModal');
}
function printReceptionistAppointments() {
    window.print();
}
function applyRecDatePreset(preset) {
    const form = document.getElementById('recApptFilterForm');
    const presetInput = document.getElementById('recPresetInput');
    const fromInput = document.getElementById('recDateFrom');
    const toInput = document.getElementById('recDateTo');
    if (presetInput) presetInput.value = preset;
    if (preset === 'all') {
        if (fromInput) fromInput.value = '';
        if (toInput) toInput.value = '';
    }
    if (form) form.submit();
}
<?php if ($autoOpenBooking): ?>
document.addEventListener('DOMContentLoaded', function() {
    openModal('bookApptModal');
});
<?php endif; ?>
</script>

<?php
require_once __DIR__ . '/../shared/footer.php';
?>
