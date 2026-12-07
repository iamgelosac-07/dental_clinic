<?php
/**
 * Admin Dashboard Module - Minimalist & High-Reliability Edition
 * Location: dental_clinic/frontend/dashboard/dashboard.php
 */
$pageTitle = 'Dashboard';
$activeNav = 'dashboard';
$customCss = 'dashboard.css';
$customJs  = 'dashboard.js';

require_once __DIR__ . '/../shared/header.php';

$db = getDB();
$todayDate = date('Y-m-d');
$currency  = get_clinic_setting('currency_symbol', '₱');
if (trim($currency) === 'PHP') {
    $currency = '₱';
}

// Safe defaults if any query fails
$stats = [
    'total_patients'    => 0,
    'today_collections' => 0.0,
    'today_appts'       => 0,
    'pending_appts'     => 0,
    'confirmed_appts'   => 0,
    'completed_appts'   => 0,
    'cancelled_appts'   => 0,
];
$todayAppointments    = [];
$upcomingAppointments = [];
$recentPatients       = [];

try {
    // 1. Consolidated appointment counts in 1 query using bound local date
    $apptStatsStmt = $db->prepare("
        SELECT
            SUM(CASE WHEN appointment_date = :today THEN 1 ELSE 0 END) AS today_appts,
            SUM(CASE WHEN status = 'Pending' THEN 1 ELSE 0 END) AS pending_appts,
            SUM(CASE WHEN status IN ('Confirmed', 'Approved', 'Checked-in', 'In Progress', 'Rescheduled') THEN 1 ELSE 0 END) AS confirmed_appts,
            SUM(CASE WHEN status = 'Completed' THEN 1 ELSE 0 END) AS completed_appts,
            SUM(CASE WHEN status IN ('Cancelled', 'Rejected', 'No-Show') THEN 1 ELSE 0 END) AS cancelled_appts
        FROM appointments
    ");
    $apptStatsStmt->execute([':today' => $todayDate]);
    $apptCounts = $apptStatsStmt->fetch(PDO::FETCH_ASSOC);

    if ($apptCounts) {
        $stats['today_appts']     = (int)($apptCounts['today_appts'] ?? 0);
        $stats['pending_appts']   = (int)($apptCounts['pending_appts'] ?? 0);
        $stats['confirmed_appts'] = (int)($apptCounts['confirmed_appts'] ?? 0);
        $stats['completed_appts'] = (int)($apptCounts['completed_appts'] ?? 0);
        $stats['cancelled_appts'] = (int)($apptCounts['cancelled_appts'] ?? 0);
    }

    // 2. Consolidated patient count + today's collections
    $stats['total_patients'] = (int)$db->query("SELECT COUNT(*) FROM patients WHERE is_archived = 0")->fetchColumn();

    $payStmt = $db->prepare("SELECT COALESCE(SUM(amount), 0) FROM payments WHERE status = 'Valid' AND DATE(payment_date) = :today");
    $payStmt->execute([':today' => $todayDate]);
    $stats['today_collections'] = (float)$payStmt->fetchColumn();

    // 3. Today's Appointments
    $todayStmt = $db->prepare("
        SELECT a.id, a.appointment_code, a.start_time, a.end_time, a.service_type, a.status,
               p.first_name, p.last_name, p.patient_code,
               u.full_name AS dentist_name
        FROM appointments a
        JOIN patients p ON a.patient_id = p.id
        JOIN users u ON a.dentist_id = u.id
        WHERE a.appointment_date = :today
        ORDER BY a.start_time ASC
    ");
    $todayStmt->execute([':today' => $todayDate]);
    $todayAppointments = $todayStmt->fetchAll(PDO::FETCH_ASSOC);

    // 4. Upcoming Appointments
    $upcomingStmt = $db->prepare("
        SELECT a.id, a.appointment_code, a.appointment_date, a.start_time, a.service_type, a.status,
               p.first_name, p.last_name, p.patient_code,
               u.full_name AS dentist_name
        FROM appointments a
        JOIN patients p ON a.patient_id = p.id
        JOIN users u ON a.dentist_id = u.id
        WHERE a.appointment_date > :today
          AND a.status NOT IN ('Cancelled', 'Rejected')
        ORDER BY a.appointment_date ASC, a.start_time ASC
        LIMIT 6
    ");
    $upcomingStmt->execute([':today' => $todayDate]);
    $upcomingAppointments = $upcomingStmt->fetchAll(PDO::FETCH_ASSOC);

    // 5. Recent Patients
    $recentPatientsStmt = $db->query("
        SELECT id, patient_code, first_name, last_name, contact_number
        FROM patients
        WHERE is_archived = 0
        ORDER BY created_at DESC
        LIMIT 4
    ");
    $recentPatients = $recentPatientsStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log("Dashboard query error: " . $e->getMessage());
}

$totalStatusAppts = $stats['pending_appts'] + $stats['confirmed_appts'] + $stats['completed_appts'] + $stats['cancelled_appts'];
$pctConfirmed = $totalStatusAppts > 0 ? round(($stats['confirmed_appts'] / $totalStatusAppts) * 100) : 0;
$pctPending   = $totalStatusAppts > 0 ? round(($stats['pending_appts'] / $totalStatusAppts) * 100) : 0;
$pctCompleted = $totalStatusAppts > 0 ? round(($stats['completed_appts'] / $totalStatusAppts) * 100) : 0;
$pctCancelled = $totalStatusAppts > 0 ? round(($stats['cancelled_appts'] / $totalStatusAppts) * 100) : 0;
?>

<!-- Minimalist Top Bar: Greeting, Subtitle Date & Primary Actions -->
<div class="dash-top-bar">
    <div class="dash-greeting">
        <h1 class="dash-greeting-title">Welcome, <?= htmlspecialchars($_SESSION['full_name'] ?? 'Dra. Julie B. Surara') ?></h1>
        <p class="dash-greeting-subtitle">
            <span class="material-symbols-outlined">schedule</span>
            <span id="clinicLiveClock"><?= date('D, M j, Y • g:i A') ?></span>
        </p>
    </div>
</div>

<!-- 4 Core KPI Tiles -->
<div class="dashboard-metrics-grid">
    <div class="metric-card">
        <div class="metric-info">
            <span class="metric-label">Today's Visits</span>
            <div class="metric-value"><?= number_format($stats['today_appts']) ?></div>
        </div>
        <div class="metric-icon-box">
            <span class="material-symbols-outlined">today</span>
        </div>
    </div>

    <div class="metric-card">
        <div class="metric-info">
            <span class="metric-label">Pending Requests</span>
            <div class="metric-value"><?= number_format($stats['pending_appts']) ?></div>
        </div>
        <div class="metric-icon-box">
            <span class="material-symbols-outlined">pending_actions</span>
        </div>
    </div>

    <div class="metric-card">
        <div class="metric-info">
            <span class="metric-label">Total Patients</span>
            <div class="metric-value"><?= number_format($stats['total_patients']) ?></div>
        </div>
        <div class="metric-icon-box">
            <span class="material-symbols-outlined">group</span>
        </div>
    </div>

    <div class="metric-card">
        <div class="metric-info">
            <span class="metric-label">Today's Collections</span>
            <div class="metric-value"><?= htmlspecialchars($currency) . number_format($stats['today_collections'], 2) ?></div>
        </div>
        <div class="metric-icon-box">
            <span class="material-symbols-outlined">payments</span>
        </div>
    </div>
</div>

<!-- 2-Panel Focused Workspace -->
<div class="dashboard-split-grid">
    <!-- Left Panel: Tabbed Today & Upcoming Schedule -->
    <div class="card dash-main-card">
        <div class="card-header">
            <div class="dash-tabs" role="tablist">
                <button type="button" class="dash-tab-btn active" data-tab="tab-today">
                    Today <span class="dash-tab-count">(<?= count($todayAppointments) ?>)</span>
                </button>
                <button type="button" class="dash-tab-btn" data-tab="tab-upcoming">
                    Upcoming <span class="dash-tab-count">(<?= count($upcomingAppointments) ?>)</span>
                </button>
            </div>
            <a href="../appointments/appointments.php" class="btn btn-outline btn-sm">View All</a>
        </div>

        <!-- Tab 1: Today's Appointments -->
        <div class="dash-tab-panel active" id="tab-today">
            <?php if (empty($todayAppointments)): ?>
                <div class="dash-empty-state">
                    <span class="material-symbols-outlined">event_available</span>
                    <p>No appointments scheduled for today.</p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Time</th>
                                <th>Patient</th>
                                <th>Dentist</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($todayAppointments as $appt):
                                $statusSlug = strtolower(str_replace(' ', '-', trim($appt['status'])));
                            ?>
                                <tr>
                                    <td class="cell-time">
                                        <?= date('g:i A', strtotime($appt['start_time'])) ?>
                                    </td>
                                    <td>
                                        <a href="../appointments/appointments.php?search=<?= urlencode($appt['appointment_code']) ?>" class="cell-primary-link">
                                            <?= htmlspecialchars($appt['first_name'] . ' ' . $appt['last_name']) ?>
                                        </a>
                                        <div class="cell-subtitle">
                                            <?= htmlspecialchars($appt['service_type']) ?>
                                        </div>
                                    </td>
                                    <td class="cell-dentist"><?= htmlspecialchars($appt['dentist_name']) ?></td>
                                    <td>
                                        <span class="badge badge-<?= htmlspecialchars($statusSlug) ?>">
                                            <?= htmlspecialchars($appt['status']) ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

        <!-- Tab 2: Upcoming Appointments -->
        <div class="dash-tab-panel" id="tab-upcoming">
            <?php if (empty($upcomingAppointments)): ?>
                <div class="dash-empty-state">
                    <span class="material-symbols-outlined">upcoming</span>
                    <p>No upcoming appointments scheduled.</p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Patient</th>
                                <th>Dentist</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($upcomingAppointments as $appt):
                                $statusSlug = strtolower(str_replace(' ', '-', trim($appt['status'])));
                            ?>
                                <tr>
                                    <td class="cell-date">
                                        <?= date('M j, Y', strtotime($appt['appointment_date'])) ?>
                                        <span class="cell-subtime">
                                            <?= date('g:i A', strtotime($appt['start_time'])) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <a href="../appointments/appointments.php?search=<?= urlencode($appt['appointment_code']) ?>" class="cell-primary-link">
                                            <?= htmlspecialchars($appt['first_name'] . ' ' . $appt['last_name']) ?>
                                        </a>
                                        <div class="cell-subtitle">
                                            <?= htmlspecialchars($appt['service_type']) ?>
                                        </div>
                                    </td>
                                    <td class="cell-dentist"><?= htmlspecialchars($appt['dentist_name']) ?></td>
                                    <td>
                                        <span class="badge badge-<?= htmlspecialchars($statusSlug) ?>">
                                            <?= htmlspecialchars($appt['status']) ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Right Panel: Status Overview + Recent Patients -->
    <div class="dash-side-stack">
        <div class="card">
            <div class="card-header">
                <h3 class="card-title">Status Overview</h3>
                <span class="status-meta"><?= number_format($totalStatusAppts) ?> total</span>
            </div>

            <div class="status-chart-container">
                <div class="status-chart-item">
                    <div class="status-chart-header">
                        <span class="status-label">Confirmed</span>
                        <span class="status-meta"><?= $stats['confirmed_appts'] ?> (<?= $pctConfirmed ?>%)</span>
                    </div>
                    <div class="status-chart-track">
                        <div class="status-chart-fill" data-width="<?= $pctConfirmed ?>%"></div>
                    </div>
                </div>

                <div class="status-chart-item">
                    <div class="status-chart-header">
                        <span class="status-label">Pending</span>
                        <span class="status-meta"><?= $stats['pending_appts'] ?> (<?= $pctPending ?>%)</span>
                    </div>
                    <div class="status-chart-track">
                        <div class="status-chart-fill" data-width="<?= $pctPending ?>%"></div>
                    </div>
                </div>

                <div class="status-chart-item">
                    <div class="status-chart-header">
                        <span class="status-label">Completed</span>
                        <span class="status-meta"><?= $stats['completed_appts'] ?> (<?= $pctCompleted ?>%)</span>
                    </div>
                    <div class="status-chart-track">
                        <div class="status-chart-fill" data-width="<?= $pctCompleted ?>%"></div>
                    </div>
                </div>

                <div class="status-chart-item">
                    <div class="status-chart-header">
                        <span class="status-label">Cancelled</span>
                        <span class="status-meta"><?= $stats['cancelled_appts'] ?> (<?= $pctCancelled ?>%)</span>
                    </div>
                    <div class="status-chart-track">
                        <div class="status-chart-fill" data-width="<?= $pctCancelled ?>%"></div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h3 class="card-title">Recent Patients</h3>
                <a href="../patients/patients.php" class="btn btn-outline btn-sm">All</a>
            </div>

            <?php if (empty($recentPatients)): ?>
                <div class="dash-empty-state" style="padding:20px;">
                    <p>No patients registered.</p>
                </div>
            <?php else: ?>
                <div class="recent-patient-list">
                    <?php foreach ($recentPatients as $pt): ?>
                        <a href="../patients/patients.php?search=<?= urlencode($pt['patient_code']) ?>" class="recent-patient-row">
                            <div class="recent-patient-avatar">
                                <?= strtoupper(substr($pt['first_name'], 0, 1) . substr($pt['last_name'], 0, 1)) ?>
                            </div>
                            <div class="recent-patient-info">
                                <span class="recent-patient-name"><?= htmlspecialchars($pt['first_name'] . ' ' . $pt['last_name']) ?></span>
                                <span class="recent-patient-sub"><?= htmlspecialchars($pt['patient_code']) ?> • <?= htmlspecialchars($pt['contact_number']) ?></span>
                            </div>
                            <span class="material-symbols-outlined" style="font-size:16px;color:var(--text-muted);">chevron_right</span>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../shared/footer.php'; ?>
