<?php
/**
 * Receptionist Appointment Status Audit History
 * Location: dental_clinic/frontend/receptionist/appointments/history.php
 */
require_once __DIR__ . '/../../../backend/config/session.php';
require_once __DIR__ . '/../../../backend/config/database.php';
requireReceptionistAuth();

$db = getDB();

// Filters
$searchQuery  = trim($_GET['search'] ?? '');
$statusFilter = trim($_GET['new_status'] ?? '');
$fromDate     = trim($_GET['from_date'] ?? '');
$toDate       = trim($_GET['to_date'] ?? '');

$sql = "
    SELECT h.*, 
           a.appointment_code, a.appointment_date, a.start_time, a.end_time, a.service_type,
           p.id AS patient_id, p.patient_code, p.first_name, p.last_name,
           u_doc.full_name AS dentist_name,
           u_actor.full_name AS actor_name, u_actor.role AS actor_role
    FROM appointment_history h
    JOIN appointments a ON h.appointment_id = a.id
    JOIN patients p ON a.patient_id = p.id
    JOIN users u_doc ON a.dentist_id = u_doc.id
    LEFT JOIN users u_actor ON h.changed_by = u_actor.id
    WHERE 1=1
";
$params = [];

if (!empty($searchQuery)) {
    $sql .= " AND (a.appointment_code LIKE ? OR p.patient_code LIKE ? OR p.first_name LIKE ? OR p.last_name LIKE ?)";
    $like = "%{$searchQuery}%";
    $params = array_merge($params, [$like, $like, $like, $like]);
}

if (!empty($statusFilter)) {
    $sql .= " AND h.new_status = ?";
    $params[] = $statusFilter;
}

if (!empty($fromDate)) {
    $sql .= " AND DATE(h.created_at) >= ?";
    $params[] = $fromDate;
}

if (!empty($toDate)) {
    $sql .= " AND DATE(h.created_at) <= ?";
    $params[] = $toDate;
}

$sql .= " ORDER BY h.created_at DESC, h.id DESC";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$historyLogs = $stmt->fetchAll();

$pageTitle = 'Appointment Management — Audit History';
$activeNav = 'appointments';
require_once __DIR__ . '/../shared/header.php';
?>

<!-- Appointment Management Module Sub-Navigation -->
<div class="module-subnav">
    <div class="module-subnav-links">
        <a href="<?= $baseUrl ?>receptionist/appointments/appointments.php" class="module-subnav-tab">
            <span class="material-symbols-outlined" style="font-size:18px;">event_available</span>
            <span>Manage Appointments</span>
        </a>
        <a href="<?= $baseUrl ?>receptionist/appointments/calendar.php" class="module-subnav-tab">
            <span class="material-symbols-outlined" style="font-size:18px;">calendar_month</span>
            <span>Appointment Calendar</span>
        </a>
        <a href="<?= $baseUrl ?>receptionist/appointments/history.php" class="module-subnav-tab active">
            <span class="material-symbols-outlined" style="font-size:18px;">history</span>
            <span>Status Audit History (<?= count($historyLogs) ?>)</span>
        </a>
        <a href="<?= $baseUrl ?>receptionist/schedules/schedules.php" class="module-subnav-tab">
            <span class="material-symbols-outlined" style="font-size:18px;">calendar_clock</span>
            <span>Dentist Schedules</span>
        </a>
    </div>
</div>

<!-- Header Toolbar -->
<div class="card" style="margin-bottom: 20px;">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:16px;">
        <div>
            <h1 style="font-size:22px; font-weight:800; color:var(--text-primary); display:flex; align-items:center; gap:8px;">
                <span class="material-symbols-outlined" style="color:var(--primary); font-size:28px;">history</span>
                Appointment Status Audit Trail
            </h1>
            <p style="font-size:13px; color:var(--text-secondary); margin-top:2px;">
                Full chronological log of booking, confirmations, check-ins, cancellations, and visit completions.
            </p>
        </div>

        <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
            <a href="appointments.php" class="btn btn-secondary btn-sm" style="display:inline-flex; align-items:center; gap:6px;">
                <span class="material-symbols-outlined" style="font-size:16px;">event_available</span>
                Manage Appointments
            </a>
            <a href="calendar.php" class="btn btn-secondary btn-sm" style="display:inline-flex; align-items:center; gap:6px;">
                <span class="material-symbols-outlined" style="font-size:16px;">calendar_month</span>
                Calendar
            </a>
        </div>
    </div>
