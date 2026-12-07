<?php
/**
 * Receptionist Appointment Calendar Module
 * Location: dental_clinic/frontend/receptionist/appointments/calendar.php
 */
require_once __DIR__ . '/../../../backend/config/session.php';
require_once __DIR__ . '/../../../backend/config/database.php';
requireReceptionistAuth();

$db = getDB();

// Filters & View Parameters
$viewMode = $_GET['view'] ?? 'week'; // 'day', 'week', 'month'
if (!in_array($viewMode, ['day', 'week', 'month'])) {
    $viewMode = 'week';
}

$refDate = $_GET['date'] ?? date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $refDate)) {
    $refDate = date('Y-m-d');
}

$dentistFilter = !empty($_GET['dentist_id']) ? (int)$_GET['dentist_id'] : 0;
$statusFilter  = trim($_GET['status'] ?? '');

// Calculate Date Range based on view
$timestamp = strtotime($refDate);

if ($viewMode === 'day') {
    $startDate = $refDate;
    $endDate   = $refDate;
    $prevDate  = date('Y-m-d', strtotime('-1 day', $timestamp));
    $nextDate  = date('Y-m-d', strtotime('+1 day', $timestamp));
    $viewTitle = date('l, F j, Y', $timestamp);
} elseif ($viewMode === 'month') {
    $firstDayOfMonth = date('Y-m-01', $timestamp);
    $lastDayOfMonth  = date('Y-m-t', $timestamp);
    $startDate = $firstDayOfMonth;
    $endDate   = $lastDayOfMonth;
    $prevDate  = date('Y-m-d', strtotime('-1 month', $timestamp));
    $nextDate  = date('Y-m-d', strtotime('+1 month', $timestamp));
    $viewTitle = date('F Y', $timestamp);
} else { // 'week'
    // Start on Monday of the week
    $dayOfWeek = (int)date('N', $timestamp); // 1 (Mon) - 7 (Sun)
    $startDate = date('Y-m-d', strtotime('-' . ($dayOfWeek - 1) . ' days', $timestamp));
    $endDate   = date('Y-m-d', strtotime('+' . (7 - $dayOfWeek) . ' days', $timestamp));
    $prevDate  = date('Y-m-d', strtotime('-7 days', strtotime($startDate)));
    $nextDate  = date('Y-m-d', strtotime('+7 days', strtotime($startDate)));
    $viewTitle = date('M j', strtotime($startDate)) . ' – ' . date('M j, Y', strtotime($endDate));
}

// Fetch Active Dentists for filter
$dentists = $db->query("SELECT id, full_name, email FROM users WHERE role = 'Dentist' AND status = 'Active' ORDER BY full_name ASC")->fetchAll();

// Fetch Appointments in the Range
$sql = "
    SELECT a.*, 
           p.patient_code, p.first_name, p.last_name, p.contact_number,
           mh.allergies,
           u.full_name AS dentist_name
    FROM appointments a
    JOIN patients p ON a.patient_id = p.id
    LEFT JOIN medical_histories mh ON mh.patient_id = p.id
    JOIN users u ON a.dentist_id = u.id
    WHERE a.appointment_date BETWEEN ? AND ?
";
$params = [$startDate, $endDate];

if ($dentistFilter > 0) {
    $sql .= " AND a.dentist_id = ?";
    $params[] = $dentistFilter;
}

if (!empty($statusFilter)) {
    $sql .= " AND a.status = ?";
    $params[] = $statusFilter;
}

$sql .= " ORDER BY a.appointment_date ASC, a.start_time ASC";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$calendarAppts = $stmt->fetchAll();

// Group appointments by date
$apptsByDate = [];
foreach ($calendarAppts as $row) {
    $d = $row['appointment_date'];
    if (!isset($apptsByDate[$d])) {
        $apptsByDate[$d] = [];
    }
    $apptsByDate[$d][] = $row;
}

$pageTitle = 'Appointment Management — Calendar';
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
        <a href="<?= $baseUrl ?>receptionist/appointments/calendar.php" class="module-subnav-tab active">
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
    <a href="appointments.php?action=new&date=<?= urlencode($refDate) ?>" class="btn btn-teal btn-sm">
        <span class="material-symbols-outlined" style="font-size:16px;">add</span>
        <span>Book Appointment</span>
    </a>
