<?php
/**
 * Receptionist Front Desk Dashboard Module
 * Location: dental_clinic/frontend/receptionist/dashboard/dashboard.php
 */
require_once __DIR__ . '/../../../backend/config/session.php';
require_once __DIR__ . '/../../../backend/config/database.php';
requireReceptionistAuth();

$db = getDB();
$receptionistId = get_auth_user_id();
$today = date('Y-m-d');

// Handle Fast Check-in from Dashboard
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'fast_checkin') {
        $apptId = (int)($_POST['appointment_id'] ?? 0);
        $checkStmt = $db->prepare("
            SELECT a.id, a.appointment_code, a.status, a.patient_id, a.dentist_id, a.service_type,
                   p.first_name, p.last_name
            FROM appointments a
            JOIN patients p ON a.patient_id = p.id
            WHERE a.id = ?
        ");
        $checkStmt->execute([$apptId]);
        $appt = $checkStmt->fetch();

        if ($appt && in_array($appt['status'], ['Confirmed', 'Pending'])) {
            $upd = $db->prepare("
                UPDATE appointments 
                SET status = 'Checked-in', check_in_time = NOW(), checked_in_by = ? 
                WHERE id = ?
            ");
            $upd->execute([$receptionistId, $apptId]);

            // Auto-assign patient to Dentist so Dentist sees them in My Patients
            if (!empty($appt['dentist_id'])) {
                $db->prepare("INSERT IGNORE INTO patient_assignments (patient_id, dentist_id, assigned_by, assignment_date, notes, status) VALUES (?, ?, ?, CURDATE(), 'Assigned upon Front Desk check-in', 'Active')")
                   ->execute([(int)$appt['patient_id'], (int)$appt['dentist_id'], $receptionistId]);

                // Notify Dentist of arrived patient
                $patFullName = trim($appt['first_name'] . ' ' . $appt['last_name']);
                $db->prepare("INSERT INTO notifications (user_id, patient_id, appointment_id, notification_type, title, message) VALUES (?, ?, ?, 'System', ?, ?)")
                   ->execute([
                       (int)$appt['dentist_id'],
                       (int)$appt['patient_id'],
                       $apptId,
                       "Patient Checked In: {$patFullName}",
                       "{$patFullName} has arrived at the Front Desk for {$appt['service_type']} ({$appt['appointment_code']})."
                   ]);
            }

            // Record history
            $hist = $db->prepare("
                INSERT INTO appointment_history (appointment_id, previous_status, new_status, changed_by, change_reason)
                VALUES (?, ?, 'Checked-in', ?, 'Patient checked in at front desk')
            ");
            $hist->execute([$apptId, $appt['status'], $receptionistId]);

            log_activity('PATIENT_CHECKIN', 'appointments', $apptId, "Patient checked in for appointment {$appt['appointment_code']}");
            set_flash('success', "Patient checked in and Dentist notified for appointment {$appt['appointment_code']}.");
        } else {
            set_flash('error', 'Appointment not eligible for check-in or already processed.');
        }

        header("Location: dashboard.php");
        exit;
    }
}

// 1. Total Registered Active Patients
$totalPatients = (int)$db->query("SELECT COUNT(*) FROM patients WHERE is_archived = 0")->fetchColumn();

// 2. Today's Appointments Count
$stmtToday = $db->prepare("SELECT COUNT(*) FROM appointments WHERE appointment_date = ? AND status NOT IN ('Cancelled')");
$stmtToday->execute([$today]);
$todayApptCount = (int)$stmtToday->fetchColumn();

// 3. Pending Appointments
$pendingApptCount = (int)$db->query("SELECT COUNT(*) FROM appointments WHERE appointment_date >= CURRENT_DATE AND status = 'Pending'")->fetchColumn();

// 4. Confirmed Visits Today
$stmtConf = $db->prepare("SELECT COUNT(*) FROM appointments WHERE appointment_date = ? AND status = 'Confirmed'");
$stmtConf->execute([$today]);
$confirmedTodayCount = (int)$stmtConf->fetchColumn();

// 5. Patients Checked-in Today (Any who checked in)
$stmtCheckedIn = $db->prepare("SELECT COUNT(*) FROM appointments WHERE appointment_date = ? AND check_in_time IS NOT NULL");
$stmtCheckedIn->execute([$today]);
$checkedInTodayCount = (int)$stmtCheckedIn->fetchColumn();

// 6. Currently Waiting Patients (Checked-in and waiting for doctor)
$stmtWaiting = $db->prepare("SELECT COUNT(*) FROM appointments WHERE appointment_date = ? AND status = 'Checked-in'");
$stmtWaiting->execute([$today]);
$waitingCount = (int)$stmtWaiting->fetchColumn();

// 7. Today's Appointment Schedule List
$stmtTodaySchedule = $db->prepare("
    SELECT a.*, p.patient_code, p.first_name, p.last_name, p.contact_number,
           u.full_name AS dentist_name
    FROM appointments a
    JOIN patients p ON a.patient_id = p.id
    LEFT JOIN users u ON a.dentist_id = u.id
    WHERE a.appointment_date = ?
    ORDER BY a.start_time ASC
");
$stmtTodaySchedule->execute([$today]);
$todayAppointments = $stmtTodaySchedule->fetchAll();

// 8. Upcoming Appointments (Next 5 Days)
$stmtUpcoming = $db->prepare("
    SELECT a.*, p.first_name, p.last_name, p.patient_code, u.full_name AS dentist_name
    FROM appointments a
    JOIN patients p ON a.patient_id = p.id
    LEFT JOIN users u ON a.dentist_id = u.id
    WHERE a.appointment_date > ? 
      AND a.appointment_date <= DATE_ADD(?, INTERVAL 5 DAY)
      AND a.status NOT IN ('Cancelled', 'Completed')
    ORDER BY a.appointment_date ASC, a.start_time ASC
    LIMIT 5
");
$stmtUpcoming->execute([$today, $today]);
$upcomingAppointments = $stmtUpcoming->fetchAll();

// 9. Recently Registered Patients
$stmtRecentPatients = $db->query("
    SELECT id, patient_code, first_name, last_name, contact_number, created_at
    FROM patients
    WHERE is_archived = 0
    ORDER BY id DESC
    LIMIT 5
");
$recentPatients = $stmtRecentPatients->fetchAll();

$pageTitle = 'Front Desk Reception Dashboard';
$activeNav = 'dashboard';
require_once __DIR__ . '/../shared/header.php';
?>

<!-- Reception Desk Hero Banner -->
<div class="patient-profile-hero" style="background: linear-gradient(135deg, #6d28d9 0%, #8b5cf6 100%); margin-bottom: 24px;">
    <div class="patient-profile-hero-left">
        <div class="patient-profile-avatar" style="background: rgba(255,255,255,0.25);">
            <span class="material-symbols-outlined" style="font-size:32px;">desk</span>
        </div>
        <div>
            <div class="patient-profile-name">Front Desk: <?= htmlspecialchars($receptionistName) ?></div>
            <div class="patient-profile-meta">
                <span><strong>Reception &amp; Patient Coordination Desk</strong></span>
                <span>•</span>
                <span><?= date('l, F j, Y') ?></span>
                <span>•</span>
                <span id="liveDeskClock">Current Time: <?= date('h:i:s A') ?></span>
            </div>
        </div>
    </div>
    <div class="patient-profile-actions">
        <a href="<?= $baseUrl ?>receptionist/patients/register.php" class="btn btn-secondary" style="background:#ffffff; color:#6d28d9; font-weight:700;">
            <span class="material-symbols-outlined">person_add</span>
            <span>Register Patient</span>
        </a>
        <a href="<?= $baseUrl ?>receptionist/appointments/appointments.php" class="btn btn-secondary" style="background:rgba(255,255,255,0.2); color:#ffffff; border-color:rgba(255,255,255,0.4);">
            <span class="material-symbols-outlined">calendar_add_on</span>
            <span>Book Appointment</span>
        </a>
        <a href="<?= $baseUrl ?>receptionist/checkin/checkin.php" class="btn btn-secondary" style="background:rgba(255,255,255,0.2); color:#ffffff; border-color:rgba(255,255,255,0.4);">
            <span class="material-symbols-outlined">how_to_reg</span>
            <span>Patient Check-in</span>
        </a>
    </div>
</div>

<!-- 6 KPI Summary Cards -->
<div class="stats-grid" style="display: grid; grid-template-columns: repeat(6, minmax(0, 1fr)); gap: 16px; margin-bottom: 24px;">
    <div class="stat-card" style="background:#ffffff; border:1px solid #ede9fe; border-radius:12px; padding:18px 20px; display:block;">
        <div class="stat-details" style="display:flex; flex-direction:column; gap:4px;">
            <span class="stat-label" style="font-size:11px; font-weight:700; color:#64748b; text-transform:uppercase;">Total Patients</span>
            <span class="stat-value" style="font-size:26px; font-weight:800; color:#1e1b4b; line-height:1.15;"><?= number_format($totalPatients) ?></span>
        </div>
    </div>

    <div class="stat-card" style="background:#ffffff; border:1px solid #ede9fe; border-radius:12px; padding:18px 20px; display:block;">
        <div class="stat-details" style="display:flex; flex-direction:column; gap:4px;">
            <span class="stat-label" style="font-size:11px; font-weight:700; color:#64748b; text-transform:uppercase;">Today's Visits</span>
            <span class="stat-value" style="font-size:26px; font-weight:800; color:#1e1b4b; line-height:1.15;"><?= number_format($todayApptCount) ?></span>
        </div>
    </div>

    <div class="stat-card" style="background:#ffffff; border:1px solid #ede9fe; border-radius:12px; padding:18px 20px; display:block;">
        <div class="stat-details" style="display:flex; flex-direction:column; gap:4px;">
            <span class="stat-label" style="font-size:11px; font-weight:700; color:#64748b; text-transform:uppercase;">Pending Requests</span>
            <span class="stat-value" style="font-size:26px; font-weight:800; color:#1e1b4b; line-height:1.15;"><?= number_format($pendingApptCount) ?></span>
        </div>
    </div>

    <div class="stat-card" style="background:#ffffff; border:1px solid #ede9fe; border-radius:12px; padding:18px 20px; display:block;">
        <div class="stat-details" style="display:flex; flex-direction:column; gap:4px;">
            <span class="stat-label" style="font-size:11px; font-weight:700; color:#64748b; text-transform:uppercase;">Confirmed Today</span>
            <span class="stat-value" style="font-size:26px; font-weight:800; color:#1e1b4b; line-height:1.15;"><?= number_format($confirmedTodayCount) ?></span>
        </div>
    </div>

    <div class="stat-card" style="background:#ffffff; border:1px solid #ede9fe; border-radius:12px; padding:18px 20px; display:block;">
        <div class="stat-details" style="display:flex; flex-direction:column; gap:4px;">
            <span class="stat-label" style="font-size:11px; font-weight:700; color:#64748b; text-transform:uppercase;">Checked-in Today</span>
            <span class="stat-value" style="font-size:26px; font-weight:800; color:#1e1b4b; line-height:1.15;"><?= number_format($checkedInTodayCount) ?></span>
        </div>
    </div>

    <div class="stat-card" style="background:#ffffff; border:1px solid #ede9fe; border-radius:12px; padding:18px 20px; display:block;">
        <div class="stat-details" style="display:flex; flex-direction:column; gap:4px;">
            <span class="stat-label" style="font-size:11px; font-weight:700; color:#64748b; text-transform:uppercase;">Currently Waiting</span>
            <span class="stat-value" style="font-size:26px; font-weight:800; color:#1e1b4b; line-height:1.15;"><?= number_format($waitingCount) ?></span>
        </div>
    </div>
</div>

<!-- Main Dashboard Layout Grid -->
<div style="display: grid; grid-template-columns: 2fr 1fr; gap: 24px;">

    <!-- Left Column: Today's Schedule with Fast Check-in -->
    <div class="card">
        <div class="card-header" style="display: flex; justify-content: space-between; align-items: center;">
            <div style="display: flex; align-items: center; gap: 8px;">
                <span class="material-symbols-outlined" style="color: var(--primary);">calendar_month</span>
                <h3 style="font-size: 16px; font-weight: 700;">Today's Patient Schedule</h3>
            </div>
            <a href="<?= $baseUrl ?>receptionist/checkin/checkin.php" class="btn btn-teal btn-sm">
                <span class="material-symbols-outlined" style="font-size:16px;">how_to_reg</span>
                <span>Open Check-in Desk</span>
            </a>
        </div>
        <div class="card-body" style="padding: 0;">
            <?php if (empty($todayAppointments)): ?>
                <div style="padding: 40px; text-align: center; color: var(--text-muted);">
                    <span class="material-symbols-outlined" style="font-size: 48px; opacity: 0.5;">event_busy</span>
                    <p style="margin-top: 10px; font-size: 14px;">No appointments scheduled for today.</p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Time</th>
                                <th>Patient</th>
                                <th>Dentist</th>
                                <th>Service</th>
                                <th>Status</th>
                                <th style="text-align: right;">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($todayAppointments as $apt): 
                                $timeStr = date('g:i A', strtotime($apt['start_time'])) . ' - ' . date('g:i A', strtotime($apt['end_time']));
                                $statusBadge = [
                                    'Confirmed'   => 'badge-success',
                                    'Checked-in'  => 'badge-checked-in',
                                    'In Progress' => 'badge-in-progress',
                                    'Pending'     => 'badge-warning',
                                    'Completed'   => 'badge-info',
                                    'Cancelled'   => 'badge-danger',
                                    'No-Show'     => 'badge-no-show'
                                ][$apt['status']] ?? 'badge-draft';
                            ?>
                            <tr>
                                <td style="font-weight: 700; white-space: nowrap; font-size: 12px; color: var(--text-primary);">
                                    <?= htmlspecialchars($timeStr) ?>
                                </td>
                                <td style="min-width: 150px; white-space: nowrap;">
                                    <div style="font-weight: 700; color: var(--text-primary); font-size: 13px; white-space: nowrap;">
                                        <?= htmlspecialchars($apt['first_name'] . ' ' . $apt['last_name']) ?>
                                    </div>
                                    <span style="font-size: 11px; font-family: monospace; color: var(--text-muted); white-space: nowrap;">
                                        <?= htmlspecialchars($apt['patient_code']) ?>
                                    </span>
                                </td>
                                <td style="font-size: 12px; color: var(--teal); font-weight: 600;">
                                    <?= htmlspecialchars($apt['dentist_name'] ?? 'Unassigned') ?>
                                </td>
                                <td style="font-size: 12px; max-width: 160px;">
                                    <?= htmlspecialchars($apt['service_type']) ?>
                                </td>
                                <td>
                                    <span class="badge <?= $statusBadge ?>">
                                        <?= htmlspecialchars($apt['status']) ?>
                                    </span>
                                </td>
                                <td style="text-align: right; white-space: nowrap;">
                                    <div style="display: inline-flex; gap: 6px;">
                                        <?php if (in_array($apt['status'], ['Confirmed', 'Pending'])): ?>
                                            <form method="POST" action="dashboard.php" style="margin: 0;">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="fast_checkin">
                                                <input type="hidden" name="appointment_id" value="<?= $apt['id'] ?>">
                                                <button type="submit" class="btn btn-teal btn-sm" title="Check-in Patient">
                                                    <span class="material-symbols-outlined" style="font-size:15px;">how_to_reg</span>
                                                    <span>Check-in</span>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                        <a href="<?= $baseUrl ?>receptionist/patients/profile.php?id=<?= $apt['patient_id'] ?>" 
                                           class="btn btn-secondary btn-sm" title="View Patient Details">
                                            <span class="material-symbols-outlined" style="font-size:15px;">person</span>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Right Column: Waiting Queue & Recently Registered -->
    <div style="display: flex; flex-direction: column; gap: 24px;">

        <!-- Patients Currently Waiting Card -->
        <div class="card">
            <div class="card-header" style="display: flex; justify-content: space-between; align-items: center;">
                <div style="display: flex; align-items: center; gap: 8px;">
                    <span class="material-symbols-outlined" style="color: #7c3aed;">hourglass_top</span>
                    <h3 style="font-size: 15px; font-weight: 700;">Waiting Queue</h3>
                </div>
                <a href="<?= $baseUrl ?>receptionist/checkin/waiting_list.php" style="font-size: 12px; color: var(--primary); font-weight: 700;">Full Queue</a>
            </div>
            <div class="card-body" style="padding: 14px 16px;">
                <?php 
                $waitingItems = array_filter($todayAppointments, function($a) {
                    return $a['status'] === 'Checked-in';
                });
                ?>
                <?php if (empty($waitingItems)): ?>
                    <p style="font-size: 13px; color: var(--text-muted); text-align: center; padding: 16px 0;">
                        No patients currently waiting in reception.
                    </p>
                <?php else: ?>
                    <div style="display: flex; flex-direction: column; gap: 10px;">
                        <?php foreach ($waitingItems as $w): 
                            $waitMin = 0;
                            if (!empty($w['check_in_time'])) {
                                $cTime = new DateTime($w['check_in_time']);
                                $now = new DateTime();
                                $waitMin = max(0, $now->diff($cTime)->i + ($now->diff($cTime)->h * 60));
                            }
                            $timerClass = $waitMin > 30 ? 'long' : ($waitMin > 15 ? 'moderate' : 'normal');
                        ?>
                        <div style="display: flex; align-items: center; justify-content: space-between; padding: 10px 12px; background: var(--bg-subtle); border-radius: var(--radius-md); border-left: 3px solid #7c3aed;">
                            <div>
                                <div style="font-size: 13px; font-weight: 700; color: var(--text-primary);">
                                    <?= htmlspecialchars($w['first_name'] . ' ' . $w['last_name']) ?>
                                </div>
                                <div style="font-size: 11px; color: var(--text-secondary);">
                                    Dentist: <?= htmlspecialchars($w['dentist_name']) ?>
                                </div>
                            </div>
                            <span class="wait-timer-pill <?= $timerClass ?>" title="Checked in <?= htmlspecialchars($w['check_in_time']) ?>">
                                <span class="material-symbols-outlined" style="font-size: 13px;">timer</span>
                                <?= $waitMin ?>m
                            </span>
                        </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Recently Registered Patients Card -->
        <div class="card">
            <div class="card-header" style="display: flex; justify-content: space-between; align-items: center;">
                <div style="display: flex; align-items: center; gap: 8px;">
                    <span class="material-symbols-outlined" style="color: var(--teal);">person_add</span>
                    <h3 style="font-size: 15px; font-weight: 700;">Recently Registered</h3>
                </div>
                <a href="<?= $baseUrl ?>receptionist/patients/patients.php" style="font-size: 12px; color: var(--teal); font-weight: 700;">View All</a>
            </div>
            <div class="card-body" style="padding: 12px 16px;">
                <?php if (empty($recentPatients)): ?>
                    <p style="font-size: 13px; color: var(--text-muted); text-align: center; padding: 16px 0;">No patients registered yet.</p>
                <?php else: ?>
                    <div style="display: flex; flex-direction: column; gap: 8px;">
                        <?php foreach ($recentPatients as $rp): ?>
                        <div style="display: flex; align-items: center; justify-content: space-between; padding: 8px 10px; border-bottom: 1px solid var(--border);">
                            <div>
                                <div style="font-size: 13px; font-weight: 700; color: var(--text-primary);">
                                    <?= htmlspecialchars($rp['first_name'] . ' ' . $rp['last_name']) ?>
                                </div>
                                <div style="font-size: 11px; color: var(--text-muted); font-family: monospace;">
                                    <?= htmlspecialchars($rp['patient_code']) ?> • <?= htmlspecialchars($rp['contact_number']) ?>
                                </div>
                            </div>
                            <a href="<?= $baseUrl ?>receptionist/patients/profile.php?id=<?= $rp['id'] ?>" class="btn btn-secondary btn-sm" title="View Profile">
                                <span class="material-symbols-outlined" style="font-size:16px;">arrow_forward</span>
                            </a>
                        </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

    </div>
</div>

<script>
// Live clinic desk clock updater
setInterval(function() {
    var now = new Date();
    var clockElem = document.getElementById('liveDeskClock');
    if (clockElem) {
        clockElem.textContent = 'Current Time: ' + now.toLocaleTimeString([], {hour: '2-digit', minute:'2-digit', second:'2-digit'});
    }
}, 1000);
</script>

<?php require_once __DIR__ . '/../shared/footer.php'; ?>