</div>

<!-- Filter Form -->
<div class="card" style="margin-bottom: 20px;">
    <form method="GET" action="history.php" style="display:grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)) 120px; gap:12px; align-items:end; margin:0;">
        <div>
            <label style="font-size:11px; font-weight:700; color:var(--text-muted); text-transform:uppercase; display:block; margin-bottom:4px;">Search Record</label>
            <input type="text" name="search" class="form-control" placeholder="APT Code, Patient ID or Name..." value="<?= htmlspecialchars($searchQuery) ?>" style="font-size:13px; padding:7px 10px;">
        </div>

        <div>
            <label style="font-size:11px; font-weight:700; color:var(--text-muted); text-transform:uppercase; display:block; margin-bottom:4px;">Status Transition</label>
            <select name="new_status" class="form-control" style="font-size:13px; padding:7px 10px;">
                <option value="">All Status Transitions</option>
                <option value="Confirmed" <?= ($statusFilter === 'Confirmed') ? 'selected' : '' ?>>Confirmed</option>
                <option value="Pending" <?= ($statusFilter === 'Pending') ? 'selected' : '' ?>>Pending</option>
                <option value="Checked-in" <?= ($statusFilter === 'Checked-in') ? 'selected' : '' ?>>Checked-in</option>
                <option value="In Progress" <?= ($statusFilter === 'In Progress') ? 'selected' : '' ?>>In Progress</option>
                <option value="Completed" <?= ($statusFilter === 'Completed') ? 'selected' : '' ?>>Completed</option>
                <option value="Cancelled" <?= ($statusFilter === 'Cancelled') ? 'selected' : '' ?>>Cancelled</option>
                <option value="No-Show" <?= ($statusFilter === 'No-Show') ? 'selected' : '' ?>>No-Show</option>
            </select>
        </div>

        <div>
            <label style="font-size:11px; font-weight:700; color:var(--text-muted); text-transform:uppercase; display:block; margin-bottom:4px;">From Date</label>
            <input type="date" name="from_date" class="form-control" value="<?= htmlspecialchars($fromDate) ?>" style="font-size:13px; padding:7px 10px;">
        </div>

        <div>
            <label style="font-size:11px; font-weight:700; color:var(--text-muted); text-transform:uppercase; display:block; margin-bottom:4px;">To Date</label>
            <input type="date" name="to_date" class="form-control" value="<?= htmlspecialchars($toDate) ?>" style="font-size:13px; padding:7px 10px;">
        </div>

        <div style="display:flex; gap:6px; align-items:center;">
            <button type="submit" class="btn btn-primary" style="flex:1; height:42px; padding:0 14px; font-size:13px; display:inline-flex; align-items:center; justify-content:center;">Filter</button>
            <a href="history.php" class="btn btn-secondary" style="height:42px; padding:0 12px; font-size:13px; display:inline-flex; align-items:center; justify-content:center;" title="Reset Filters">
                <span class="material-symbols-outlined" style="font-size:18px;">refresh</span>
            </a>
        </div>
    </form>
</div>