</div>

<!-- Header Toolbar -->
<div class="card" style="margin-bottom: 20px;">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:16px;">
        <div>
            <h1 style="font-size:22px; font-weight:800; color:var(--text-primary); display:flex; align-items:center; gap:8px;">
                <span class="material-symbols-outlined" style="color:var(--primary); font-size:28px;">calendar_month</span>
                Appointment Calendar
            </h1>
            <p style="font-size:13px; color:var(--text-secondary); margin-top:2px;">
                Front desk visual schedule. View doctor schedules, check seat availability, and manage visit flow.
            </p>
        </div>

        <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
            <a href="appointments.php" class="btn btn-secondary btn-sm" style="display:inline-flex; align-items:center; gap:6px;">
                <span class="material-symbols-outlined" style="font-size:16px;">table_rows</span>
                Table View
            </a>
            <a href="appointments.php?action=new" class="btn btn-primary btn-sm" style="display:inline-flex; align-items:center; gap:6px;">
                <span class="material-symbols-outlined" style="font-size:16px;">add</span>
                Book Appointment
            </a>
        </div>
    </div>
</div>

<!-- Calendar Controls & Filters -->
<div class="card" style="margin-bottom: 20px;">
    <div class="calendar-controls">
        <!-- Date Navigation Controls -->
        <div style="display:flex; align-items:center; gap:8px;">
            <a href="calendar.php?view=<?= $viewMode ?>&date=<?= $prevDate ?>&dentist_id=<?= $dentistFilter ?>&status=<?= urlencode($statusFilter) ?>" 
               class="btn btn-secondary btn-sm" title="Previous period">
                <span class="material-symbols-outlined" style="font-size:18px;">chevron_left</span>
            </a>
            <a href="calendar.php?view=<?= $viewMode ?>&date=<?= date('Y-m-d') ?>&dentist_id=<?= $dentistFilter ?>&status=<?= urlencode($statusFilter) ?>" 
               class="btn btn-secondary btn-sm" style="font-weight:700;">
                Today
            </a>
            <a href="calendar.php?view=<?= $viewMode ?>&date=<?= $nextDate ?>&dentist_id=<?= $dentistFilter ?>&status=<?= urlencode($statusFilter) ?>" 
               class="btn btn-secondary btn-sm" title="Next period">
                <span class="material-symbols-outlined" style="font-size:18px;">chevron_right</span>
            </a>

            <div style="font-size: 16px; font-weight:800; color:var(--text-primary); margin-left: 8px;">
                <?= htmlspecialchars($viewTitle) ?>
            </div>
        </div>

        <!-- View Switcher & Filters Form -->
        <form method="GET" action="calendar.php" style="display:flex; align-items:center; gap:8px; flex-wrap:wrap; margin:0;">
            <input type="hidden" name="view" value="<?= htmlspecialchars($viewMode) ?>">

            <!-- Jump to Date -->
            <input type="date" name="date" value="<?= htmlspecialchars($refDate) ?>" 
                   class="form-control" style="width: auto; padding: 6px 10px; font-size: 12.5px;" 
                   onchange="this.form.submit()">

            <!-- Dentist Filter -->
            <select name="dentist_id" class="form-control" style="width: auto; max-width: 210px; padding: 6px 10px; font-size: 12.5px;" onchange="this.form.submit()">
                <option value="0">All Dentists</option>
                <?php foreach ($dentists as $d): ?>
                    <option value="<?= $d['id'] ?>" <?= ($dentistFilter === (int)$d['id']) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($d['full_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <!-- Status Filter -->
            <select name="status" class="form-control" style="width: auto; padding: 6px 10px; font-size: 12.5px;" onchange="this.form.submit()">
                <option value="">All Statuses</option>
                <option value="Confirmed" <?= ($statusFilter === 'Confirmed') ? 'selected' : '' ?>>Confirmed</option>
                <option value="Pending" <?= ($statusFilter === 'Pending') ? 'selected' : '' ?>>Pending</option>
                <option value="Checked-in" <?= ($statusFilter === 'Checked-in') ? 'selected' : '' ?>>Checked-in</option>
                <option value="In Progress" <?= ($statusFilter === 'In Progress') ? 'selected' : '' ?>>In Progress</option>
                <option value="Completed" <?= ($statusFilter === 'Completed') ? 'selected' : '' ?>>Completed</option>
                <option value="Cancelled" <?= ($statusFilter === 'Cancelled') ? 'selected' : '' ?>>Cancelled</option>
                <option value="No-Show" <?= ($statusFilter === 'No-Show') ? 'selected' : '' ?>>No-Show</option>
            </select>

            <!-- View Tabs -->
            <div style="display:inline-flex; border:1px solid var(--border); border-radius:var(--radius-sm); overflow:hidden; flex-shrink:0;">
                <a href="calendar.php?view=day&date=<?= $refDate ?>&dentist_id=<?= $dentistFilter ?>&status=<?= urlencode($statusFilter) ?>" 
                   style="padding:6px 12px; font-size:12px; font-weight:700; text-decoration:none; background:<?= ($viewMode==='day') ? 'var(--primary)' : '#fff' ?>; color:<?= ($viewMode==='day') ? '#fff' : 'var(--text-secondary)' ?>;">
                   Day
                </a>
                <a href="calendar.php?view=week&date=<?= $refDate ?>&dentist_id=<?= $dentistFilter ?>&status=<?= urlencode($statusFilter) ?>" 
                   style="padding:6px 12px; font-size:12px; font-weight:700; text-decoration:none; background:<?= ($viewMode==='week') ? 'var(--primary)' : '#fff' ?>; color:<?= ($viewMode==='week') ? '#fff' : 'var(--text-secondary)' ?>;">
                   Week
                </a>
                <a href="calendar.php?view=month&date=<?= $refDate ?>&dentist_id=<?= $dentistFilter ?>&status=<?= urlencode($statusFilter) ?>" 
                   style="padding:6px 12px; font-size:12px; font-weight:700; text-decoration:none; background:<?= ($viewMode==='month') ? 'var(--primary)' : '#fff' ?>; color:<?= ($viewMode==='month') ? '#fff' : 'var(--text-secondary)' ?>;">
                   Month
                </a>
            </div>
        </form>
    </div>
</div>

<?php
$selectedDentistLabel = 'All Dentists';
if ($dentistFilter > 0) {
    foreach ($dentists as $d) {
        if ((int)$d['id'] === $dentistFilter) {
            $selectedDentistLabel = $d['full_name'];
            break;
        }
    }
}
$subHeaderOwner = ($_SESSION['full_name'] ?? 'Front Desk Receptionist') . ' • ' . $selectedDentistLabel;
$subHeaderPeriod = strtoupper($headerLabel);
?>

<!-- Calendar Body Display -->
<?php if ($viewMode === 'week'): ?>
    <!-- WEEK VIEW (Purple Template Grid) -->
    <div class="cal-template-wrap">
        <div class="cal-template-banner">
            <h2>Appointment Calendar</h2>
            <span style="font-size:12px; font-weight:700; opacity:0.9;">D.O.C Clinic &bull; Week View</span>
        </div>
        <div class="cal-template-subbar">
            <span class="cal-template-subbar-left"><?= htmlspecialchars($subHeaderOwner) ?></span>
            <span class="cal-template-subbar-right"><?= htmlspecialchars($subHeaderPeriod) ?></span>
        </div>

        <div class="cal-template-weekdays">
            <div>Monday</div>
            <div>Tuesday</div>
            <div>Wednesday</div>
            <div>Thursday</div>
            <div>Friday</div>
            <div class="is-weekend-col">Saturday</div>
            <div class="is-weekend-col">Sunday</div>
        </div>

        <div class="cal-template-grid">
            <?php
            $curr = strtotime($startDate);
            for ($i = 0; $i < 7; $i++):
                $dStr = date('Y-m-d', $curr);
                $isToday = ($dStr === date('Y-m-d'));
                $dow = (int)date('N', $curr);
                $isWeekend = ($dow >= 6);
                $dayAppts = $apptsByDate[$dStr] ?? [];
            ?>
                <div class="cal-template-cell <?= $isToday ? 'is-today' : '' ?>">
                    <div class="cal-template-cell-bar">
                        <span style="font-size:10.5px; opacity:0.92;"><?= !empty($dayAppts) ? count($dayAppts) . ' visit' . (count($dayAppts) > 1 ? 's' : '') : '' ?></span>
                        <span class="cal-day-circle"><?= date('j', $curr) ?></span>
                    </div>
                    <div class="cal-template-week-body">
                        <?php if (empty($dayAppts)): ?>
                            <div style="font-size:11px; color:#94a3b8; text-align:center; padding:18px 0;">No visits</div>
                        <?php else: ?>
                            <?php foreach ($dayAppts as $apt): ?>
                                <div class="cal-template-entry <?= $isWeekend ? 'is-weekend-entry' : '' ?>"
                                     onclick='showApptDetails(<?= json_encode($apt) ?>)'>
                                    <div class="cal-template-entry-time"><?= date('H:i', strtotime($apt['start_time'])) ?></div>
                                    <div style="min-width:0;">
                                        <div class="cal-template-entry-title"><?= htmlspecialchars($apt['first_name'] . ' ' . $apt['last_name']) ?></div>
                                        <div class="cal-template-entry-sub"><?= htmlspecialchars($apt['service_type']) ?></div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            <?php
                $curr = strtotime('+1 day', $curr);
            endfor;
            ?>
        </div>
    </div>

<?php elseif ($viewMode === 'month'): ?>
    <!-- MONTH VIEW (Purple Template Grid) -->
    <div class="cal-template-wrap">
        <div class="cal-template-banner">
            <h2>Appointment Calendar</h2>
            <span style="font-size:12px; font-weight:700; opacity:0.9;">D.O.C Clinic &bull; Month View</span>
        </div>
        <div class="cal-template-subbar">
            <span class="cal-template-subbar-left"><?= htmlspecialchars($subHeaderOwner) ?></span>
            <span class="cal-template-subbar-right"><?= htmlspecialchars($subHeaderPeriod) ?></span>
        </div>

        <div class="cal-template-weekdays">
            <div>Monday</div>
            <div>Tuesday</div>
            <div>Wednesday</div>
            <div>Thursday</div>
            <div>Friday</div>
            <div class="is-weekend-col">Saturday</div>
            <div class="is-weekend-col">Sunday</div>
        </div>

        <div class="cal-template-grid">
            <?php
            $firstDayTimestamp = strtotime($startDate);
            $dayOfWeekStart = (int)date('N', $firstDayTimestamp); // 1 (Mon) to 7 (Sun)
            $totalDaysInMonth = (int)date('t', $firstDayTimestamp);

            for ($pad = 1; $pad < $dayOfWeekStart; $pad++):
            ?>
                <div class="cal-template-cell is-outside">
                    <div class="cal-template-cell-bar"><span></span><span></span></div>
                    <div class="cal-template-cell-body"></div>
                </div>
            <?php endfor; ?>

            <?php
            for ($day = 1; $day <= $totalDaysInMonth; $day++):
                $curDate = date('Y-m-', $firstDayTimestamp) . sprintf('%02d', $day);
                $isToday = ($curDate === date('Y-m-d'));
                $dow = (int)date('N', strtotime($curDate));
                $isWeekend = ($dow >= 6);
                $dayAppts = $apptsByDate[$curDate] ?? [];
            ?>
                <div class="cal-template-cell <?= $isToday ? 'is-today' : '' ?>">
                    <div class="cal-template-cell-bar">
                        <span style="font-size:10px; opacity:0.92;"><?= $isToday ? 'TODAY' : '' ?></span>
                        <span class="cal-day-circle"><?= $day ?></span>
                    </div>
                    <div class="cal-template-cell-body">
                        <?php foreach (array_slice($dayAppts, 0, 5) as $apt): ?>
                            <div class="cal-template-entry <?= $isWeekend ? 'is-weekend-entry' : '' ?>"
                                 title="<?= htmlspecialchars(date('h:i A', strtotime($apt['start_time'])) . ' • ' . $apt['first_name'] . ' ' . $apt['last_name'] . ' • ' . $apt['service_type']) ?>"
                                 onclick='showApptDetails(<?= json_encode($apt) ?>)'>
                                <div class="cal-template-entry-time"><?= date('H:i', strtotime($apt['start_time'])) ?></div>
                                <div style="min-width:0;">
                                    <div class="cal-template-entry-title"><?= htmlspecialchars($apt['first_name'] . ' ' . $apt['last_name']) ?></div>
                                    <div class="cal-template-entry-sub"><?= htmlspecialchars($apt['dentist_name']) ?></div>
                                </div>
                            </div>
                        <?php endforeach; ?>

                        <?php if (count($dayAppts) > 5): ?>
                            <div style="font-size:10px; color:#7c3aed; font-weight:800; cursor:pointer; padding-left:4px;" onclick="location.href='calendar.php?view=day&date=<?= $curDate ?>'">
                                +<?= count($dayAppts) - 5 ?> more...
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endfor; ?>

            <?php
            $totalCellsRendered = ($dayOfWeekStart - 1) + $totalDaysInMonth;
            $trailingCells = (7 - ($totalCellsRendered % 7)) % 7;
            if ($trailingCells > 0):
            ?>
                <div class="cal-template-notes-cell" style="grid-column: span <?= $trailingCells ?>;">
                    <div class="cal-template-notes-title">NOTES:</div>
                    <div class="cal-template-notes-body">
                        Clinic Hours: Tuesday – Sunday, 9:00 AM – 5:00 PM (Closed Mondays).<br>
                        Click any appointment entry to inspect patient details, attending specialist, and visit status.
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>

<?php else: ?>
    <!-- DAY VIEW (Purple Template Layout) -->
    <div class="cal-template-wrap">
        <div class="cal-template-banner">
            <h2>Appointment Calendar</h2>
            <span style="font-size:12px; font-weight:700; opacity:0.9;">D.O.C Clinic &bull; Day View (<?= count($calendarAppts) ?> Visits)</span>
        </div>
        <div class="cal-template-subbar">
            <span class="cal-template-subbar-left"><?= htmlspecialchars($subHeaderOwner) ?></span>
            <span class="cal-template-subbar-right"><?= strtoupper(date('l, F j, Y', strtotime($refDate))) ?></span>
        </div>

        <div class="cal-template-cell-bar" style="padding:6px 16px;">
            <span>SCHEDULED VISITS</span>
            <span class="cal-day-circle"><?= date('j', strtotime($refDate)) ?></span>
        </div>

        <?php if (empty($calendarAppts)): ?>
            <div style="text-align:center; padding:50px 20px; color:var(--text-secondary); background:#fff;">
                <span class="material-symbols-outlined" style="font-size:48px; color:var(--border);">event_busy</span>
                <p style="margin-top:10px; font-size:15px; font-weight:600;">No appointments scheduled for this date.</p>
                <a href="appointments.php?action=new&date=<?= $refDate ?>" class="btn btn-primary btn-sm" style="margin-top:12px; display:inline-flex; align-items:center; gap:6px;">
                    <span class="material-symbols-outlined" style="font-size:16px;">add</span> Book Appointment for This Day
                </a>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Time Window</th>
                            <th>Code</th>
                            <th>Patient</th>
                            <th>Assigned Doctor</th>
                            <th>Service</th>
                            <th>Status</th>
                            <th style="text-align:right;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($calendarAppts as $apt): 
                            $badgeClass = 'badge-confirmed';
                            if ($apt['status'] === 'Checked-in') $badgeClass = 'badge-checked-in';
                            elseif ($apt['status'] === 'In Progress') $badgeClass = 'badge-in-progress';
                            elseif ($apt['status'] === 'Pending') $badgeClass = 'badge-pending';
                            elseif ($apt['status'] === 'Completed') $badgeClass = 'badge-completed';
                            elseif ($apt['status'] === 'Cancelled') $badgeClass = 'badge-cancelled';
                            elseif ($apt['status'] === 'No-Show') $badgeClass = 'badge-no-show';
                        ?>
                            <tr>
                                <td>
                                    <div style="font-weight:700; color:var(--text-primary);">
                                        <?= date('h:i A', strtotime($apt['start_time'])) ?> – <?= date('h:i A', strtotime($apt['end_time'])) ?>
                                    </div>
                                </td>
                                <td>
                                    <span style="font-family:monospace; font-weight:700; color:var(--primary);">
                                        <?= htmlspecialchars($apt['appointment_code']) ?>
                                    </span>
                                </td>
                                <td>
                                    <div style="font-weight:700; color:var(--text-primary);">
                                        <?= htmlspecialchars($apt['first_name'] . ' ' . $apt['last_name']) ?>
                                    </div>
                                    <span style="font-size:11px; color:var(--text-secondary);">
                                        <?= htmlspecialchars($apt['patient_code']) ?> • <?= htmlspecialchars($apt['contact_number']) ?>
                                    </span>
                                </td>
                                <td>
                                    <div style="font-weight:700; color:var(--primary);"><?= htmlspecialchars($apt['dentist_name']) ?></div>
                                </td>
                                <td>
                                    <span class="badge" style="background:#f1f5f9; color:var(--text-primary);">
                                        <?= htmlspecialchars($apt['service_type']) ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="badge <?= $badgeClass ?>">
                                        <?= htmlspecialchars($apt['status']) ?>
                                    </span>
                                </td>
                                <td style="text-align:right;">
                                    <div style="display:inline-flex; gap:6px;">
                                        <?php if ($apt['appointment_date'] === date('Y-m-d') && in_array($apt['status'], ['Confirmed', 'Pending'])): ?>
                                            <a href="../checkin/checkin.php?search=<?= urlencode($apt['appointment_code']) ?>" 
                                               class="btn btn-primary btn-sm" style="font-size:11px; padding:4px 8px;" title="Check-in Patient">
                                                Check In
                                            </a>
                                        <?php endif; ?>
                                        <button type="button" class="btn btn-secondary btn-sm" style="font-size:11px; padding:4px 8px;"
                                                onclick='showApptDetails(<?= json_encode($apt) ?>)'>
                                            Details
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<!-- Appointment Details Modal -->
<div id="apptDetailModal" class="modal-backdrop" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(30, 27, 75, 0.45); backdrop-filter:blur(4px); -webkit-backdrop-filter:blur(4px); z-index:1000; align-items:center; justify-content:center;">
    <div class="card" style="width: 520px; max-width: 95%; max-height: 90vh; overflow-y:auto; box-shadow:var(--shadow-xl); animation:fadeIn 0.2s ease;">
        <div style="display:flex; justify-content:space-between; align-items:center; padding-bottom:12px; border-bottom:1px solid var(--border); margin-bottom:16px;">
            <h3 style="font-size:17px; font-weight:800; color:var(--text-primary); display:flex; align-items:center; gap:8px;">
                <span class="material-symbols-outlined" style="color:var(--primary);">event</span>
                Appointment Details
            </h3>
            <button type="button" onclick="closeApptModal()" style="background:none; border:none; cursor:pointer; color:var(--text-secondary);">
                <span class="material-symbols-outlined">close</span>
            </button>
        </div>

        <div id="modalContent" style="font-size:13px; line-height:1.6;">
            <!-- Populated dynamically via JS -->
        </div>

        <div style="margin-top:20px; padding-top:12px; border-top:1px solid var(--border); display:flex; justify-content:flex-end; gap:8px;" id="modalActions">
            <button type="button" class="btn btn-secondary btn-sm" onclick="closeApptModal()">Close</button>
        </div>
    </div>
</div>

<script>
function showApptDetails(apt) {
    const isToday = (apt.appointment_date === '<?= date('Y-m-d') ?>');
    let statusBadgeColor = '#f3e8ff';
    let statusTextColor = '#5b21b6';

    if (apt.status === 'Confirmed') { statusBadgeColor = '#f3e8ff'; statusTextColor = '#5b21b6'; }
    else if (apt.status === 'Checked-in') { statusBadgeColor = '#ede9fe'; statusTextColor = '#5b21b6'; }
    else if (apt.status === 'In Progress') { statusBadgeColor = '#ede9fe'; statusTextColor = '#4c1d95'; }
    else if (apt.status === 'Pending') { statusBadgeColor = '#f5f3ff'; statusTextColor = '#6d28d9'; }
    else if (apt.status === 'Completed') { statusBadgeColor = '#faf5ff'; statusTextColor = '#6b21a8'; }

    let html = `
        <div style="background:#f8fafc; padding:12px; border-radius:var(--radius-sm); margin-bottom:14px; border:1px solid var(--border);">
            <div style="display:flex; justify-content:space-between; align-items:center;">
                <span style="font-family:monospace; font-weight:800; font-size:15px; color:var(--primary);">${apt.appointment_code}</span>
                <span style="background:${statusBadgeColor}; color:${statusTextColor}; font-weight:800; padding:3px 10px; border-radius:12px; font-size:11px;">
                    ${apt.status}
                </span>
            </div>
            <div style="margin-top:6px; font-weight:700; color:var(--text-primary); font-size:14px;">
                ${apt.first_name} ${apt.last_name} 
                <span style="font-weight:400; color:var(--text-secondary); font-size:12px;">(${apt.patient_code})</span>
            </div>
            <div style="color:var(--text-secondary); font-size:12px;">Phone: ${apt.contact_number || 'N/A'}</div>
        </div>

        <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-bottom:12px;">
            <div>
                <label style="font-size:11px; font-weight:700; color:var(--text-muted); text-transform:uppercase;">Date & Time</label>
                <div style="font-weight:600; color:var(--text-primary);">${apt.appointment_date}</div>
                <div style="font-size:12px; color:var(--text-secondary);">${apt.start_time} - ${apt.end_time}</div>
            </div>
            <div>
                <label style="font-size:11px; font-weight:700; color:var(--text-muted); text-transform:uppercase;">Assigned Doctor</label>
                <div style="font-weight:600; color:var(--text-primary);">${apt.dentist_name}</div>
            </div>
        </div>

        <div style="margin-bottom:12px;">
            <label style="font-size:11px; font-weight:700; color:var(--text-muted); text-transform:uppercase;">Dental Service</label>
            <div style="font-weight:600; color:var(--text-primary);">${apt.service_type}</div>
        </div>
    `;

    if (apt.allergies) {
        html += `
            <div style="background:#fef2f2; border:1px solid #fecaca; border-radius:var(--radius-sm); padding:8px 12px; margin-bottom:12px; color:#991b1b; font-size:12px;">
                <strong>Medical Alert:</strong> ${apt.allergies}
            </div>
        `;
    }

    if (apt.notes) {
        html += `
            <div style="margin-bottom:12px;">
                <label style="font-size:11px; font-weight:700; color:var(--text-muted); text-transform:uppercase;">Notes / Reason</label>
                <div style="background:#fff; border:1px solid var(--border); padding:8px; border-radius:var(--radius-sm); font-size:12px; color:var(--text-primary);">
                    ${apt.notes}
                </div>
            </div>
        `;
    }

    document.getElementById('modalContent').innerHTML = html;

    let actions = `<button type="button" class="btn btn-secondary btn-sm" onclick="closeApptModal()">Close</button>`;

    if (isToday && (apt.status === 'Confirmed' || apt.status === 'Pending')) {
        actions = `
            <a href="../checkin/checkin.php?search=${encodeURIComponent(apt.appointment_code)}" class="btn btn-primary btn-sm">
                Check In Patient
            </a>
            <a href="appointments.php" class="btn btn-secondary btn-sm">Manage in Appointments</a>
            ${actions}
        `;
    } else {
        actions = `
            <a href="appointments.php" class="btn btn-secondary btn-sm">Manage / Reschedule</a>
            ${actions}
        `;
    }

    document.getElementById('modalActions').innerHTML = actions;
    document.getElementById('apptDetailModal').style.display = 'flex';
}

function closeApptModal() {
    document.getElementById('apptDetailModal').style.display = 'none';
}
</script>

<?php require_once __DIR__ . '/../shared/footer.php'; ?>
