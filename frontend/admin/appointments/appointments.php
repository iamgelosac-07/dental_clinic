<?php
/**
 * Appointments Management Module - Admin Portal
 * Location: dental_clinic/frontend/appointments/appointments.php
 */
$pageTitle = 'Appointments';
$activeNav = 'appointments';
$customCss = 'appointments.css?v=' . time();
$customJs  = 'appointments.js?v=' . time();

require_once __DIR__ . '/../../../backend/config/session.php';
require_once __DIR__ . '/../../../backend/config/database.php';
require_once __DIR__ . '/../../../backend/config/notifications.php';
requireAdminAuth();

$db = getDB();
backfill_missing_admin_bills();
$currentAdminId = (int)($_SESSION['user_id'] ?? 1);

// -------------------------------------------------------------
// POST Request Actions
// -------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    // 1. Create Appointment
    if ($action === 'create_appointment') {
        $patientId       = (int)($_POST['patient_id'] ?? 0);
        $dentistId       = (int)($_POST['dentist_id'] ?? 0);
        $appointmentDate = trim($_POST['appointment_date'] ?? '');
        $startTime       = trim($_POST['start_time'] ?? '');
        $endTime         = trim($_POST['end_time'] ?? '');
        $serviceType     = trim($_POST['service_type'] ?? '');
        $notes           = trim($_POST['notes'] ?? '');

        if (!$patientId || !$dentistId || empty($appointmentDate) || empty($startTime) || empty($endTime) || empty($serviceType)) {
            set_flash('error', 'All required booking fields must be completed.');
            header("Location: appointments.php?action=new");
            exit;
        }

        if (date('l', strtotime($appointmentDate)) === 'Monday') {
            set_flash('error', 'The clinic is closed on Mondays. Please select a date from Tuesday to Sunday.');
            header("Location: appointments.php?action=new");
            exit;
        }

        if ($endTime <= $startTime) {
            set_flash('error', 'End time must be later than start time.');
            header("Location: appointments.php?action=new");
            exit;
        }

        // Schedule Conflict Validation for Dentist
        $conflictStmt = $db->prepare("
            SELECT COUNT(*) FROM appointments
            WHERE dentist_id = ? 
              AND appointment_date = ?
              AND status NOT IN ('Cancelled', 'Rejected')
              AND ((start_time < ? AND end_time > ?))
        ");
        $conflictStmt->execute([$dentistId, $appointmentDate, $endTime, $startTime]);
        if ($conflictStmt->fetchColumn() > 0) {
            set_flash('error', 'Schedule conflict: Selected dentist already has an appointment during this slot.');
            header("Location: appointments.php?action=new");
            exit;
        }

        try {
            $db->beginTransaction();

            $year = date('Y', strtotime($appointmentDate));
            $nextSeq = (int)$db->query("SELECT COALESCE(MAX(id), 0) + 1 FROM appointments")->fetchColumn();
            $appointmentCode = sprintf("APT-%s-%04d", $year, $nextSeq);

            $insertStmt = $db->prepare("
                INSERT INTO appointments (
                    appointment_code, patient_id, dentist_id, appointment_date,
                    start_time, end_time, service_type, status, notes,
                    created_by, created_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, 'Confirmed', ?, ?, NOW())
            ");
            $insertStmt->execute([
                $appointmentCode,
                $patientId,
                $dentistId,
                $appointmentDate,
                $startTime,
                $endTime,
                $serviceType,
                $notes,
                $currentAdminId
            ]);
            $newApptId = (int)$db->lastInsertId();

            $histStmt = $db->prepare("
                INSERT INTO appointment_history (appointment_id, previous_status, new_status, changed_by, change_reason)
                VALUES (?, NULL, 'Confirmed', ?, 'Booked via Admin Portal')
            ");
            $histStmt->execute([$newApptId, $currentAdminId]);

            $db->commit();

            log_activity('CREATE_APPOINTMENT', 'appointments', $newApptId, "Booked {$appointmentCode} for patient ID {$patientId} on {$appointmentDate}");

            if (function_exists('send_patient_notification')) {
                send_patient_notification(
                    $patientId,
                    $newApptId,
                    'APPOINTMENT_SCHEDULED',
                    'Appointment Confirmed',
                    "Your appointment ({$appointmentCode}) for {$serviceType} on {$appointmentDate} at " . date('g:i A', strtotime($startTime)) . " has been scheduled."
                );
            }
            if (function_exists('schedule_reminders_for_appointment')) {
                schedule_reminders_for_appointment($newApptId);
            }

            set_flash('success', "Appointment {$appointmentCode} scheduled.");
        } catch (Exception $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log("Create appointment error: " . $e->getMessage());
            set_flash('error', 'Failed to schedule appointment.');
        }

        header("Location: appointments.php");
        exit;
    }

    // 2. Reschedule Appointment
    elseif ($action === 'reschedule_appointment') {
        $apptId       = (int)($_POST['appointment_id'] ?? 0);
        $newDate      = trim($_POST['appointment_date'] ?? '');
        $newStartTime = trim($_POST['start_time'] ?? '');
        $newEndTime   = trim($_POST['end_time'] ?? '');

        $fetchStmt = $db->prepare("SELECT * FROM appointments WHERE id = ?");
        $fetchStmt->execute([$apptId]);
        $appt = $fetchStmt->fetch(PDO::FETCH_ASSOC);

        if (!$appt || empty($newDate) || empty($newStartTime) || empty($newEndTime)) {
            set_flash('error', 'Invalid appointment or reschedule details.');
            header("Location: appointments.php");
            exit;
        }

        if (date('l', strtotime($newDate)) === 'Monday') {
            set_flash('error', 'The clinic is closed on Mondays. Please select a date from Tuesday to Sunday.');
            header("Location: appointments.php");
            exit;
        }

        if ($newEndTime <= $newStartTime) {
            set_flash('error', 'End time must be later than start time.');
            header("Location: appointments.php");
            exit;
        }

        $conflictStmt = $db->prepare("
            SELECT COUNT(*) FROM appointments
            WHERE dentist_id = ? 
              AND appointment_date = ?
              AND id != ?
              AND status NOT IN ('Cancelled', 'Rejected')
              AND ((start_time < ? AND end_time > ?))
        ");
        $conflictStmt->execute([$appt['dentist_id'], $newDate, $apptId, $newEndTime, $newStartTime]);
        if ($conflictStmt->fetchColumn() > 0) {
            set_flash('error', 'Schedule conflict: Dentist already has an appointment during this time slot.');
            header("Location: appointments.php");
            exit;
        }

        try {
            $db->beginTransaction();

            $prevStatus = $appt['status'];
            $updateStmt = $db->prepare("
                UPDATE appointments 
                SET appointment_date = ?, start_time = ?, end_time = ?, status = 'Rescheduled', updated_at = NOW()
                WHERE id = ?
            ");
            $updateStmt->execute([$newDate, $newStartTime, $newEndTime, $apptId]);

            $histStmt = $db->prepare("
                INSERT INTO appointment_history (appointment_id, previous_status, new_status, changed_by, change_reason)
                VALUES (?, ?, 'Rescheduled', ?, ?)
            ");
            $histStmt->execute([
                $apptId,
                $prevStatus,
                $currentAdminId,
                "Rescheduled to {$newDate} " . date('g:i A', strtotime($newStartTime))
            ]);

            $db->commit();

            log_activity('RESCHEDULE_APPOINTMENT', 'appointments', $apptId, "Rescheduled to {$newDate} {$newStartTime}-{$newEndTime}");

            if (function_exists('send_patient_notification')) {
                send_patient_notification(
                    $appt['patient_id'],
                    $apptId,
                    'APPOINTMENT_RESCHEDULED',
                    'Appointment Rescheduled',
                    "Your appointment ({$appt['appointment_code']}) has been moved to {$newDate} at " . date('g:i A', strtotime($newStartTime)) . "."
                );
            }
            if (function_exists('schedule_reminders_for_appointment')) {
                schedule_reminders_for_appointment($apptId);
            }

            set_flash('success', "Appointment {$appt['appointment_code']} rescheduled.");
        } catch (Exception $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log("Reschedule error: " . $e->getMessage());
            set_flash('error', 'Failed to reschedule appointment.');
        }

        header("Location: appointments.php");
        exit;
    }

    // 3. Cancel Appointment
    elseif ($action === 'cancel_appointment') {
        $apptId = (int)($_POST['appointment_id'] ?? 0);
        $reason = trim($_POST['cancellation_reason'] ?? '');
        if ($reason === '') {
            $reason = 'Cancelled by administrator.';
        }

        $fetchStmt = $db->prepare("SELECT * FROM appointments WHERE id = ?");
        $fetchStmt->execute([$apptId]);
        $appt = $fetchStmt->fetch(PDO::FETCH_ASSOC);

        if (!$appt) {
            set_flash('error', 'Appointment not found.');
            header("Location: appointments.php");
            exit;
        }

        try {
            $db->beginTransaction();

            $prevStatus = $appt['status'];
            $cancelStmt = $db->prepare("
                UPDATE appointments 
                SET status = 'Cancelled', cancellation_reason = ?, updated_at = NOW()
                WHERE id = ?
            ");
            $cancelStmt->execute([$reason, $apptId]);

            $histStmt = $db->prepare("
                INSERT INTO appointment_history (appointment_id, previous_status, new_status, changed_by, change_reason)
                VALUES (?, ?, 'Cancelled', ?, ?)
            ");
            $histStmt->execute([$apptId, $prevStatus, $currentAdminId, $reason]);

            $db->commit();

            log_activity('CANCEL_APPOINTMENT', 'appointments', $apptId, "Cancelled. Reason: {$reason}");

            if (function_exists('send_patient_notification')) {
                send_patient_notification(
                    $appt['patient_id'],
                    $apptId,
                    'APPOINTMENT_CANCELLED',
                    'Appointment Cancelled',
                    "Your appointment ({$appt['appointment_code']}) has been cancelled. Reason: {$reason}"
                );
            }

            set_flash('success', "Appointment {$appt['appointment_code']} cancelled.");
        } catch (Exception $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log("Cancel error: " . $e->getMessage());
            set_flash('error', 'Failed to cancel appointment.');
        }

        header("Location: appointments.php");
        exit;
    }

    // 4. Update Status
    elseif ($action === 'update_status') {
        $apptId    = (int)($_POST['appointment_id'] ?? 0);
        $newStatus = trim($_POST['status'] ?? '');
        $allowedStatuses = ['Pending', 'Confirmed', 'In Progress', 'Completed', 'Cancelled', 'Rejected', 'Rescheduled', 'No-Show'];

        if (!in_array($newStatus, $allowedStatuses, true)) {
            set_flash('error', 'Invalid appointment status.');
            header("Location: appointments.php");
            exit;
        }

        $fetchStmt = $db->prepare("SELECT * FROM appointments WHERE id = ?");
        $fetchStmt->execute([$apptId]);
        $appt = $fetchStmt->fetch(PDO::FETCH_ASSOC);

        if (!$appt) {
            set_flash('error', 'Appointment not found.');
            header("Location: appointments.php");
            exit;
        }

        try {
            $db->beginTransaction();

            $checkInExtra = "";
            $params = [$newStatus];
            if ($newStatus === 'Checked-in') {
                $checkInExtra = ", check_in_time = NOW(), checked_in_by = ?";
                $params[] = $currentAdminId;
            } elseif ($newStatus === 'Approved' || $newStatus === 'Confirmed') {
                $checkInExtra = ", approved_at = NOW(), reviewed_by = ?";
                $params[] = $currentAdminId;
            }
            $params[] = $apptId;

            $statusStmt = $db->prepare("UPDATE appointments SET status = ? $checkInExtra, updated_at = NOW() WHERE id = ?");
            $statusStmt->execute($params);

            $histStmt = $db->prepare("
                INSERT INTO appointment_history (appointment_id, previous_status, new_status, changed_by, change_reason)
                VALUES (?, ?, ?, ?, 'Status updated by Admin')
            ");
            $histStmt->execute([$apptId, $appt['status'], $newStatus, $currentAdminId]);

            // Auto-generate Cashier bill when marked Completed
            $syncedBillNum = null;
            if ($newStatus === 'Completed') {
                $syncedBillNum = sync_appointment_bill($apptId, $currentAdminId);
            }

            $db->commit();

            log_activity('UPDATE_APPOINTMENT_STATUS', 'appointments', $apptId, "Status updated from {$appt['status']} to {$newStatus}" . ($syncedBillNum ? " (Bill {$syncedBillNum} synced to Cashier)" : ""));
            set_flash('success', "Status updated to {$newStatus}" . ($syncedBillNum ? " and queued for Cashier ({$syncedBillNum})." : "."));
        } catch (Exception $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log("Update status error: " . $e->getMessage());
            set_flash('error', 'Failed to update status.');
        }

        header("Location: appointments.php");
        exit;
    }

    // 5. Delete Appointment (moves to Archived)
    elseif ($action === 'delete_appointment') {
        $apptId = (int)($_POST['appointment_id'] ?? 0);
        if ($apptId > 0) {
            try {
                $fetchStmt = $db->prepare("SELECT appointment_code FROM appointments WHERE id = ?");
                $fetchStmt->execute([$apptId]);
                $appt = $fetchStmt->fetch(PDO::FETCH_ASSOC);

                if ($appt) {
                    $db->prepare("UPDATE appointments SET is_archived = 1, updated_at = NOW() WHERE id = ?")->execute([$apptId]);

                    log_activity('ARCHIVE_APPOINTMENT', 'appointments', $apptId, "Archived appointment {$appt['appointment_code']}");
                    set_flash('success', "Moved appointment {$appt['appointment_code']} to Archived.");
                }
            } catch (Exception $e) {
                error_log("Archive appointment error: " . $e->getMessage());
                set_flash('error', 'Unable to archive appointment.');
            }
        }
        header("Location: appointments.php");
        exit;
    }

    // 6. Restore Archived Appointment
    elseif ($action === 'restore_appointment') {
        $apptId = (int)($_POST['appointment_id'] ?? 0);
        if ($apptId > 0) {
            try {
                $fetchStmt = $db->prepare("SELECT appointment_code FROM appointments WHERE id = ?");
                $fetchStmt->execute([$apptId]);
                $appt = $fetchStmt->fetch(PDO::FETCH_ASSOC);

                if ($appt) {
                    $db->prepare("UPDATE appointments SET is_archived = 0, updated_at = NOW() WHERE id = ?")->execute([$apptId]);

                    log_activity('RESTORE_APPOINTMENT', 'appointments', $apptId, "Restored appointment {$appt['appointment_code']}");
                    set_flash('success', "Restored appointment {$appt['appointment_code']}.");
                }
            } catch (Exception $e) {
                error_log("Restore appointment error: " . $e->getMessage());
                set_flash('error', 'Unable to restore appointment.');
            }
        }
        header("Location: appointments.php?tab=archived");
        exit;
    }
}

// -------------------------------------------------------------
// GET Data Retrieval
// -------------------------------------------------------------
$patients = $db->query("
    SELECT id, patient_code, first_name, last_name, contact_number, email 
    FROM patients 
    WHERE is_archived = 0 
    ORDER BY last_name ASC, first_name ASC
")->fetchAll(PDO::FETCH_ASSOC);

$dentists = $db->query("
    SELECT id, full_name, email, contact_number 
    FROM users 
    WHERE role = 'Dentist' AND status = 'Active' 
    ORDER BY full_name ASC
")->fetchAll(PDO::FETCH_ASSOC);

$appointments = $db->query("
    SELECT 
        a.*,
        p.patient_code,
        CONCAT(p.first_name, ' ', p.last_name) AS patient_name,
        p.contact_number AS patient_phone,
        u.full_name AS dentist_name
    FROM appointments a
    JOIN patients p ON a.patient_id = p.id
    JOIN users u ON a.dentist_id = u.id
    ORDER BY a.appointment_date DESC, a.start_time DESC
")->fetchAll(PDO::FETCH_ASSOC);

$apptBillStmt = $db->prepare("SELECT bill_number, status AS bill_status, total_amount AS bill_total FROM bills WHERE appointment_id = ? ORDER BY id DESC LIMIT 1");
$apptRecStmt  = $db->prepare("SELECT id AS dental_record_id, record_code AS dental_record_code FROM dental_records WHERE appointment_id = ? ORDER BY id DESC LIMIT 1");
foreach ($appointments as &$apptRow) {
    $apptRow['bill_number'] = null;
    $apptRow['bill_status'] = null;
    $apptRow['bill_total'] = null;
    $apptRow['dental_record_id'] = null;
    $apptRow['dental_record_code'] = null;

    $aid = (int)$apptRow['id'];
    $apptBillStmt->execute([$aid]);
    if ($bRow = $apptBillStmt->fetch(PDO::FETCH_ASSOC)) {
        $apptRow['bill_number'] = $bRow['bill_number'];
        $apptRow['bill_status'] = $bRow['bill_status'];
        $apptRow['bill_total']  = $bRow['bill_total'];
    }
    $apptRecStmt->execute([$aid]);
    if ($rRow = $apptRecStmt->fetch(PDO::FETCH_ASSOC)) {
        $apptRow['dental_record_id']   = $rRow['dental_record_id'];
        $apptRow['dental_record_code'] = $rRow['dental_record_code'];
    }
}
unset($apptRow);

// Fetch active services from DB with fallback
$servicesList = [];
try {
    $servicesList = $db->query("SELECT service_name FROM services WHERE is_active = 1 ORDER BY service_name ASC")->fetchAll(PDO::FETCH_COLUMN);
} catch (Exception $e) {
    $servicesList = [];
}
if (empty($servicesList)) {
    $servicesList = [
        'Comprehensive Oral Examination & X-Ray',
        'Routine Dental Cleaning & Scaling',
        'Composite Tooth Filling (Light-Cured)',
        'Simple Tooth Extraction',
        'Surgical Wisdom Tooth Removal',
        'Root Canal Therapy Evaluation',
        'Orthodontic Bracket Adjustment',
        'Porcelain Dental Crown & Bridge Prep',
        'In-Clinic Laser Teeth Whitening',
    ];
}

// Metric KPI Totals & Pill Counts
$todayDate = date('Y-m-d');
$counts = [
    'all'       => 0,
    'today'     => 0,
    'pending'   => 0,
    'upcoming'  => 0,
    'completed' => 0,
    'cancelled' => 0,
    'archived'  => 0,
];

foreach ($appointments as $a) {
    if (!empty($a['is_archived'])) {
        $counts['archived']++;
        continue;
    }
    $counts['all']++;
    $st = $a['status'];
    if ($a['appointment_date'] === $todayDate && !in_array($st, ['Cancelled', 'Rejected'], true)) {
        $counts['today']++;
    }
    if ($st === 'Pending') {
        $counts['pending']++;
    }
    if (in_array($st, ['Confirmed', 'Approved', 'Rescheduled', 'Checked-in'], true) && $a['appointment_date'] >= $todayDate) {
        $counts['upcoming']++;
    }
    if ($st === 'Completed') {
        $counts['completed']++;
    }
    if (in_array($st, ['Cancelled', 'Rejected', 'No-Show'], true)) {
        $counts['cancelled']++;
    }
}

// 7-Day Calendar Week Preparation
$isCalendarRequested = isset($_GET['week_date']) || (isset($_GET['view']) && $_GET['view'] === 'calendar');
$calRefDate = $_GET['week_date'] ?? $todayDate;
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $calRefDate)) {
    $calRefDate = $todayDate;
}
$calTimestamp = strtotime($calRefDate);
$dayOfWeek = (int)date('N', $calTimestamp);
$weekStartTimestamp = strtotime('-' . ($dayOfWeek - 1) . ' days', $calTimestamp);
$prevWeekDate = date('Y-m-d', strtotime('-7 days', $weekStartTimestamp));
$nextWeekDate = date('Y-m-d', strtotime('+7 days', $weekStartTimestamp));

$weekDays = [];
for ($i = 0; $i < 7; $i++) {
    $currentDay = date('Y-m-d', strtotime("+{$i} days", $weekStartTimestamp));
    $weekDays[$currentDay] = [
        'date'         => $currentDay,
        'day_name'     => date('D', strtotime($currentDay)),
        'day_num'      => date('M j', strtotime($currentDay)),
        'is_today'     => ($currentDay === $todayDate),
        'is_closed'    => (date('N', strtotime($currentDay)) == 1),
        'appointments' => []
    ];
}

foreach ($appointments as $a) {
    if (isset($weekDays[$a['appointment_date']])) {
        $weekDays[$a['appointment_date']]['appointments'][] = $a;
    }
}

function getChipClass($status) {
    $s = strtolower(trim($status));
    if ($s === 'pending') return 'chip-pending';
    if ($s === 'approved' || $s === 'confirmed' || $s === 'rescheduled') return 'chip-confirmed';
    if ($s === 'checked-in') return 'chip-checked-in';
    if ($s === 'in progress') return 'chip-in-progress';
    if ($s === 'completed') return 'chip-completed';
    if ($s === 'cancelled' || $s === 'rejected') return 'chip-cancelled';
    if ($s === 'no-show' || $s === 'noshow') return 'chip-noshow';
    return 'chip-confirmed';
}

function getBadgeClass($status) {
    $s = strtolower(trim(str_replace(' ', '-', $status)));
    return 'badge-' . $s;
}

require_once __DIR__ . '/../shared/header.php';
?>

<script>
document.body.setAttribute('data-today-date', '<?= $todayDate ?>');
document.body.setAttribute('data-default-view', '<?= $isCalendarRequested ? 'calendar' : 'table' ?>');
window.APPT_CAL_REF_DATE = '<?= $calRefDate ?>';
window.APPT_CALENDAR_DATA = <?= json_encode(array_map(function ($a) {
    return [
        'id' => (int)$a['id'],
        'appointment_code' => $a['appointment_code'] ?? '',
        'appointment_date' => $a['appointment_date'] ?? '',
        'start_time_label' => !empty($a['start_time']) ? date('g:i A', strtotime($a['start_time'])) : '',
        'patient_name' => $a['patient_name'] ?? '',
        'dentist_id' => (string)($a['dentist_id'] ?? ''),
        'dentist_name' => $a['dentist_name'] ?? '',
        'service_type' => $a['service_type'] ?? '',
        'status' => $a['status'] ?? '',
        'is_archived' => !empty($a['is_archived']) ? '1' : '0',
        'chip_class' => getChipClass($a['status'] ?? ''),
    ];
}, $appointments), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
</script>

<!-- 4 Summary KPI Tiles -->
<div class="appts-metrics-grid">
    <div class="appt-metric-card">
        <div class="appt-metric-info">
            <span class="appt-metric-label">Today's Visits</span>
            <div class="appt-metric-value"><?= number_format($counts['today']) ?></div>
        </div>
        <div class="appt-metric-icon">
            <span class="material-symbols-outlined">today</span>
        </div>
    </div>

    <div class="appt-metric-card">
        <div class="appt-metric-info">
            <span class="appt-metric-label">Pending Requests</span>
            <div class="appt-metric-value"><?= number_format($counts['pending']) ?></div>
        </div>
        <div class="appt-metric-icon">
            <span class="material-symbols-outlined">pending_actions</span>
        </div>
    </div>

    <div class="appt-metric-card">
        <div class="appt-metric-info">
            <span class="appt-metric-label">Upcoming Visits</span>
            <div class="appt-metric-value"><?= number_format($counts['upcoming']) ?></div>
        </div>
        <div class="appt-metric-icon">
            <span class="material-symbols-outlined">event_available</span>
        </div>
    </div>

    <div class="appt-metric-card">
        <div class="appt-metric-info">
            <span class="appt-metric-label">Completed</span>
            <div class="appt-metric-value"><?= number_format($counts['completed']) ?></div>
        </div>
        <div class="appt-metric-icon">
            <span class="material-symbols-outlined">task_alt</span>
        </div>
    </div>
</div>

<!-- Main Appointments Card -->
<div class="card appts-card">
    <div class="print-only-appts-header">
        <h2><?= htmlspecialchars(get_clinic_setting('clinic_name', 'D.O.C Clinic')) ?></h2>
        <p>Appointment Schedule Report &bull; Generated <?= date('M j, Y • g:i A') ?></p>
    </div>

    <div class="appts-header">
        <div>
            <h2 class="appts-title">Appointment Schedule</h2>
            <p class="appts-subtitle">Manage bookings, patient check-ins, and weekly specialist calendars</p>
        </div>

        <div class="appts-header-actions">
            <div class="view-mode-toggle">
                <button type="button" class="view-mode-btn <?= !$isCalendarRequested ? 'active' : '' ?>" id="tableViewBtn">
                    <span class="material-symbols-outlined">table_rows</span>
                    <span>List</span>
                </button>
                <button type="button" class="view-mode-btn <?= $isCalendarRequested ? 'active' : '' ?>" id="calViewBtn">
                    <span class="material-symbols-outlined">calendar_month</span>
                    <span>Week</span>
                </button>
            </div>

            <button type="button" class="btn btn-outline" onclick="printAppointmentSchedule()">
                <span class="material-symbols-outlined" style="font-size:18px;">print</span>
                <span>Print Schedule</span>
            </button>
        </div>
    </div>

    <!-- Search & Filter Toolbar -->
    <div class="appts-toolbar">
        <div class="appts-filters-right">
            <div class="appts-search-box">
                <span class="material-symbols-outlined">search</span>
                <input type="text" id="appointmentSearchInput" class="form-control search-input" placeholder="Search by patient name, appointment code, dentist, or service..." oninput="applyApptFilters()">
            </div>

            <select id="apptTabFilterSelect" class="form-select appt-status-select" onchange="applyApptFilters()">
                <option value="all">All (<?= $counts['all'] ?>)</option>
                <option value="today">Today (<?= $counts['today'] ?>)</option>
                <option value="pending">Pending (<?= $counts['pending'] ?>)</option>
                <option value="upcoming">Upcoming (<?= $counts['upcoming'] ?>)</option>
                <option value="completed">Completed (<?= $counts['completed'] ?>)</option>
                <option value="cancelled">Cancelled (<?= $counts['cancelled'] ?>)</option>
                <option value="archived">Archived (<?= $counts['archived'] ?>)</option>
            </select>

            <?php $defaultDateFilter = isset($_GET['week_date']) ? 'all' : 'today'; ?>
            <select id="apptDateFilterSelect" class="form-select appt-status-select" onchange="applyApptFilters()" title="Filter by Date">
                <option value="today" <?= $defaultDateFilter === 'today' ? 'selected' : '' ?>>Today</option>
                <option value="this_week" <?= $defaultDateFilter === 'this_week' ? 'selected' : '' ?>>This Week</option>
                <option value="this_month" <?= $defaultDateFilter === 'this_month' ? 'selected' : '' ?>>This Month</option>
                <option value="all" <?= $defaultDateFilter === 'all' ? 'selected' : '' ?>>All</option>
            </select>

            <select id="dentistFilterSelect" class="form-select appt-dentist-select" onchange="applyApptFilters()">
                <option value="">All Dentists</option>
                <?php foreach ($dentists as $d): ?>
                    <option value="<?= (int)$d['id'] ?>"><?= htmlspecialchars($d['full_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>

    <!-- VIEW 1: DATA TABLE -->
    <div id="tableViewContainer" class="table-view-container <?= $isCalendarRequested ? 'hidden' : '' ?>">
        <div class="table-responsive">
            <table class="data-table" id="appointmentsTable">
                <thead>
                    <tr>
                        <th>Patient</th>
                        <th>Date &amp; Time</th>
                        <th>Dentist &amp; Procedure</th>
                        <th>Status</th>
                        <th style="text-align:right;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($appointments)): ?>
                        <tr>
                            <td colspan="5" class="appts-empty">No appointments scheduled yet.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($appointments as $apt):
                            $isAptArchived = !empty($apt['is_archived']);
                        ?>
                            <tr class="appt-row"
                                data-status="<?= htmlspecialchars($apt['status']) ?>"
                                data-date="<?= htmlspecialchars($apt['appointment_date']) ?>"
                                data-dentist-id="<?= (int)$apt['dentist_id'] ?>"
                                data-archived="<?= $isAptArchived ? '1' : '0' ?>">
                                <td>
                                    <div class="appt-cell-name"><?= htmlspecialchars($apt['patient_name']) ?></div>
                                    <div class="appt-cell-sub">
                                        <span class="appt-code-inline"><?= htmlspecialchars($apt['appointment_code']) ?></span>
                                        <span>&bull; </span>
                                        <a href="../patients/patients.php?search=<?= urlencode($apt['patient_code']) ?>"
                                           style="color:var(--text-secondary);text-decoration:none;"
                                           title="View patient record">
                                            <?= htmlspecialchars($apt['patient_code']) ?>
                                        </a>
                                    </div>
                                </td>
                                <td>
                                    <div class="appt-cell-primary">
                                        <?= date('M j, Y', strtotime($apt['appointment_date'])) ?>
                                        <?php if ($apt['appointment_date'] === $todayDate): ?>
                                            <span class="today-tag">Today</span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="appt-cell-sub">
                                        <?= date('g:i A', strtotime($apt['start_time'])) ?> &ndash; <?= date('g:i A', strtotime($apt['end_time'])) ?>
                                    </div>
                                </td>
                                <td>
                                    <div class="appt-cell-primary"><?= htmlspecialchars($apt['service_type']) ?></div>
                                    <div class="appt-cell-sub" style="color:var(--primary);font-weight:600;"><?= htmlspecialchars($apt['dentist_name']) ?></div>
                                </td>
                                <td>
                                    <span class="badge <?= getBadgeClass($apt['status']) ?>">
                                        <?= htmlspecialchars($apt['status']) ?>
                                    </span>
                                    <?php if (!empty($apt['dental_record_code'])): ?>
                                        <div class="appt-cell-sub" style="margin-top:4px;">
                                            <a href="../dental_records/dental_records.php?search=<?= urlencode($apt['dental_record_code']) ?>"
                                               style="font-family:monospace;font-size:11px;color:var(--primary);text-decoration:none;"
                                               title="View linked clinical dental record">
                                                Chart &bull; <?= htmlspecialchars($apt['dental_record_code']) ?>
                                            </a>
                                        </div>
                                    <?php endif; ?>
                                    <?php if (!empty($apt['bill_number'])): ?>
                                        <div class="appt-cell-sub" style="margin-top:2px;">
                                            <span style="font-family:monospace;font-size:11px;color:var(--primary);">
                                                <?= htmlspecialchars($apt['bill_status']) ?> &bull; <?= htmlspecialchars($apt['bill_number']) ?>
                                            </span>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="table-action-group">
                                        <?php if ($apt['status'] === 'Pending'): ?>
                                            <form method="POST" action="appointments.php" style="display:inline;">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="update_status">
                                                <input type="hidden" name="appointment_id" value="<?= (int)$apt['id'] ?>">
                                                <input type="hidden" name="status" value="Confirmed">
                                                <button type="submit" class="action-btn action-btn-primary" title="Approve appointment">
                                                    <span class="material-symbols-outlined">check</span>
                                                    <span>Approve</span>
                                                </button>
                                            </form>
                                        <?php endif; ?>

                                        <?php if (!empty($apt['dental_record_code'])): ?>
                                            <a href="../dental_records/dental_records.php?search=<?= urlencode($apt['dental_record_code']) ?>"
                                               class="action-btn"
                                               title="View linked clinical record (<?= htmlspecialchars($apt['dental_record_code']) ?>)">
                                                <span class="material-symbols-outlined">clinical_notes</span>
                                            </a>
                                        <?php elseif (!in_array($apt['status'], ['Cancelled', 'Rejected'], true)): ?>
                                            <a href="../dental_records/dental_records.php?action=new&patient_id=<?= (int)$apt['patient_id'] ?>&dentist_id=<?= (int)$apt['dentist_id'] ?>&appointment_id=<?= (int)$apt['id'] ?>"
                                               class="action-btn"
                                               title="Log clinical dental record for this visit">
                                                <span class="material-symbols-outlined">post_add</span>
                                            </a>
                                        <?php endif; ?>

                                        <button type="button"
                                                class="action-btn"
                                                title="Update status"
                                                onclick="openStatusModal(<?= (int)$apt['id'] ?>, '<?= htmlspecialchars(addslashes($apt['status']), ENT_QUOTES, 'UTF-8') ?>', '<?= htmlspecialchars(addslashes($apt['appointment_code']), ENT_QUOTES, 'UTF-8') ?>')">
                                            <span class="material-symbols-outlined">swap_horiz</span>
                                            <span>Status</span>
                                        </button>

                                        <button type="button"
                                                class="action-btn"
                                                title="Reschedule"
                                                onclick='openRescheduleModal(<?= htmlspecialchars(json_encode($apt), ENT_QUOTES, "UTF-8") ?>)'>
                                            <span class="material-symbols-outlined">edit_calendar</span>
                                        </button>

                                        <?php if (!in_array($apt['status'], ['Cancelled', 'Completed', 'Rejected'], true)): ?>
                                            <button type="button"
                                                    class="action-btn"
                                                    title="Cancel appointment"
                                                    onclick="openCancelModal(<?= (int)$apt['id'] ?>, '<?= htmlspecialchars(addslashes($apt['appointment_code']), ENT_QUOTES, 'UTF-8') ?>')">
                                                <span class="material-symbols-outlined">block</span>
                                            </button>
                                        <?php endif; ?>

                                        <?php if ($isAptArchived): ?>
                                            <form method="POST" action="appointments.php" style="display:inline;">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="restore_appointment">
                                                <input type="hidden" name="appointment_id" value="<?= (int)$apt['id'] ?>">
                                                <button type="submit" class="action-btn action-btn-restore" title="Restore appointment">
                                                    <span class="material-symbols-outlined">restore_from_trash</span>
                                                    <span>Restore</span>
                                                </button>
                                            </form>
                                        <?php else: ?>
                                            <button type="button"
                                                    class="action-btn action-btn-danger"
                                                    title="Move appointment to Archived"
                                                    onclick="openDeleteApptModal(<?= (int)$apt['id'] ?>, '<?= htmlspecialchars(addslashes($apt['appointment_code']), ENT_QUOTES, 'UTF-8') ?>', '<?= htmlspecialchars(addslashes($apt['patient_name']), ENT_QUOTES, 'UTF-8') ?>')">
                                                <span class="material-symbols-outlined">delete</span>
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <tr id="apptsFilterEmptyRow" style="display:none;">
                            <td colspan="5" class="appts-empty">No appointments match the selected filters.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- VIEW 2: 7-DAY CALENDAR GRID -->
    <div id="calendarViewContainer" class="calendar-view-container <?= $isCalendarRequested ? 'active' : '' ?>">
        <div class="calendar-header-bar">
            <div class="calendar-nav-btns">
                <a href="appointments.php?week_date=<?= $prevWeekDate ?>" class="action-btn">
                    <span class="material-symbols-outlined">chevron_left</span>
                    <span>Prev</span>
                </a>
                <a href="appointments.php?week_date=<?= $todayDate ?>" class="action-btn">
                    <span>Today</span>
                </a>
                <a href="appointments.php?week_date=<?= $nextWeekDate ?>" class="action-btn">
                    <span>Next</span>
                    <span class="material-symbols-outlined">chevron_right</span>
                </a>
            </div>

            <div class="calendar-range-label" id="calendarRangeLabel">
                <?= date('M j, Y', $weekStartTimestamp) ?> &ndash; <?= date('M j, Y', strtotime('+6 days', $weekStartTimestamp)) ?>
            </div>
        </div>

        <div class="calendar-grid" id="calendarGrid">
            <?php foreach ($weekDays as $day): ?>
                <div class="calendar-day-cell <?= $day['is_today'] ? 'today' : '' ?> <?= !empty($day['is_closed']) ? 'closed-day' : '' ?>">
                    <div class="calendar-day-header">
                        <span class="cal-day-name"><?= $day['day_name'] ?></span>
                        <span class="cal-day-num"><?= $day['day_num'] ?></span>
                    </div>

                    <div class="calendar-day-list">
                        <?php if (!empty($day['is_closed']) && empty($day['appointments'])): ?>
                            <span class="cal-no-visits" style="color:#ef4444; font-weight:600;">Clinic Closed</span>
                        <?php elseif (empty($day['appointments'])): ?>
                            <span class="cal-no-visits">No visits</span>
                        <?php else: ?>
                            <?php foreach ($day['appointments'] as $apptItem): ?>
                                <button type="button"
                                        class="calendar-appt-chip <?= getChipClass($apptItem['status']) ?>"
                                        title="<?= htmlspecialchars($apptItem['appointment_code']) ?> • <?= htmlspecialchars($apptItem['patient_name']) ?> (<?= htmlspecialchars($apptItem['service_type']) ?>)"
                                        onclick="openStatusModal(<?= (int)$apptItem['id'] ?>, '<?= htmlspecialchars(addslashes($apptItem['status']), ENT_QUOTES, 'UTF-8') ?>', '<?= htmlspecialchars(addslashes($apptItem['appointment_code']), ENT_QUOTES, 'UTF-8') ?>')">
                                    <span class="chip-time"><?= date('g:i A', strtotime($apptItem['start_time'])) ?></span>
                                    <span class="chip-patient"><?= htmlspecialchars($apptItem['patient_name']) ?></span>
                                </button>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<!-- MODAL 1: BOOK NEW APPOINTMENT -->
<div class="modal-overlay" id="bookAppointmentModal">
    <div class="modal-box modal-lg">
        <div class="modal-header">
            <div>
                <h3 class="modal-title">Book Appointment</h3>
                <p class="modal-subtitle">Schedule a clinical visit and assign a specialist</p>
            </div>
            <button type="button" class="modal-close-btn" onclick="closeModal('bookAppointmentModal')">
                <span class="material-symbols-outlined">close</span>
            </button>
        </div>
        <form method="POST" action="appointments.php" id="bookAppointmentForm">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create_appointment">

            <div class="modal-body">
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Patient *</label>
                        <select name="patient_id" id="book_patient_id" class="form-select" required>
                            <option value="">Select patient...</option>
                            <?php foreach ($patients as $p): ?>
                                <option value="<?= (int)$p['id'] ?>">
                                    <?= htmlspecialchars($p['last_name'] . ', ' . $p['first_name']) ?> (<?= htmlspecialchars($p['patient_code']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Assigned Dentist *</label>
                        <select name="dentist_id" id="book_dentist_id" class="form-select" required>
                            <option value="">Select dentist...</option>
                            <?php foreach ($dentists as $d): ?>
                                <option value="<?= (int)$d['id'] ?>"><?= htmlspecialchars($d['full_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="form-row appt-time-row">
                    <div class="form-group">
                        <label class="form-label">Date *</label>
                        <input type="date" name="appointment_date" class="form-control" value="<?= date('Y-m-d') ?>" min="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Start Time *</label>
                        <input type="time" id="book_start_time" name="start_time" class="form-control" value="09:00" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">End Time *</label>
                        <input type="time" id="book_end_time" name="end_time" class="form-control" value="10:00" required>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label">Dental Procedure / Service *</label>
                    <input type="text" name="service_type" class="form-control" list="servicesDatalist" placeholder="Select or type procedure..." required>
                    <datalist id="servicesDatalist">
                        <?php foreach ($servicesList as $srv): ?>
                            <option value="<?= htmlspecialchars($srv) ?>">
                        <?php endforeach; ?>
                    </datalist>
                </div>

                <div class="form-group" style="margin-bottom:0;">
                    <label class="form-label">Clinical Notes</label>
                    <textarea name="notes" class="form-control" rows="3" placeholder="Chief complaint, special requests, or pre-visit notes"></textarea>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('bookAppointmentModal')">Cancel</button>
                <button type="submit" class="btn btn-primary">
                    <span class="material-symbols-outlined" style="font-size:18px;">check</span>
                    <span>Confirm Booking</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL 2: RESCHEDULE APPOINTMENT -->
<div class="modal-overlay" id="rescheduleAppointmentModal">
    <div class="modal-box" style="max-width:460px;">
        <div class="modal-header">
            <div>
                <h3 class="modal-title">Reschedule Appointment</h3>
                <p class="modal-subtitle">Move visit to a new date and time slot</p>
            </div>
            <button type="button" class="modal-close-btn" onclick="closeModal('rescheduleAppointmentModal')">
                <span class="material-symbols-outlined">close</span>
            </button>
        </div>
        <form method="POST" action="appointments.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="reschedule_appointment">
            <input type="hidden" id="reschedule_appt_id" name="appointment_id" value="">

            <div class="modal-body">
                <div class="appt-modal-ref">
                    <span>Reference</span>
                    <strong id="reschedule_code_display">APT-0000</strong>
                </div>

                <div class="form-group">
                    <label class="form-label">New Date *</label>
                    <input type="date" id="reschedule_date" name="appointment_date" class="form-control" required>
                </div>

                <div class="form-row">
                    <div class="form-group" style="margin-bottom:0;">
                        <label class="form-label">Start Time *</label>
                        <input type="time" id="reschedule_start_time" name="start_time" class="form-control" required>
                    </div>
                    <div class="form-group" style="margin-bottom:0;">
                        <label class="form-label">End Time *</label>
                        <input type="time" id="reschedule_end_time" name="end_time" class="form-control" required>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('rescheduleAppointmentModal')">Cancel</button>
                <button type="submit" class="btn btn-primary">
                    <span class="material-symbols-outlined" style="font-size:18px;">edit_calendar</span>
                    <span>Save Reschedule</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL 3: CANCEL APPOINTMENT -->
<div class="modal-overlay" id="cancelAppointmentModal">
    <div class="modal-box" style="max-width:460px;">
        <div class="modal-header">
            <div>
                <h3 class="modal-title">Cancel Appointment</h3>
                <p class="modal-subtitle">Release the time slot and notify the patient</p>
            </div>
            <button type="button" class="modal-close-btn" onclick="closeModal('cancelAppointmentModal')">
                <span class="material-symbols-outlined">close</span>
            </button>
        </div>
        <form method="POST" action="appointments.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="cancel_appointment">
            <input type="hidden" id="cancel_appt_id" name="appointment_id" value="">

            <div class="modal-body">
                <div class="appt-modal-ref">
                    <span>Reference</span>
                    <strong id="cancel_code_display">APT-0000</strong>
                </div>

                <div class="form-group" style="margin-bottom:0;">
                    <label class="form-label">Reason for Cancellation</label>
                    <textarea id="cancellation_reason" name="cancellation_reason" class="form-control" rows="3" placeholder="Patient request, specialist unavailable, or emergency"></textarea>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('cancelAppointmentModal')">Keep Visit</button>
                <button type="submit" class="btn btn-danger">
                    <span class="material-symbols-outlined" style="font-size:18px;">block</span>
                    <span>Confirm Cancel</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL 4: UPDATE STATUS -->
<div class="modal-overlay" id="statusAppointmentModal">
    <div class="modal-box" style="max-width:440px;">
        <div class="modal-header">
            <div>
                <h3 class="modal-title">Update Status</h3>
                <p class="modal-subtitle">Change clinical workflow state for this visit</p>
            </div>
            <button type="button" class="modal-close-btn" onclick="closeModal('statusAppointmentModal')">
                <span class="material-symbols-outlined">close</span>
            </button>
        </div>
        <form method="POST" action="appointments.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update_status">
            <input type="hidden" id="status_appt_id" name="appointment_id" value="">

            <div class="modal-body">
                <div class="appt-modal-ref">
                    <span>Reference</span>
                    <strong id="status_code_display">APT-0000</strong>
                </div>

                <div class="form-group" style="margin-bottom:0;">
                    <label class="form-label">Appointment Status *</label>
                    <select id="update_status_select" name="status" class="form-select" required>
                        <option value="Confirmed">Confirmed</option>
                        <option value="Pending">Pending</option>
                        <option value="In Progress">In Progress</option>
                        <option value="Completed">Completed</option>
                        <option value="Rescheduled">Rescheduled</option>
                        <option value="Cancelled">Cancelled</option>
                        <option value="No-Show">No-Show</option>
                    </select>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('statusAppointmentModal')">Cancel</button>
                <button type="submit" class="btn btn-primary">
                    <span class="material-symbols-outlined" style="font-size:18px;">check</span>
                    <span>Save Status</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL 5: DELETE APPOINTMENT -->
<div class="modal-overlay" id="deleteAppointmentModal">
    <div class="modal-box" style="max-width:440px;">
        <div class="modal-header">
            <div>
                <h3 class="modal-title">Delete Appointment</h3>
                <p class="modal-subtitle">Permanently remove this appointment record</p>
            </div>
            <button type="button" class="modal-close-btn" onclick="closeModal('deleteAppointmentModal')">
                <span class="material-symbols-outlined">close</span>
            </button>
        </div>
        <form method="POST" action="appointments.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="delete_appointment">
            <input type="hidden" id="delete_appt_id" name="appointment_id" value="">

            <div class="modal-body">
                <div class="appt-modal-ref">
                    <span id="delete_appt_patient_display">Patient Name</span>
                    <strong id="delete_appt_code_display">APT-0000</strong>
                </div>
                <p class="delete-warning-text">
                    Are you sure you want to permanently delete this appointment from the database?
                </p>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('deleteAppointmentModal')">Cancel</button>
                <button type="submit" class="btn btn-danger">
                    <span class="material-symbols-outlined" style="font-size:18px;">delete</span>
                    <span>Delete Appointment</span>
                </button>
            </div>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../shared/footer.php'; ?>
