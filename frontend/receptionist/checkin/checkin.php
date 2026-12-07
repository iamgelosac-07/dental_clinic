<?php
/**
 * Receptionist Patient Check-In Module
 * Location: dental_clinic/frontend/receptionist/checkin/checkin.php
 */
require_once __DIR__ . '/../../../backend/config/session.php';
require_once __DIR__ . '/../../../backend/config/database.php';
requireReceptionistAuth();

$db = getDB();
$currentUserId = get_auth_user_id();
$todayDate = date('Y-m-d');

// ==========================================
// 1. PROCESS-FIRST ACTIONS
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    // Action A: Check-In Patient
    if ($action === 'checkin_patient') {
        $apptId = (int)($_POST['appointment_id'] ?? 0);

        $stmt = $db->prepare("
            SELECT a.*, p.first_name, p.last_name, p.patient_code 
            FROM appointments a
            JOIN patients p ON a.patient_id = p.id
            WHERE a.id = ?
        ");
        $stmt->execute([$apptId]);
        $appt = $stmt->fetch();

        if (!$appt) {
            set_flash('error', 'Appointment record was not found.');
        } elseif ($appt['status'] === 'Checked-in') {
            set_flash('error', "Patient {$appt['first_name']} {$appt['last_name']} is already checked in.");
        } elseif (in_array($appt['status'], ['Completed', 'Cancelled', 'No-Show'])) {
            set_flash('error', "Cannot check in appointment with status {$appt['status']}.");
        } else {
            $now = date('Y-m-d H:i:s');
            $db->beginTransaction();
            try {
                $upd = $db->prepare("
                    UPDATE appointments 
                    SET status = 'Checked-in', check_in_time = ?, checked_in_by = ? 
                    WHERE id = ?
                ");
                $upd->execute([$now, $currentUserId, $apptId]);

                $hist = $db->prepare("
                    INSERT INTO appointment_history (appointment_id, previous_status, new_status, changed_by, change_reason)
                    VALUES (?, ?, 'Checked-in', ?, 'Patient arrived and checked in at reception desk')
                ");
                $hist->execute([$apptId, $appt['status'], $currentUserId]);

                if (!empty($appt['dentist_id'])) {
                    $db->prepare("INSERT IGNORE INTO patient_assignments (patient_id, dentist_id, assigned_by, assignment_date, notes, status) VALUES (?, ?, ?, CURDATE(), 'Assigned upon Front Desk check-in', 'Active')")
                       ->execute([(int)$appt['patient_id'], (int)$appt['dentist_id'], $currentUserId]);
                    $db->prepare("INSERT INTO notifications (user_id, patient_id, appointment_id, notification_type, title, message) VALUES (?, ?, ?, 'System', ?, ?)")
                       ->execute([
                           (int)$appt['dentist_id'],
                           (int)$appt['patient_id'],
                           $apptId,
                           "Patient Checked In: {$appt['first_name']} {$appt['last_name']}",
                           "{$appt['first_name']} {$appt['last_name']} ({$appt['patient_code']}) has arrived for {$appt['service_type']}."
                       ]);
                }

                $db->commit();
                log_activity('PATIENT_CHECKIN', 'appointments', $apptId, "Checked in {$appt['first_name']} {$appt['last_name']} ({$appt['appointment_code']})");
                set_flash('success', "Patient {$appt['first_name']} {$appt['last_name']} successfully checked in! Placed in the doctor's waiting queue.");
                header("Location: checkin.php");
                exit;
            } catch (Exception $e) {
                $db->rollBack();
                set_flash('error', 'Check-in processing error: ' . $e->getMessage());
            }
        }
    }

    // Action B: Start Consultation (Move to In Progress)
    elseif ($action === 'start_consultation') {
        $apptId = (int)($_POST['appointment_id'] ?? 0);

        $stmt = $db->prepare("SELECT a.*, p.first_name, p.last_name FROM appointments a JOIN patients p ON a.patient_id = p.id WHERE a.id = ?");
        $stmt->execute([$apptId]);
        $appt = $stmt->fetch();

        if ($appt && $appt['status'] === 'Checked-in') {
            $db->beginTransaction();
            try {
                $upd = $db->prepare("UPDATE appointments SET status = 'In Progress' WHERE id = ?");
                $upd->execute([$apptId]);

                $hist = $db->prepare("
                    INSERT INTO appointment_history (appointment_id, previous_status, new_status, changed_by, change_reason)
                    VALUES (?, 'Checked-in', 'In Progress', ?, 'Patient called into dental clinic operatory')
                ");
                $hist->execute([$apptId, $currentUserId]);

                $db->commit();
                log_activity('APPOINTMENT_IN_PROGRESS', 'appointments', $apptId, "Started consultation for {$appt['appointment_code']}");
                set_flash('success', "Patient {$appt['first_name']} {$appt['last_name']} called into consultation (Status: In Progress).");
                header("Location: checkin.php");
                exit;
            } catch (Exception $e) {
                $db->rollBack();
                set_flash('error', 'Failed updating status: ' . $e->getMessage());
            }
        }
    }

    // Action C: Complete Consultation / Front Desk Checkout
    elseif ($action === 'complete_consultation') {
        $apptId = (int)($_POST['appointment_id'] ?? 0);

        $stmt = $db->prepare("SELECT a.*, p.first_name, p.last_name FROM appointments a JOIN patients p ON a.patient_id = p.id WHERE a.id = ?");
        $stmt->execute([$apptId]);
        $appt = $stmt->fetch();

        if ($appt && in_array($appt['status'], ['In Progress', 'Checked-in'])) {
            $db->beginTransaction();
            try {
                $upd = $db->prepare("UPDATE appointments SET status = 'Completed' WHERE id = ?");
                $upd->execute([$apptId]);

                $hist = $db->prepare("
                    INSERT INTO appointment_history (appointment_id, previous_status, new_status, changed_by, change_reason)
                    VALUES (?, ?, 'Completed', ?, 'Front desk visit checkout completed')
                ");
                $hist->execute([$apptId, $appt['status'], $currentUserId]);

                $db->commit();
                if (function_exists('sync_appointment_bill')) {
                    sync_appointment_bill($apptId, $currentUserId);
                }
                log_activity('APPOINTMENT_COMPLETE', 'appointments', $apptId, "Completed visit for {$appt['appointment_code']}");
                set_flash('success', "Visit completed for {$appt['first_name']} {$appt['last_name']} and synced to Cashier Billing.");
                header("Location: checkin.php");
                exit;
            } catch (Exception $e) {
                $db->rollBack();
                set_flash('error', 'Error completing appointment: ' . $e->getMessage());
            }
        }
    }

    // Action D: Mark as No-Show
    elseif ($action === 'mark_noshow') {
        $apptId = (int)($_POST['appointment_id'] ?? 0);

        $stmt = $db->prepare("SELECT a.*, p.first_name, p.last_name FROM appointments a JOIN patients p ON a.patient_id = p.id WHERE a.id = ?");
        $stmt->execute([$apptId]);
        $appt = $stmt->fetch();

        if ($appt && in_array($appt['status'], ['Pending', 'Confirmed'])) {
            $db->beginTransaction();
            try {
                $upd = $db->prepare("UPDATE appointments SET status = 'No-Show' WHERE id = ?");
                $upd->execute([$apptId]);

                $hist = $db->prepare("
                    INSERT INTO appointment_history (appointment_id, previous_status, new_status, changed_by, change_reason)
                    VALUES (?, ?, 'No-Show', ?, 'Patient failed to appear for scheduled appointment')
                ");
                $hist->execute([$apptId, $appt['status'], $currentUserId]);

                $db->commit();
                log_activity('APPOINTMENT_NOSHOW', 'appointments', $apptId, "Marked {$appt['appointment_code']} as No-Show");
                set_flash('warning', "Appointment marked as No-Show.");
                header("Location: checkin.php");
                exit;
            } catch (Exception $e) {
                $db->rollBack();
                set_flash('error', 'Error marking no-show: ' . $e->getMessage());
            }
        }
    }

    // Action E: Quick Walk-in Registration & Check-in
    elseif ($action === 'quick_walkin') {
        $patientId   = (int)($_POST['patient_id'] ?? 0);
        $dentistId   = (int)($_POST['dentist_id'] ?? 0);
        $serviceType = trim($_POST['service_type'] ?? '');
        $notes       = trim($_POST['notes'] ?? 'Walk-in patient without prior reservation');

        if (!$patientId || !$dentistId || empty($serviceType)) {
            set_flash('error', 'Please select patient, dentist, and dental procedure for walk-in visit.');
        } else {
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

                $currentTime = date('H:i:s');
                $endTime = date('H:i:s', strtotime('+45 minutes'));
                $now = date('Y-m-d H:i:s');

                $ins = $db->prepare("
                    INSERT INTO appointments (
                        appointment_code, patient_id, dentist_id, appointment_date,
                        start_time, end_time, service_type, status, notes, 
                        created_by, check_in_time, checked_in_by
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, 'Checked-in', ?, ?, ?, ?)
                ");
                $ins->execute([
                    $apptCode, $patientId, $dentistId, $todayDate,
                    $currentTime, $endTime, $serviceType, $notes,
                    $currentUserId, $now, $currentUserId
                ]);
                $newApptId = (int)$db->lastInsertId();

                $hist = $db->prepare("
                    INSERT INTO appointment_history (appointment_id, previous_status, new_status, changed_by, change_reason)
                    VALUES (?, NULL, 'Checked-in', ?, 'Immediate walk-in registration and check-in')
                ");
                $hist->execute([$newApptId, $currentUserId]);

                $db->prepare("INSERT IGNORE INTO patient_assignments (patient_id, dentist_id, assigned_by, assignment_date, notes, status) VALUES (?, ?, ?, CURDATE(), 'Walk-in assigned at Front Desk', 'Active')")
                   ->execute([$patientId, $dentistId, $currentUserId]);

                $db->prepare("INSERT INTO notifications (user_id, patient_id, appointment_id, notification_type, title, message) VALUES (?, ?, ?, 'System', ?, ?)")
                   ->execute([
                       $dentistId,
                       $patientId,
                       $newApptId,
                       "Walk-In Patient Checked In ({$apptCode})",
                       "Walk-in patient arrived for {$serviceType} and is waiting in the lobby."
                   ]);

                $db->commit();
                log_activity('WALKIN_CHECKIN', 'appointments', $newApptId, "Walk-in check-in {$apptCode}");
                set_flash('success', "Walk-in appointment {$apptCode} created and patient immediately checked in!");
                header("Location: checkin.php");
                exit;
            } catch (Exception $e) {
                $db->rollBack();
                set_flash('error', 'Walk-in booking failed: ' . $e->getMessage());
            }
        }
    }
}

// ==========================================
// 2. QUERY TODAY'S APPOINTMENTS & METRICS
// ==========================================
$searchQuery = trim($_GET['search'] ?? '');
$filterTab   = trim($_GET['tab'] ?? 'all'); // 'all', 'ready', 'waiting', 'progress', 'done'

// Metric Counts for Today
$metricStmt = $db->prepare("
    SELECT 
        COUNT(*) AS total_today,
        SUM(CASE WHEN status IN ('Pending', 'Confirmed') THEN 1 ELSE 0 END) AS pending_checkin,
        SUM(CASE WHEN status = 'Checked-in' THEN 1 ELSE 0 END) AS waiting_count,
        SUM(CASE WHEN status = 'In Progress' THEN 1 ELSE 0 END) AS progress_count,
        SUM(CASE WHEN status = 'Completed' THEN 1 ELSE 0 END) AS completed_count
    FROM appointments 
    WHERE appointment_date = ?
");
$metricStmt->execute([$todayDate]);
$metrics = $metricStmt->fetch();

// Fetch Today's Appointments with Patient and Dentist Details
$sql = "
    SELECT a.*, 
           p.patient_code, p.first_name, p.last_name, p.contact_number,
           mh.allergies,
           u.full_name AS dentist_name,
           cb.full_name AS checked_in_by_name,
           b.status AS billing_status, b.bill_number, b.balance_amount
    FROM appointments a
    JOIN patients p ON a.patient_id = p.id
    LEFT JOIN medical_histories mh ON mh.patient_id = p.id
    JOIN users u ON a.dentist_id = u.id
    LEFT JOIN users cb ON a.checked_in_by = cb.id
    LEFT JOIN bills b ON b.appointment_id = a.id
    WHERE a.appointment_date = ?
";
$params = [$todayDate];

if (!empty($searchQuery)) {
    $sql .= " AND (a.appointment_code LIKE ? OR p.patient_code LIKE ? OR p.first_name LIKE ? OR p.last_name LIKE ? OR p.contact_number LIKE ?)";
    $like = "%{$searchQuery}%";
    $params = array_merge($params, [$like, $like, $like, $like, $like]);
}

if ($filterTab === 'ready') {
    $sql .= " AND a.status IN ('Pending', 'Confirmed')";
} elseif ($filterTab === 'waiting') {
    $sql .= " AND a.status = 'Checked-in'";
} elseif ($filterTab === 'progress') {
    $sql .= " AND a.status = 'In Progress'";
} elseif ($filterTab === 'done') {
    $sql .= " AND a.status = 'Completed'";
}

$sql .= " ORDER BY 
    CASE 
        WHEN a.status = 'Checked-in' THEN 1
        WHEN a.status = 'In Progress' THEN 2
        WHEN a.status IN ('Confirmed', 'Pending') THEN 3
        ELSE 4
    END,
    a.start_time ASC";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$todayAppointments = $stmt->fetchAll();

// Lookups for Walk-in Modal
$registeredPatients = $db->query("SELECT id, patient_code, first_name, last_name, contact_number FROM patients WHERE is_archived = 0 ORDER BY last_name ASC")->fetchAll();
$activeDentists = $db->query("SELECT id, full_name FROM users WHERE role = 'Dentist' AND status = 'Active' ORDER BY full_name ASC")->fetchAll();
$activeServices = $db->query("SELECT service_name, duration_minutes, standard_fee AS cost FROM services WHERE is_active = 1 ORDER BY service_name ASC")->fetchAll();

$pageTitle = 'Check-in / Patient Visits — Desk';
$activeNav = 'checkin';
require_once __DIR__ . '/../shared/header.php';
?>

<!-- Check-in / Patient Visits Module Sub-Navigation -->
<div class="module-subnav">
    <div class="module-subnav-links">
        <a href="<?= $baseUrl ?>receptionist/checkin/checkin.php" class="module-subnav-tab active">
            <span class="material-symbols-outlined" style="font-size:18px;">how_to_reg</span>
            <span>Check-in Desk &amp; Walk-ins</span>
        </a>
        <a href="<?= $baseUrl ?>receptionist/checkin/waiting_list.php" class="module-subnav-tab">
            <span class="material-symbols-outlined" style="font-size:18px;">hourglass_top</span>
            <span>Live Waiting Queue (<?= (int)$metrics['waiting_count'] ?>)</span>
        </a>
        <a href="<?= $baseUrl ?>receptionist/schedules/schedules.php" class="module-subnav-tab">
            <span class="material-symbols-outlined" style="font-size:18px;">calendar_clock</span>
            <span>Dentist Schedules</span>
        </a>
    </div>
    <button type="button" class="btn btn-teal btn-sm" onclick="openWalkinModal()">
        <span class="material-symbols-outlined" style="font-size:16px;">person_add</span>
        <span>Check-in Walk-in Patient</span>
    </button>
</div>

<!-- Header Banner -->
<div class="card" style="margin-bottom: 20px;">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:16px;">
        <div>
            <h1 style="font-size:22px; font-weight:800; color:var(--text-primary); display:flex; align-items:center; gap:8px;">
                <span class="material-symbols-outlined" style="color:var(--primary); font-size:28px;">how_to_reg</span>
                Front Desk Patient Check-In
            </h1>
            <p style="font-size:13px; color:var(--text-secondary); margin-top:2px;">
                Manage clinic arrivals for <?= date('l, F j, Y') ?>. Check in scheduled appointments and handle walk-ins.
            </p>
        </div>

        <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
            <a href="waiting_list.php" class="btn btn-secondary btn-sm" style="display:inline-flex; align-items:center; gap:6px;">
                <span class="material-symbols-outlined" style="font-size:16px;">hourglass_top</span>
                Live Waiting Queue (<?= (int)$metrics['waiting_count'] ?>)
            </a>
            <button type="button" class="btn btn-primary btn-sm" onclick="openWalkinModal()" style="display:inline-flex; align-items:center; gap:6px;">
                <span class="material-symbols-outlined" style="font-size:16px;">person_add</span>
                Check-in Walk-in Patient
            </button>
        </div>
    </div>
</div>

<!-- Quick Metric Status Counters -->
<div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(180px, 1fr)); gap:14px; margin-bottom:20px;">
    <a href="checkin.php?tab=all" style="text-decoration:none;">
        <div class="card" style="padding:14px;transition:transform 0.15s ease;">
            <div style="font-size:11px; font-weight:700; color:var(--text-muted); text-transform:uppercase;">Today's Total Visits</div>
            <div style="font-size:22px; font-weight:800; color:#7c3aed; margin-top:4px;"><?= (int)$metrics['total_today'] ?></div>
        </div>
    </a>

    <a href="checkin.php?tab=ready" style="text-decoration:none;">
        <div class="card" style="padding:14px; transition:transform 0.15s ease;">
            <div style="font-size:11px; font-weight:700; color:var(--text-muted); text-transform:uppercase;">Awaiting Arrival</div>
            <div style="font-size:22px; font-weight:800; color:#7c3aed; margin-top:4px;"><?= (int)$metrics['pending_checkin'] ?></div>
        </div>
    </a>

    <a href="checkin.php?tab=waiting" style="text-decoration:none;">
        <div class="card" style="padding:14px; transition:transform 0.15s ease;">
            <div style="font-size:11px; font-weight:700; color:var(--text-muted); text-transform:uppercase;">Waiting in Lobby</div>
            <div style="font-size:22px; font-weight:800; color:#7c3aed; margin-top:4px;"><?= (int)$metrics['waiting_count'] ?></div>
        </div>
    </a>

    <a href="checkin.php?tab=progress" style="text-decoration:none;">
        <div class="card" style="padding:14px; transition:transform 0.15s ease;">
            <div style="font-size:11px; font-weight:700; color:var(--text-muted); text-transform:uppercase;">In Consultation</div>
            <div style="font-size:22px; font-weight:800; color:#7c3aed; margin-top:4px;"><?= (int)$metrics['progress_count'] ?></div>
        </div>
    </a>

    <a href="checkin.php?tab=done" style="text-decoration:none;">
        <div class="card" style="padding:14px; transition:transform 0.15s ease;">
            <div style="font-size:11px; font-weight:700; color:var(--text-muted); text-transform:uppercase;">Completed Today</div>
            <div style="font-size:22px; font-weight:800; color:#7c3aed; margin-top:4px;"><?= (int)$metrics['completed_count'] ?></div>
        </div>
    </a>
</div>

<!-- Search & Tab Filter Bar -->
<div class="card" style="margin-bottom: 20px;">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:14px;">
        <!-- Filter Tabs -->
        <div style="display:inline-flex; border:1px solid var(--border); border-radius:var(--radius-sm); overflow:hidden;">
            <a href="checkin.php?tab=all&search=<?= urlencode($searchQuery) ?>" 
               style="padding:7px 14px; font-size:12px; font-weight:700; text-decoration:none; background:<?= ($filterTab==='all') ? 'var(--primary)' : '#fff' ?>; color:<?= ($filterTab==='all') ? '#fff' : 'var(--text-secondary)' ?>;">
                All Today (<?= (int)$metrics['total_today'] ?>)
            </a>
            <a href="checkin.php?tab=ready&search=<?= urlencode($searchQuery) ?>" 
               style="padding:7px 14px; font-size:12px; font-weight:700; text-decoration:none; background:<?= ($filterTab==='ready') ? 'var(--primary)' : '#fff' ?>; color:<?= ($filterTab==='ready') ? '#fff' : 'var(--text-secondary)' ?>;">
                Ready to Check-in (<?= (int)$metrics['pending_checkin'] ?>)
            </a>
            <a href="checkin.php?tab=waiting&search=<?= urlencode($searchQuery) ?>" 
               style="padding:7px 14px; font-size:12px; font-weight:700; text-decoration:none; background:<?= ($filterTab==='waiting') ? 'var(--primary)' : '#fff' ?>; color:<?= ($filterTab==='waiting') ? '#fff' : 'var(--text-secondary)' ?>;">
                Waiting (<?= (int)$metrics['waiting_count'] ?>)
            </a>
            <a href="checkin.php?tab=progress&search=<?= urlencode($searchQuery) ?>" 
               style="padding:7px 14px; font-size:12px; font-weight:700; text-decoration:none; background:<?= ($filterTab==='progress') ? 'var(--primary)' : '#fff' ?>; color:<?= ($filterTab==='progress') ? '#fff' : 'var(--text-secondary)' ?>;">
                In Consultation (<?= (int)$metrics['progress_count'] ?>)
            </a>
            <a href="checkin.php?tab=done&search=<?= urlencode($searchQuery) ?>" 
               style="padding:7px 14px; font-size:12px; font-weight:700; text-decoration:none; background:<?= ($filterTab==='done') ? 'var(--primary)' : '#fff' ?>; color:<?= ($filterTab==='done') ? '#fff' : 'var(--text-secondary)' ?>;">
                Completed (<?= (int)$metrics['completed_count'] ?>)
            </a>
        </div>

        <!-- Quick Patient Search -->
        <form method="GET" action="checkin.php" style="display:flex; align-items:center; gap:8px; margin:0;">
            <input type="hidden" name="tab" value="<?= htmlspecialchars($filterTab) ?>">
            <div style="position:relative; width:260px;">
                <input type="text" name="search" class="form-control" placeholder="Search patient name or code..." value="<?= htmlspecialchars($searchQuery) ?>" style="font-size:13px; padding:7px 10px 7px 32px;">
                <span class="material-symbols-outlined" style="position:absolute; left:8px; top:50%; transform:translateY(-50%); font-size:18px; color:var(--text-muted);">search</span>
            </div>
            <button type="submit" class="btn btn-secondary btn-sm" style="height:42px; padding:0 14px; display:inline-flex; align-items:center; justify-content:center;">Search</button>
            <?php if (!empty($searchQuery)): ?>
                <a href="checkin.php?tab=<?= $filterTab ?>" class="btn btn-secondary btn-sm" style="height:42px; padding:0 12px; display:inline-flex; align-items:center; justify-content:center;" title="Clear Search">
                    <span class="material-symbols-outlined" style="font-size:16px;">close</span>
                </a>
            <?php endif; ?>
        </form>
    </div>
</div>

<!-- Today's Appointments Table -->
<div class="card">
    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px;">
        <h2 style="font-size:16px; font-weight:700; color:var(--text-primary);">
            Today's Scheduled Appointments (<?= count($todayAppointments) ?>)
        </h2>
        <span style="font-size:12px; color:var(--text-secondary);">
            Real-time Reception Desk Workflow
        </span>
    </div>

    <?php if (empty($todayAppointments)): ?>
        <div style="text-align:center; padding:50px 20px; color:var(--text-secondary);">
            <span class="material-symbols-outlined" style="font-size:48px; color:var(--border);">how_to_reg</span>
            <p style="margin-top:10px; font-size:15px; font-weight:600;">No appointments found for the selected view.</p>
            <p style="font-size:13px; color:var(--text-muted); margin-top:4px;">Have a walk-in patient at the desk?</p>
            <button type="button" class="btn btn-primary btn-sm" onclick="openWalkinModal()" style="margin-top:12px;">
                Check-in Walk-in Patient
            </button>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Time</th>
                        <th>Appointment Code</th>
                        <th>Patient Details</th>
                        <th>Assigned Doctor</th>
                        <th>Service / Procedure</th>
                        <th>Status / Wait Time</th>
                        <th style="text-align:right;">Check-in Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($todayAppointments as $apt): 
                        $badgeClass = 'badge-confirmed';
                        if ($apt['status'] === 'Checked-in') $badgeClass = 'badge-checked-in';
                        elseif ($apt['status'] === 'In Progress') $badgeClass = 'badge-in-progress';
                        elseif ($apt['status'] === 'Pending') $badgeClass = 'badge-pending';
                        elseif ($apt['status'] === 'Completed') $badgeClass = 'badge-completed';
                        elseif ($apt['status'] === 'Cancelled') $badgeClass = 'badge-cancelled';
                        elseif ($apt['status'] === 'No-Show') $badgeClass = 'badge-no-show';

                        // Calculate wait duration if checked in
                        $waitMinutes = 0;
                        if (!empty($apt['check_in_time']) && in_array($apt['status'], ['Checked-in', 'In Progress'])) {
                            $checkInTs = strtotime($apt['check_in_time']);
                            $waitMinutes = max(0, round((time() - $checkInTs) / 60));
                        }
                    ?>
                        <tr style="<?= ($apt['status'] === 'Checked-in') ? 'background:#faf5ff;' : '' ?>">
                            <td>
                                <div style="font-weight:700; color:var(--text-primary); font-size:13px;">
                                    <?= date('h:i A', strtotime($apt['start_time'])) ?>
                                </div>
                                <span style="font-size:11px; color:var(--text-secondary);">
                                    to <?= date('h:i A', strtotime($apt['end_time'])) ?>
                                </span>
                            </td>

                            <td>
                                <span style="font-family:monospace; font-weight:800; color:var(--primary); font-size:13px;">
                                    <?= htmlspecialchars($apt['appointment_code']) ?>
                                </span>
                            </td>

                            <td>
                                <div style="font-weight:700; color:var(--text-primary);">
                                    <a href="../patients/profile.php?id=<?= $apt['patient_id'] ?>" style="color:var(--text-primary); text-decoration:none;">
                                        <?= htmlspecialchars($apt['first_name'] . ' ' . $apt['last_name']) ?>
                                    </a>
                                </div>
                                <div style="font-size:11px; color:var(--text-secondary);">
                                    <?= htmlspecialchars($apt['patient_code']) ?> • <?= htmlspecialchars($apt['contact_number']) ?>
                                </div>
                                <?php if (!empty($apt['allergies'])): ?>
                                    <span style="font-size:10px; font-weight:700; background:#fef2f2; color:#991b1b; padding:1px 5px; border-radius:4px; display:inline-block; margin-top:2px;">
                                        Alert: <?= htmlspecialchars(substr($apt['allergies'], 0, 24)) ?>
                                    </span>
                                <?php endif; ?>
                            </td>

                            <td>
                                <div style="font-weight:600; color:var(--text-primary);">
                                    <?= htmlspecialchars($apt['dentist_name']) ?>
                                </div>
                            </td>

                            <td>
                                <span class="badge" style="background:#f1f5f9; color:var(--text-primary); font-weight:600;">
                                    <?= htmlspecialchars($apt['service_type']) ?>
                                </span>
                            </td>

                            <td>
                                <div>
                                    <span class="badge <?= $badgeClass ?>">
                                        <?= htmlspecialchars($apt['status']) ?>
                                    </span>
                                </div>

                                <?php if (!empty($apt['billing_status'])): ?>
                                    <div style="margin-top:4px;">
                                        <span class="badge badge-<?= strtolower(str_replace(' ', '-', $apt['billing_status'])) ?>" style="font-size:10px;" title="Bill: <?= htmlspecialchars($apt['bill_number']) ?>">
                                            Bill: <?= htmlspecialchars($apt['billing_status']) ?>
                                        </span>
                                    </div>
                                <?php endif; ?>

                                <?php if ($apt['status'] === 'Checked-in'): ?>
                                    <div style="margin-top:4px;">
                                        <span class="wait-timer-pill <?= ($waitMinutes > 30) ? 'long' : (($waitMinutes > 15) ? 'moderate' : 'normal') ?>">
                                            <span class="material-symbols-outlined" style="font-size:13px;">timer</span>
                                            Waiting <?= $waitMinutes ?>m
                                        </span>
                                    </div>
                                    <div style="font-size:10px; color:var(--text-secondary); margin-top:2px;">
                                        Arrived at <?= date('h:i A', strtotime($apt['check_in_time'])) ?>
                                    </div>
                                <?php elseif ($apt['status'] === 'In Progress'): ?>
                                    <div style="font-size:11px; color:#ea580c; font-weight:700; margin-top:4px; display:flex; align-items:center; gap:4px;">
                                        <span class="material-symbols-outlined" style="font-size:14px;">clinical_notes</span>
                                        With Doctor
                                    </div>
                                <?php endif; ?>
                            </td>

                            <td style="text-align:right;">
                                <div style="display:inline-flex; align-items:center; gap:6px;">
                                    <!-- 1. CHECK-IN BUTTON (For Confirmed or Pending) -->
                                    <?php if (in_array($apt['status'], ['Confirmed', 'Pending'])): ?>
                                        <form method="POST" action="checkin.php" style="display:inline; margin:0;">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="checkin_patient">
                                            <input type="hidden" name="appointment_id" value="<?= $apt['id'] ?>">
                                            <button type="submit" class="btn btn-primary btn-sm" style="font-size:11px; padding:5px 10px; display:inline-flex; align-items:center; gap:4px;">
                                                <span class="material-symbols-outlined" style="font-size:15px;">check_circle</span>
                                                Check In
                                            </button>
                                        </form>

                                        <!-- Mark No-Show button -->
                                        <form method="POST" action="checkin.php" style="display:inline; margin:0;" onsubmit="return confirm('Mark this appointment as No-Show?');">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="mark_noshow">
                                            <input type="hidden" name="appointment_id" value="<?= $apt['id'] ?>">
                                            <button type="submit" class="btn btn-secondary btn-sm" style="font-size:11px; padding:5px 8px; color:var(--text-secondary);" title="Mark No-Show">
                                                No-Show
                                            </button>
                                        </form>

                                    <!-- 2. IN PROGRESS / CALL-IN BUTTON (For Checked-in) -->
                                    <?php elseif ($apt['status'] === 'Checked-in'): ?>
                                        <form method="POST" action="checkin.php" style="display:inline; margin:0;">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="start_consultation">
                                            <input type="hidden" name="appointment_id" value="<?= $apt['id'] ?>">
                                            <button type="submit" class="btn btn-secondary btn-sm" style="font-size:11px; padding:5px 10px; color:#ea580c; border-color:#fed7aa; display:inline-flex; align-items:center; gap:4px;">
                                                <span class="material-symbols-outlined" style="font-size:15px;">meeting_room</span>
                                                Call In
                                            </button>
                                        </form>

                                        <!-- Direct Complete / Checkout button -->
                                        <form method="POST" action="checkin.php" style="display:inline; margin:0;" onsubmit="return confirm('Complete this patient visit?');">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="complete_consultation">
                                            <input type="hidden" name="appointment_id" value="<?= $apt['id'] ?>">
                                            <button type="submit" class="btn btn-secondary btn-sm" style="font-size:11px; padding:5px 8px; color:#059669; border-color:#86efac;" title="Fast Complete">
                                                Done
                                            </button>
                                        </form>

                                    <!-- 3. COMPLETE BUTTON (For In Progress) -->
                                    <?php elseif ($apt['status'] === 'In Progress'): ?>
                                        <form method="POST" action="checkin.php" style="display:inline; margin:0;">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="complete_consultation">
                                            <input type="hidden" name="appointment_id" value="<?= $apt['id'] ?>">
                                            <button type="submit" class="btn btn-secondary btn-sm" style="font-size:11px; padding:5px 10px; color:#059669; border-color:#86efac; display:inline-flex; align-items:center; gap:4px;">
                                                <span class="material-symbols-outlined" style="font-size:15px;">task_alt</span>
                                                Finish Visit
                                            </button>
                                        </form>

                                    <!-- 4. COMPLETED OR CANCELLED STATE -->
                                    <?php else: ?>
                                        <span style="font-size:11px; color:var(--text-muted);">
                                            <?= htmlspecialchars($apt['status']) ?>
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<!-- ==========================================
     MODAL: QUICK WALK-IN REGISTRATION & CHECK-IN
     ========================================== -->
<div id="walkinModal" class="modal-backdrop" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(30, 27, 75, 0.45); backdrop-filter:blur(4px); -webkit-backdrop-filter:blur(4px); z-index:1000; align-items:center; justify-content:center;">
    <div class="card" style="width: 520px; max-width: 95%; box-shadow:var(--shadow-xl);">
        <div style="display:flex; justify-content:space-between; align-items:center; padding-bottom:12px; border-bottom:1px solid var(--border); margin-bottom:16px;">
            <h3 style="font-size:17px; font-weight:800; color:var(--text-primary); display:flex; align-items:center; gap:8px;">
                <span class="material-symbols-outlined" style="color:var(--primary);">person_add</span>
                Walk-In Patient Arrival
            </h3>
            <button type="button" onclick="closeWalkinModal()" style="background:none; border:none; cursor:pointer; color:var(--text-secondary);">
                <span class="material-symbols-outlined">close</span>
            </button>
        </div>

        <form method="POST" action="checkin.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="quick_walkin">

            <div class="form-group" style="margin-bottom:14px;">
                <label class="form-label" style="font-weight:700;">Select Patient <span style="color:#ef4444;">*</span></label>
                <select name="patient_id" class="form-control" required style="font-size:13px;">
                    <option value="">-- Choose Existing Patient --</option>
                    <?php foreach ($registeredPatients as $p): ?>
                        <option value="<?= $p['id'] ?>">
                            <?= htmlspecialchars($p['last_name'] . ', ' . $p['first_name']) ?> (<?= htmlspecialchars($p['patient_code']) ?>) - <?= htmlspecialchars($p['contact_number']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <div style="font-size:11px; color:var(--text-secondary); margin-top:4px;">
                    Patient not in system? <a href="../patients/register.php" style="color:var(--primary); font-weight:700;">Register new patient first</a>
                </div>
            </div>

            <div class="form-group" style="margin-bottom:14px;">
                <label class="form-label" style="font-weight:700;">Assign Available Doctor <span style="color:#ef4444;">*</span></label>
                <select name="dentist_id" class="form-control" required style="font-size:13px;">
                    <option value="">-- Choose Doctor on Duty --</option>
                    <?php foreach ($activeDentists as $d): ?>
                        <option value="<?= $d['id'] ?>"><?= htmlspecialchars($d['full_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group" style="margin-bottom:14px;">
                <label class="form-label" style="font-weight:700;">Dental Service / Chief Complaint <span style="color:#ef4444;">*</span></label>
                <select name="service_type" class="form-control" required style="font-size:13px;">
                    <option value="">-- Choose Dental Service --</option>
                    <?php foreach ($activeServices as $s): ?>
                        <option value="<?= htmlspecialchars($s['service_name']) ?>">
                            <?= htmlspecialchars($s['service_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group" style="margin-bottom:16px;">
                <label class="form-label" style="font-weight:700;">Walk-in Desk Notes</label>
                <input type="text" name="notes" class="form-control" value="Walk-in patient without prior reservation" style="font-size:13px;">
            </div>

            <div style="display:flex; justify-content:flex-end; gap:8px; border-top:1px solid var(--border); padding-top:14px;">
                <button type="button" class="btn btn-secondary btn-sm" onclick="closeWalkinModal()">Cancel</button>
                <button type="submit" class="btn btn-primary btn-sm" style="display:inline-flex; align-items:center; gap:6px;">
                    <span class="material-symbols-outlined" style="font-size:16px;">how_to_reg</span>
                    Immediate Check-In
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function openWalkinModal() {
    document.getElementById('walkinModal').style.display = 'flex';
}
function closeWalkinModal() {
    document.getElementById('walkinModal').style.display = 'none';
}
</script>

<?php require_once __DIR__ . '/../shared/footer.php'; ?>
