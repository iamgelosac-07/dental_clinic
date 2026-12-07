<?php
/**
 * Receptionist Module: Dentist Schedules & Chair Availability
 * Location: dental_clinic/frontend/receptionist/schedules/schedules.php
 * Connected to Admin Dentist Schedules (dentist_schedules) & Dentist Portal
 */
require_once __DIR__ . '/../../../backend/config/session.php';
require_once __DIR__ . '/../../../backend/config/database.php';
requireReceptionistAuth();

$db = getDB();
$receptionistId = get_auth_user_id();

$selectedDate    = trim($_GET['date'] ?? date('Y-m-d'));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $selectedDate)) {
    $selectedDate = date('Y-m-d');
}
$selectedDentist = (int)($_GET['dentist_id'] ?? 0);
$selectedDow     = (int)date('w', strtotime($selectedDate)); // 0 (Sun) - 6 (Sat)

$daysMap = [
    1 => 'Monday',
    2 => 'Tuesday',
    3 => 'Wednesday',
    4 => 'Thursday',
    5 => 'Friday',
    6 => 'Saturday',
    0 => 'Sunday',
];

// Fetch all active Dentists
$dentists = $db->query("
    SELECT id, full_name, email, contact_number, status
    FROM users
    WHERE role = 'Dentist' AND status = 'Active'
    ORDER BY full_name ASC
")->fetchAll(PDO::FETCH_ASSOC);

// Ensure every active dentist has 7-day baseline rows in dentist_schedules
foreach ($dentists as $doc) {
    $docId = (int)$doc['id'];
    $chk = $db->prepare("SELECT COUNT(*) FROM dentist_schedules WHERE dentist_id = ?");
    $chk->execute([$docId]);
    if ((int)$chk->fetchColumn() === 0) {
        $ins = $db->prepare("
            INSERT IGNORE INTO dentist_schedules
                (dentist_id, day_of_week, start_time, end_time, break_start, break_end, slot_duration_minutes, is_active)
            VALUES (?, ?, '09:00:00', '17:00:00', '12:00:00', '13:00:00', 60, ?)
        ");
        for ($d = 0; $d <= 6; $d++) {
            $ins->execute([$docId, $d, ($d === 0 ? 0 : 1)]);
        }
    }
}

// Handle Front Desk Schedule Coordination Update (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'update_dentist_day') {
        $schedId      = (int)($_POST['schedule_id'] ?? 0);
        $dentistId    = (int)($_POST['dentist_id'] ?? 0);
        $startTime    = trim($_POST['start_time'] ?? '09:00');
        $endTime      = trim($_POST['end_time'] ?? '17:00');
        $breakStart   = trim($_POST['break_start'] ?? '12:00');
        $breakEnd     = trim($_POST['break_end'] ?? '13:00');
        $slotDuration = max(15, min(120, (int)($_POST['slot_duration'] ?? 60)));
        $isActive     = isset($_POST['is_active']) ? (int)$_POST['is_active'] : 1;

        if ($schedId > 0 && $dentistId > 0) {
            $upd = $db->prepare("
                UPDATE dentist_schedules
                SET start_time = ?, end_time = ?, break_start = ?, break_end = ?, slot_duration_minutes = ?, is_active = ?
                WHERE id = ? AND dentist_id = ?
            ");
            $upd->execute([$startTime, $endTime, $breakStart ?: null, $breakEnd ?: null, $slotDuration, $isActive, $schedId, $dentistId]);

            // Notify Dentist of schedule adjustment
            $db->prepare("INSERT INTO notifications (user_id, notification_type, title, message) VALUES (?, 'System', 'Clinic Schedule Updated', 'Front Desk updated your weekly clinic shift availability.')")
               ->execute([$dentistId]);

            log_activity('UPDATE_DENTIST_SCHEDULE', 'dentist_schedules', $schedId, "Front Desk updated schedule ID {$schedId} for Dentist ID {$dentistId}");
            set_flash('success', 'Dentist schedule updated and synced with Admin & Dentist portals.');
        }
        header("Location: schedules.php?date=" . urlencode($selectedDate) . ($selectedDentist > 0 ? "&dentist_id={$selectedDentist}" : ""));
        exit;
    }
}

// Fetch all weekly schedules grouped by dentist_id
$allSchedules = $db->query("
    SELECT ds.*, u.full_name AS dentist_name
    FROM dentist_schedules ds
    JOIN users u ON ds.dentist_id = u.id
    WHERE u.role = 'Dentist' AND u.status = 'Active'
    ORDER BY u.full_name ASC, FIELD(ds.day_of_week, 1,2,3,4,5,6,0)
")->fetchAll(PDO::FETCH_ASSOC);

$schedulesByDentist = [];
foreach ($allSchedules as $row) {
    $schedulesByDentist[(int)$row['dentist_id']][(int)$row['day_of_week']] = $row;
}

// Fetch appointments on $selectedDate grouped by dentist_id
$stmtDayAppts = $db->prepare("
    SELECT a.*, p.patient_code, p.first_name, p.last_name, p.contact_number
    FROM appointments a
    JOIN patients p ON a.patient_id = p.id
    WHERE a.appointment_date = ?
      AND a.status NOT IN ('Cancelled', 'Rejected')
    ORDER BY a.start_time ASC
");
$stmtDayAppts->execute([$selectedDate]);
$dayAppointments = $stmtDayAppts->fetchAll(PDO::FETCH_ASSOC);

$apptsByDentist = [];
foreach ($dayAppointments as $apt) {
    $apptsByDentist[(int)$apt['dentist_id']][] = $apt;
}

$pageTitle = 'Dentist Schedules & Availability';
$activeNav = 'schedules';
require_once __DIR__ . '/../shared/header.php';
?>

<!-- Sub-Navigation & Date Filter Bar -->
<div class="module-subnav">
    <div class="module-subnav-links">
        <a href="<?= $baseUrl ?>receptionist/schedules/schedules.php" class="module-subnav-tab active">
            <span class="material-symbols-outlined" style="font-size:18px;">calendar_clock</span>
            <span>Dentist Schedules (<?= count($dentists) ?> Doctors)</span>
        </a>
        <a href="<?= $baseUrl ?>receptionist/appointments/appointments.php" class="module-subnav-tab">
            <span class="material-symbols-outlined" style="font-size:18px;">event_available</span>
            <span>Manage Appointments</span>
        </a>
        <a href="<?= $baseUrl ?>receptionist/appointments/calendar.php?date=<?= urlencode($selectedDate) ?>" class="module-subnav-tab">
            <span class="material-symbols-outlined" style="font-size:18px;">calendar_month</span>
            <span>Appointment Calendar</span>
        </a>
    </div>

    <form method="GET" action="schedules.php" style="display:flex; align-items:center; gap:10px; flex-wrap:wrap; margin:0;">
        <label style="font-size:12px; font-weight:700; color:var(--text-secondary);">Check Date:</label>
        <input type="date" name="date" value="<?= htmlspecialchars($selectedDate) ?>" class="form-control" style="width:auto; padding:6px 10px; font-size:13px;" onchange="this.form.submit()">
        <select name="dentist_id" class="form-control" style="width:auto; padding:6px 10px; font-size:13px;" onchange="this.form.submit()">
            <option value="0">All Active Dentists</option>
            <?php foreach ($dentists as $d): ?>
                <option value="<?= (int)$d['id'] ?>" <?= ($selectedDentist === (int)$d['id']) ? 'selected' : '' ?>>
                    <?= htmlspecialchars($d['full_name']) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </form>
</div>

<!-- Selected Date Availability Overview -->
<div class="card" style="margin-bottom: 24px;">
    <div class="card-header" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;">
        <div>
            <h3 style="font-size:16px; font-weight:800; color:var(--text-primary); display:flex; align-items:center; gap:8px;">
                <span class="material-symbols-outlined" style="color:#7c3aed;">stethoscope</span>
                <span>Dentist Chair Availability for <?= date('l, F j, Y', strtotime($selectedDate)) ?></span>
            </h3>
            <p style="font-size:13px; color:var(--text-secondary); margin-top:2px;">
                Synchronized in real time with Admin Dentist Schedules and Dentist My Schedule.
            </p>
        </div>
        <a href="<?= $baseUrl ?>receptionist/appointments/appointments.php?action=new&date=<?= urlencode($selectedDate) ?>" class="btn btn-teal btn-sm">
            <span class="material-symbols-outlined" style="font-size:16px;">add</span>
            <span>Book Appointment on <?= date('M j', strtotime($selectedDate)) ?></span>
        </a>
    </div>

    <div class="card-body">
        <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(340px, 1fr)); gap:20px;">
            <?php foreach ($dentists as $doc):
                $docId = (int)$doc['id'];
                if ($selectedDentist > 0 && $selectedDentist !== $docId) continue;

                $todayShift = $schedulesByDentist[$docId][$selectedDow] ?? null;
                $isOnDuty   = $todayShift && (int)$todayShift['is_active'] === 1;
                $docAppts   = $apptsByDentist[$docId] ?? [];
                $waitingNow = count(array_filter($docAppts, function($a) { return $a['status'] === 'Checked-in'; }));
                $inChairNow = count(array_filter($docAppts, function($a) { return $a['status'] === 'In Progress'; }));
            ?>
            <div style="border:1px solid <?= $isOnDuty ? '#ddd6fe' : 'var(--border)' ?>; border-radius:12px; background:#ffffff; overflow:hidden; box-shadow:var(--shadow-sm);">
                <!-- Dentist Card Header -->
                <div style="padding:16px; background:<?= $isOnDuty ? 'linear-gradient(135deg, #f5f3ff 0%, #ede9fe 100%)' : '#f8fafc' ?>; border-bottom:1px solid var(--border); display:flex; justify-content:space-between; align-items:flex-start; gap:12px;">
                    <div style="display:flex; align-items:center; gap:12px;">
                        <div style="width:44px; height:44px; border-radius:10px; background:linear-gradient(135deg, #7c3aed 0%, #9333ea 100%); color:#ffffff; display:flex; align-items:center; justify-content:center; font-weight:800; font-size:15px;">
                            <?= htmlspecialchars(strtoupper(substr($doc['full_name'], 0, 2))) ?>
                        </div>
                        <div>
                            <div style="font-weight:800; font-size:15px; color:#4c1d95;">
                                <?= htmlspecialchars($doc['full_name']) ?>
                            </div>
                            <div style="font-size:12px; color:var(--text-secondary);">
                                <?= htmlspecialchars($doc['email']) ?>
                                <?php if (!empty($doc['contact_number'])): ?>
                                    • <?= htmlspecialchars($doc['contact_number']) ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <?php if ($isOnDuty): ?>
                        <span class="badge" style="background:#7c3aed; color:#ffffff; font-weight:700;">On Duty</span>
                    <?php else: ?>
                        <span class="badge badge-draft">Off Duty</span>
                    <?php endif; ?>
                </div>

                <!-- Shift Hours & Queue Summary -->
                <div style="padding:16px;">
                    <?php if ($isOnDuty): ?>
                        <div style="display:grid; grid-template-columns:repeat(3, 1fr); gap:10px; margin-bottom:14px; background:#faf5ff; padding:10px 12px; border-radius:8px; border:1px solid #e9d5ff;">
                            <div>
                                <div style="font-size:10px; font-weight:700; color:var(--text-muted); text-transform:uppercase;">Clinic Hours</div>
                                <div style="font-size:12px; font-weight:800; color:#6d28d9;">
                                    <?= date('g:i A', strtotime($todayShift['start_time'])) ?> - <?= date('g:i A', strtotime($todayShift['end_time'])) ?>
                                </div>
                            </div>
                            <div>
                                <div style="font-size:10px; font-weight:700; color:var(--text-muted); text-transform:uppercase;">Lunch Break</div>
                                <div style="font-size:12px; font-weight:700; color:var(--text-primary);">
                                    <?= !empty($todayShift['break_start']) ? (date('g:i A', strtotime($todayShift['break_start'])) . ' - ' . date('g:i A', strtotime($todayShift['break_end']))) : 'None' ?>
                                </div>
                            </div>
                            <div>
                                <div style="font-size:10px; font-weight:700; color:var(--text-muted); text-transform:uppercase;">Booked / Queue</div>
                                <div style="font-size:12px; font-weight:800; color:var(--text-primary);">
                                    <?= count($docAppts) ?> visits • <?= $waitingNow ?> waiting
                                </div>
                            </div>
                        </div>
                    <?php else: ?>
                        <div style="padding:12px; background:#f8fafc; border-radius:8px; font-size:12px; color:var(--text-muted); margin-bottom:14px; text-align:center;">
                            Doctor is marked Off-Duty on <?= date('l', strtotime($selectedDate)) ?>s.
                        </div>
                    <?php endif; ?>

                    <!-- Today's Booked Slots List for this Dentist -->
                    <div style="font-size:12px; font-weight:700; color:var(--text-secondary); margin-bottom:8px; display:flex; justify-content:space-between;">
                        <span>Scheduled Appointments (<?= count($docAppts) ?>)</span>
                        <?php if ($inChairNow > 0): ?>
                            <span style="color:#d97706; font-weight:800;">● Operatory Active</span>
                        <?php endif; ?>
                    </div>

                    <?php if (empty($docAppts)): ?>
                        <div style="padding:14px; border:1px dashed var(--border); border-radius:8px; text-align:center; font-size:12px; color:var(--text-muted); margin-bottom:12px;">
                            All time slots open on <?= date('M d, Y', strtotime($selectedDate)) ?>.
                        </div>
                    <?php else: ?>
                        <div style="display:flex; flex-direction:column; gap:6px; margin-bottom:12px; max-height:190px; overflow-y:auto;">
                            <?php foreach ($docAppts as $da): ?>
                                <div style="display:flex; justify-content:space-between; align-items:center; padding:8px 10px; background:#f8fafc; border-left:3px solid #7c3aed; border-radius:6px; font-size:12px;">
                                    <div>
                                        <span style="font-weight:800; color:#6d28d9;">
                                            <?= date('g:i A', strtotime($da['start_time'])) ?> - <?= date('g:i A', strtotime($da['end_time'])) ?>
                                        </span>
                                        <div style="font-weight:600; color:var(--text-primary);">
                                            <?= htmlspecialchars($da['first_name'] . ' ' . $da['last_name']) ?>
                                            <span style="color:var(--text-muted); font-size:11px;">(<?= htmlspecialchars($da['service_type']) ?>)</span>
                                        </div>
                                    </div>
                                    <span class="badge badge-checked-in" style="font-size:10px;"><?= htmlspecialchars($da['status']) ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <div style="display:flex; justify-content:space-between; gap:8px;">
                        <a href="<?= $baseUrl ?>receptionist/appointments/appointments.php?action=new&dentist_id=<?= $docId ?>&date=<?= urlencode($selectedDate) ?>" class="btn btn-teal btn-sm" style="flex:1; justify-content:center;">
                            <span class="material-symbols-outlined" style="font-size:15px;">calendar_add_on</span>
                            <span>Book with Dentist</span>
                        </a>
                        <a href="<?= $baseUrl ?>receptionist/appointments/calendar.php?view=week&dentist_id=<?= $docId ?>&date=<?= urlencode($selectedDate) ?>" class="btn btn-secondary btn-sm">
                            <span class="material-symbols-outlined" style="font-size:15px;">calendar_month</span>
                            <span>Week Calendar</span>
                        </a>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<!-- Weekly Master Schedule Table (Connected to Admin & Dentist) -->
<?php foreach ($dentists as $doc):
    $docId = (int)$doc['id'];
    if ($selectedDentist > 0 && $selectedDentist !== $docId) continue;
    $docWeek = $schedulesByDentist[$docId] ?? [];
?>
<div class="card" style="margin-bottom: 24px;">
    <div class="card-header" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;">
        <div style="display:flex; align-items:center; gap:10px;">
            <span class="material-symbols-outlined" style="color:#7c3aed;">calendar_clock</span>
            <div>
                <h3 style="font-size:15px; font-weight:800; color:#4c1d95; margin:0;">
                    Weekly Clinic Roster — <?= htmlspecialchars($doc['full_name']) ?>
                </h3>
                <span style="font-size:12px; color:var(--text-secondary);">
                    Changes made here synchronize immediately with Admin Dentist Schedules and the Dentist Portal.
                </span>
            </div>
        </div>
    </div>

    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Day of Week</th>
                    <th>Status</th>
                    <th>Shift Start</th>
                    <th>Shift End</th>
                    <th>Break Start</th>
                    <th>Break End</th>
                    <th>Slot Duration</th>
                    <th style="text-align:right;">Coordinate Shift</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($daysMap as $dow => $dayLabel):
                    $row = $docWeek[$dow] ?? null;
                    if (!$row) continue;
                    $active = (int)$row['is_active'] === 1;
                ?>
                <tr>
                    <td style="font-weight:700; color:<?= ($dow === $selectedDow) ? '#7c3aed' : 'var(--text-primary)' ?>;">
                        <?= htmlspecialchars($dayLabel) ?>
                        <?php if ($dow === $selectedDow): ?>
                            <span class="badge" style="background:#f3e8ff; color:#6d28d9; font-size:10px; margin-left:6px;">Selected Day</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($active): ?>
                            <span class="badge badge-success">Available</span>
                        <?php else: ?>
                            <span class="badge badge-draft">Off-Duty</span>
                        <?php endif; ?>
                    </td>
                    <td style="font-weight:600;"><?= $active ? date('h:i A', strtotime($row['start_time'])) : '—' ?></td>
                    <td style="font-weight:600;"><?= $active ? date('h:i A', strtotime($row['end_time'])) : '—' ?></td>
                    <td style="color:var(--text-secondary);"><?= ($active && !empty($row['break_start'])) ? date('h:i A', strtotime($row['break_start'])) : '—' ?></td>
                    <td style="color:var(--text-secondary);"><?= ($active && !empty($row['break_end'])) ? date('h:i A', strtotime($row['break_end'])) : '—' ?></td>
                    <td><span class="badge" style="background:#f5f3ff; color:#6d28d9;"><?= (int)($row['slot_duration_minutes'] ?? 60) ?> mins / patient</span></td>
                    <td style="text-align:right;">
                        <button type="button" class="btn btn-outline btn-sm"
                                onclick='openShiftEditModal(<?= json_encode($row) ?>, <?= json_encode($dayLabel) ?>, <?= json_encode($doc['full_name']) ?>)'>
                            <span class="material-symbols-outlined" style="font-size:15px;">edit</span>
                            <span>Adjust</span>
                        </button>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endforeach; ?>

<!-- Modal: Edit Dentist Weekly Shift -->
<div class="modal-overlay" id="editShiftModal">
    <div class="modal-box">
        <div class="modal-header">
            <h3 class="modal-title">Adjust Dentist Weekly Shift</h3>
            <button type="button" class="modal-close-btn" onclick="closeModal('editShiftModal')">
                <span class="material-symbols-outlined">close</span>
            </button>
        </div>
        <form method="POST" action="schedules.php?date=<?= urlencode($selectedDate) ?><?= $selectedDentist > 0 ? '&dentist_id=' . $selectedDentist : '' ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update_dentist_day">
            <input type="hidden" id="sched_id_input" name="schedule_id" value="">
            <input type="hidden" id="sched_dentist_input" name="dentist_id" value="">

            <div class="modal-body">
                <div style="background:#f5f3ff; border:1px solid #ddd6fe; padding:10px 14px; border-radius:8px; margin-bottom:14px; font-size:13px;">
                    <strong id="sched_doc_label" style="color:#6d28d9;"></strong> — <span id="sched_day_label" style="font-weight:700;"></span>
                </div>

                <div class="form-row">
                    <div class="form-group" style="flex:1;">
                        <label class="form-label">Duty Status</label>
                        <select id="sched_active_input" name="is_active" class="form-control">
                            <option value="1">Available (On-Duty)</option>
                            <option value="0">Off-Duty / Day Off</option>
                        </select>
                    </div>
                    <div class="form-group" style="flex:1;">
                        <label class="form-label">Slot Duration (Mins)</label>
                        <select id="sched_slot_input" name="slot_duration" class="form-control">
                            <option value="60" selected>60 mins / patient</option>
                        </select>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group" style="flex:1;">
                        <label class="form-label">Shift Start Time</label>
                        <input type="time" id="sched_start_input" name="start_time" class="form-control" required>
                    </div>
                    <div class="form-group" style="flex:1;">
                        <label class="form-label">Shift End Time</label>
                        <input type="time" id="sched_end_input" name="end_time" class="form-control" required>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group" style="flex:1;">
                        <label class="form-label">Lunch Break Start</label>
                        <input type="time" id="sched_bstart_input" name="break_start" class="form-control">
                    </div>
                    <div class="form-group" style="flex:1;">
                        <label class="form-label">Lunch Break End</label>
                        <input type="time" id="sched_bend_input" name="break_end" class="form-control">
                    </div>
                </div>
            </div>

            <div class="modal-footer" style="display:flex; justify-content:flex-end; gap:10px; padding:16px; border-top:1px solid var(--border);">
                <button type="button" class="btn btn-outline" onclick="closeModal('editShiftModal')">Cancel</button>
                <button type="submit" class="btn btn-teal">Save Schedule</button>
            </div>
        </form>
    </div>
</div>

<script>
function openShiftEditModal(row, dayLabel, docName) {
    document.getElementById('sched_id_input').value = row.id;
    document.getElementById('sched_dentist_input').value = row.dentist_id;
    document.getElementById('sched_doc_label').textContent = docName;
    document.getElementById('sched_day_label').textContent = dayLabel;
    document.getElementById('sched_active_input').value = row.is_active;
    document.getElementById('sched_slot_input').value = 60;
    document.getElementById('sched_start_input').value = (row.start_time || '09:00:00').substring(0, 5);
    document.getElementById('sched_end_input').value = (row.end_time || '17:00:00').substring(0, 5);
    document.getElementById('sched_bstart_input').value = (row.break_start || '12:00:00').substring(0, 5);
    document.getElementById('sched_bend_input').value = (row.break_end || '13:00:00').substring(0, 5);
    openModal('editShiftModal');
}
</script>

<?php require_once __DIR__ . '/../shared/footer.php'; ?>