<!-- History Table -->
<div class="card">
    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px;">
        <h2 style="font-size:16px; font-weight:700; color:var(--text-primary);">
            Recorded Transition Logs (<?= count($historyLogs) ?>)
        </h2>
        <span style="font-size:12px; color:var(--text-secondary);">
            Immutable System Audit Trail
        </span>
    </div>

    <?php if (empty($historyLogs)): ?>
        <div style="text-align:center; padding:50px 20px; color:var(--text-secondary);">
            <span class="material-symbols-outlined" style="font-size:48px; color:var(--border);">history_toggle_off</span>
            <p style="margin-top:10px; font-size:15px; font-weight:600;">No history logs match your search criteria.</p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Timestamp</th>
                        <th>Appointment</th>
                        <th>Patient Details</th>
                        <th>Assigned Doctor</th>
                        <th>Status Transition</th>
                        <th>Changed By</th>
                        <th>Reason / Activity Note</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($historyLogs as $log): 
                        $newBadgeClass = 'badge-confirmed';
                        if ($log['new_status'] === 'Checked-in') $newBadgeClass = 'badge-checked-in';
                        elseif ($log['new_status'] === 'In Progress') $newBadgeClass = 'badge-in-progress';
                        elseif ($log['new_status'] === 'Pending') $newBadgeClass = 'badge-pending';
                        elseif ($log['new_status'] === 'Completed') $newBadgeClass = 'badge-completed';
                        elseif ($log['new_status'] === 'Cancelled') $newBadgeClass = 'badge-cancelled';
                        elseif ($log['new_status'] === 'No-Show') $newBadgeClass = 'badge-no-show';
                    ?>
                        <tr>
                            <td>
                                <div style="font-weight:700; color:var(--text-primary); font-size:12px;">
                                    <?= date('M j, Y', strtotime($log['created_at'])) ?>
                                </div>
                                <span style="font-size:11px; color:var(--text-secondary); font-family:monospace;">
                                    <?= date('h:i:s A', strtotime($log['created_at'])) ?>
                                </span>
                            </td>

                            <td>
                                <a href="appointments.php?search=<?= urlencode($log['appointment_code']) ?>" style="font-family:monospace; font-weight:800; color:var(--primary); text-decoration:none;">
                                    <?= htmlspecialchars($log['appointment_code']) ?>
                                </a>
                                <div style="font-size:11px; color:var(--text-secondary);">
                                    <?= date('M j, Y', strtotime($log['appointment_date'])) ?>
                                </div>
                            </td>

                            <td>
                                <div style="font-weight:700; color:var(--text-primary);">
                                    <a href="../patients/profile.php?id=<?= $log['patient_id'] ?>" style="color:inherit; text-decoration:none;">
                                        <?= htmlspecialchars($log['first_name'] . ' ' . $log['last_name']) ?>
                                    </a>
                                </div>
                                <span style="font-size:11px; color:var(--text-secondary);">
                                    <?= htmlspecialchars($log['patient_code']) ?>
                                </span>
                            </td>

                            <td>
                                <div style="font-size:13px; font-weight:600; color:var(--text-primary);">
                                    <?= htmlspecialchars($log['dentist_name']) ?>
                                </div>
                                <span style="font-size:11px; color:var(--text-secondary);">
                                    <?= htmlspecialchars($log['service_type']) ?>
                                </span>
                            </td>

                            <td>
                                <div style="display:flex; align-items:center; gap:6px;">
                                    <?php if (!empty($log['previous_status'])): ?>
                                        <span class="badge" style="background:#f1f5f9; color:var(--text-secondary); font-size:10px;">
                                            <?= htmlspecialchars($log['previous_status']) ?>
                                        </span>
                                        <span class="material-symbols-outlined" style="font-size:14px; color:var(--text-muted);">arrow_forward</span>
                                    <?php endif; ?>
                                    <span class="badge <?= $newBadgeClass ?>" style="font-size:11px;">
                                        <?= htmlspecialchars($log['new_status']) ?>
                                    </span>
                                </div>
                            </td>

                            <td>
                                <div style="font-weight:700; font-size:12px; color:var(--text-primary);">
                                    <?= htmlspecialchars($log['actor_name'] ?? 'System') ?>
                                </div>
                                <span style="font-size:10px; color:var(--text-secondary); text-transform:uppercase;">
                                    <?= htmlspecialchars($log['actor_role'] ?? 'Automated') ?>
                                </span>
                            </td>

                            <td>
                                <div style="font-size:12px; color:var(--text-primary); max-width:280px;">
                                    <?= htmlspecialchars($log['change_reason'] ?? 'Status updated') ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../shared/footer.php'; ?>
