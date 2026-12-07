<?php
/**
 * Dentist Schedule Management Module
 */
$pageTitle = 'Dentist Schedules';
$activeNav = 'schedules';
$customCss = 'schedules.css?v=' . time();
$customJs = 'schedules.js?v=' . time();

require_once __DIR__ . '/../../../backend/config/session.php';
require_once __DIR__ . '/../../../backend/config/database.php';
requireAdminAuth();

$db = getDB();
$db->exec("UPDATE dentist_schedules SET slot_duration_minutes = 60 WHERE slot_duration_minutes != 60");

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    // 1. Create Dentist Schedule
    if ($action === 'create_schedule') {
        $dentistId = (int)($_POST['dentist_id'] ?? 0);
        $dayOfWeek = $_POST['day_of_week'] ?? 'Monday';
        $startTime = $_POST['start_time'] ?? '09:00:00';
        $endTime   = $_POST['end_time'] ?? '17:00:00';
        $duration  = (int)($_POST['slot_duration_minutes'] ?? 60);
        $breakStart = $_POST['break_start'] ?? '12:00:00';
        $breakEnd   = $_POST['break_end'] ?? '13:00:00';
        $isActive   = isset($_POST['is_active']) ? 1 : 0;

        if (!$dentistId) {
            set_flash('error', 'Please select a valid dentist.');
        } else {
            // Check if day already defined
            $chk = $db->prepare("SELECT id FROM dentist_schedules WHERE dentist_id = ? AND day_of_week = ?");
            $chk->execute([$dentistId, $dayOfWeek]);
            if ($chk->fetch()) {
                set_flash('error', "A schedule for {$dayOfWeek} already exists for this dentist. Please edit the existing entry.");
            } else {
                $stmt = $db->prepare("
                    INSERT INTO dentist_schedules (dentist_id, day_of_week, start_time, end_time, slot_duration_minutes, break_start, break_end, is_active)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([$dentistId, $dayOfWeek, $startTime, $endTime, $duration, $breakStart, $breakEnd, $isActive]);
                $newId = $db->lastInsertId();

                log_activity('SCHEDULE_CREATE', 'dentist_schedules', $newId, "Created schedule for Dentist ID {$dentistId} on {$dayOfWeek}");
                set_flash('success', "Working schedule for {$dayOfWeek} created successfully.");
                header("Location: schedules.php");
                exit;
            }
        }
    }

    // 2. Update Dentist Schedule
    elseif ($action === 'update_schedule') {
        $schedId    = (int)($_POST['schedule_id'] ?? 0);
        $dentistId  = (int)($_POST['dentist_id'] ?? 0);
        $dayOfWeek  = $_POST['day_of_week'] ?? 'Monday';
        $startTime  = $_POST['start_time'] ?? '09:00:00';
        $endTime    = $_POST['end_time'] ?? '17:00:00';
        $duration   = (int)($_POST['slot_duration_minutes'] ?? 60);
        $breakStart = $_POST['break_start'] ?? '12:00:00';
        $breakEnd   = $_POST['break_end'] ?? '13:00:00';
        $isActive   = (int)($_POST['is_active'] ?? 1);

        $stmt = $db->prepare("
            UPDATE dentist_schedules
            SET dentist_id = ?, day_of_week = ?, start_time = ?, end_time = ?, slot_duration_minutes = ?, break_start = ?, break_end = ?, is_active = ?
            WHERE id = ?
        ");
        $stmt->execute([$dentistId, $dayOfWeek, $startTime, $endTime, $duration, $breakStart, $breakEnd, $isActive, $schedId]);

        log_activity('SCHEDULE_UPDATE', 'dentist_schedules', $schedId, "Updated schedule for Dentist ID {$dentistId} ({$dayOfWeek})");
        set_flash('success', "Schedule for {$dayOfWeek} updated successfully.");
        header("Location: schedules.php");
        exit;
    }

    // 3. Delete Schedule (moves to Archived)
    elseif ($action === 'delete_schedule') {
        $schedId = (int)($_POST['schedule_id'] ?? 0);
        $stmt = $db->prepare("UPDATE dentist_schedules SET is_archived = 1 WHERE id = ?");
        $stmt->execute([$schedId]);

        log_activity('SCHEDULE_ARCHIVE', 'dentist_schedules', $schedId, "Archived schedule entry ID {$schedId}");
        set_flash('success', 'Dentist schedule moved to Archived.');
        header("Location: schedules.php");
        exit;
    }

    // 4. Restore Archived Schedule
    elseif ($action === 'restore_schedule') {
        $schedId = (int)($_POST['schedule_id'] ?? 0);
        $stmt = $db->prepare("UPDATE dentist_schedules SET is_archived = 0 WHERE id = ?");
        $stmt->execute([$schedId]);

        log_activity('SCHEDULE_RESTORE', 'dentist_schedules', $schedId, "Restored schedule entry ID {$schedId}");
        set_flash('success', 'Dentist schedule restored.');
        header("Location: schedules.php?view=archived");
        exit;
    }
}

require_once __DIR__ . '/../shared/header.php';

// Fetch Dentists
$dentists = $db->query("SELECT id, full_name, email FROM users WHERE role = 'Dentist' AND status = 'Active'")->fetchAll();

// Fetch Schedules with Dentist details and connected appointment/record counts
$stmt = $db->query("
    SELECT s.*, u.full_name AS dentist_name, u.email AS dentist_email,
           (SELECT COUNT(*) FROM appointments a WHERE a.dentist_id = s.dentist_id AND a.status NOT IN ('Cancelled', 'Rejected')) AS dentist_appt_count,
           (SELECT COUNT(*) FROM dental_records r WHERE r.dentist_id = s.dentist_id) AS dentist_record_count
    FROM dentist_schedules s
    JOIN users u ON s.dentist_id = u.id
    ORDER BY u.full_name ASC, 
             FIELD(s.day_of_week, 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday') ASC
");
$allSchedules = $stmt->fetchAll();
$schedView = (isset($_GET['view']) && $_GET['view'] === 'archived') ? 'archived' : 'active';
$activeSchedCount = 0;
$archivedSchedCount = 0;
$schedules = [];
foreach ($allSchedules as $sc) {
    $isArch = !empty($sc['is_archived']);
    if ($isArch) {
        $archivedSchedCount++;
        if ($schedView === 'archived') $schedules[] = $sc;
    } else {
        $activeSchedCount++;
        if ($schedView !== 'archived') $schedules[] = $sc;
    }
}
?>

<!-- Schedules Header & Action -->
<div class="card">
    <div class="card-header" style="flex-wrap:wrap; gap:12px;">
        <div style="display:flex; align-items:center; gap:14px; flex-wrap:wrap;">
            <h2 class="card-title">
                <span class="material-symbols-outlined" style="color:var(--primary);">schedule</span>
                <span>Dentist Schedules</span>
            </h2>
            <div style="display:inline-flex; gap:6px;">
                <a href="schedules.php" class="btn btn-sm <?= $schedView !== 'archived' ? 'btn-primary' : 'btn-outline' ?>">
                    Active (<?= $activeSchedCount ?>)
                </a>
                <a href="schedules.php?view=archived" class="btn btn-sm <?= $schedView === 'archived' ? 'btn-primary' : 'btn-outline' ?>">
                    Archived (<?= $archivedSchedCount ?>)
                </a>
            </div>
        </div>
        <button type="button" class="btn btn-primary" onclick="openModal('addScheduleModal')">
            <span class="material-symbols-outlined">add_alarm</span>
            <span>Add Schedule</span>
        </button>
    </div>

    <!-- Filter by Dentist -->
    <div class="filter-bar">
        <div style="min-width:240px;">
            <select id="scheduleDentistFilter" class="form-select">
                <option value="">All Clinicians / Dentists</option>
                <?php foreach ($dentists as $d): ?>
                    <option value="<?= $d['id'] ?>"><?= htmlspecialchars($d['full_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>

    <!-- Schedules Grid -->
    <div class="schedule-card-grid">
        <?php if (empty($schedules)): ?>
            <div style="grid-column: 1 / -1; text-align:center; padding:40px; color:var(--text-muted); background:#f8fafc; border-radius:var(--radius-md);">
                No dentist schedule configurations found. Click "Configure Schedule" to add practice hours.
            </div>
        <?php else: ?>
            <?php foreach ($schedules as $sched): ?>
                <div class="dentist-schedule-card" data-dentist-id="<?= $sched['dentist_id'] ?>">
                    <div>
                        <div class="schedule-header">
                            <div class="schedule-dentist-avatar">
                                <?= strtoupper(substr($sched['dentist_name'], 0, 1)) ?>
                            </div>
                            <div style="flex:1;">
                                <div style="font-weight:700;color:var(--primary);font-size:14px;">
                                    <?= htmlspecialchars($sched['dentist_name']) ?>
                                </div>
                                <div style="display:flex;align-items:center;gap:6px;margin-top:2px;">
                                    <span class="schedule-day-badge"><?= htmlspecialchars($sched['day_of_week']) ?></span>
                                    <?php if ($sched['is_active']): ?>
                                        <span class="badge badge-active" style="padding:2px 6px;font-size:9px;">Active</span>
                                    <?php else: ?>
                                        <span class="badge badge-inactive" style="padding:2px 6px;font-size:9px;">Off Duty</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                        <div class="schedule-timing-box">
                            <div class="timing-row">
                                <span class="timing-label">Clinic Hours:</span>
                                <span class="timing-val">
                                    <?= date('g:i A', strtotime($sched['start_time'])) ?> - <?= date('g:i A', strtotime($sched['end_time'])) ?>
                                </span>
                            </div>
                            <div class="timing-row">
                                <span class="timing-label">Lunch / Break:</span>
                                <span class="timing-val">
                                    <?= date('g:i A', strtotime($sched['break_start'])) ?> - <?= date('g:i A', strtotime($sched['break_end'])) ?>
                                </span>
                            </div>
                            <div class="timing-row">
                                <span class="timing-label">Slot Duration:</span>
                                <span class="timing-val">60 mins / patient</span>
                            </div>
                            <div class="timing-row">
                                <span class="timing-label">Connected Load:</span>
                                <span class="timing-val">
                                    <a href="../appointments/appointments.php?dentist_id=<?= (int)$sched['dentist_id'] ?>" style="color:var(--primary);text-decoration:none;">
                                        <?= (int)$sched['dentist_appt_count'] ?> visits
                                    </a>
                                    &bull;
                                    <a href="../dental_records/dental_records.php?dentist_id=<?= (int)$sched['dentist_id'] ?>" style="color:var(--primary);text-decoration:none;">
                                        <?= (int)$sched['dentist_record_count'] ?> records
                                    </a>
                                </span>
                            </div>
                        </div>
                    </div>

                    <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;border-top:1px solid var(--border);padding-top:12px;">
                        <a href="../appointments/appointments.php?action=new&dentist_id=<?= (int)$sched['dentist_id'] ?>"
                           class="btn btn-outline btn-sm"
                           title="Book appointment with this dentist">
                            <span class="material-symbols-outlined" style="font-size:16px;">event_available</span>
                            <span>Book</span>
                        </a>
                        <div style="display:flex;gap:8px;">
                        <?php if ($schedView === 'archived'): ?>
                            <form method="POST" action="schedules.php" style="display:inline;">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="restore_schedule">
                                <input type="hidden" name="schedule_id" value="<?= $sched['id'] ?>">
                                <button type="submit" class="btn btn-outline btn-sm action-btn-restore" title="Restore Schedule">
                                    <span class="material-symbols-outlined" style="font-size:16px;">restore_from_trash</span>
                                    <span>Restore</span>
                                </button>
                            </form>
                        <?php else: ?>
                            <button type="button" 
                                    class="btn btn-outline btn-sm" 
                                    title="Edit Schedule"
                                    onclick="openEditScheduleModal(<?= htmlspecialchars(json_encode($sched)) ?>)">
                                <span class="material-symbols-outlined" style="font-size:16px;">edit</span>
                                <span>Edit</span>
                            </button>

                            <form method="POST" action="schedules.php" style="display:inline;" onsubmit="return confirm('Move schedule for <?= htmlspecialchars(addslashes($sched['day_of_week'])) ?> to Archived?');">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="delete_schedule">
                                <input type="hidden" name="schedule_id" value="<?= $sched['id'] ?>">
                                <button type="submit" class="btn btn-outline btn-sm action-btn-danger" title="Move Schedule to Archived">
                                    <span class="material-symbols-outlined" style="font-size:16px;">delete</span>
                                </button>
                            </form>
                        <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<!-- MODAL 1: ADD SCHEDULE -->
<div class="modal-overlay" id="addScheduleModal">
    <div class="modal-box modal-lg">
        <div class="modal-header">
            <h3 class="modal-title">Configure Dentist Practice Hours</h3>
            <button type="button" class="modal-close-btn" onclick="closeModal('addScheduleModal')">
                <span class="material-symbols-outlined">close</span>
            </button>
        </div>
        <form method="POST" action="schedules.php" onsubmit="return validateScheduleForm(this);">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create_schedule">
            <div class="modal-body">
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Dentist / Clinician *</label>
                        <select name="dentist_id" class="form-select" required>
                            <option value="">-- Choose Dentist --</option>
                            <?php foreach ($dentists as $d): ?>
                                <option value="<?= $d['id'] ?>"><?= htmlspecialchars($d['full_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Day of Week *</label>
                        <select name="day_of_week" class="form-select" required>
                            <option value="Monday">Monday</option>
                            <option value="Tuesday">Tuesday</option>
                            <option value="Wednesday">Wednesday</option>
                            <option value="Thursday">Thursday</option>
                            <option value="Friday">Friday</option>
                            <option value="Saturday">Saturday</option>
                            <option value="Sunday">Sunday</option>
                        </select>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Practice Start Time *</label>
                        <input type="time" name="start_time" class="form-control" value="09:00" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Practice End Time *</label>
                        <input type="time" name="end_time" class="form-control" value="17:00" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Slot Duration (Mins) *</label>
                        <select name="slot_duration_minutes" class="form-select" required>
                            <option value="60" selected>60 mins / patient</option>
                        </select>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Lunch Break Start</label>
                        <input type="time" name="break_start" class="form-control" value="12:00">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Lunch Break End</label>
                        <input type="time" name="break_end" class="form-control" value="13:00">
                    </div>
                </div>

                <div class="form-group" style="margin-top:10px;">
                    <label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-size:14px;">
                        <input type="checkbox" name="is_active" value="1" checked style="width:18px;height:18px;">
                        <span>Active Working Day (Open for Booking)</span>
                    </label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('addScheduleModal')">Cancel</button>
                <button type="submit" class="btn btn-teal">
                    <span class="material-symbols-outlined">save</span>
                    <span>Save Working Hours</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL 2: EDIT SCHEDULE -->
<div class="modal-overlay" id="editScheduleModal">
    <div class="modal-box modal-lg">
        <div class="modal-header">
            <h3 class="modal-title">Edit Dentist Working Hours</h3>
            <button type="button" class="modal-close-btn" onclick="closeModal('editScheduleModal')">
                <span class="material-symbols-outlined">close</span>
            </button>
        </div>
        <form method="POST" action="schedules.php" onsubmit="return validateScheduleForm(this);">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update_schedule">
            <input type="hidden" name="schedule_id" id="edit_sched_id">
            <div class="modal-body">
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Dentist *</label>
                        <select name="dentist_id" id="edit_sched_dentist_id" class="form-select" required>
                            <?php foreach ($dentists as $d): ?>
                                <option value="<?= $d['id'] ?>"><?= htmlspecialchars($d['full_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Day of Week *</label>
                        <select name="day_of_week" id="edit_sched_day" class="form-select" required>
                            <option value="Monday">Monday</option>
                            <option value="Tuesday">Tuesday</option>
                            <option value="Wednesday">Wednesday</option>
                            <option value="Thursday">Thursday</option>
                            <option value="Friday">Friday</option>
                            <option value="Saturday">Saturday</option>
                            <option value="Sunday">Sunday</option>
                        </select>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Start Time *</label>
                        <input type="time" name="start_time" id="edit_sched_start" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">End Time *</label>
                        <input type="time" name="end_time" id="edit_sched_end" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Slot Duration *</label>
                        <select name="slot_duration_minutes" id="edit_sched_duration" class="form-select" required>
                            <option value="60" selected>60 mins / patient</option>
                        </select>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Break Start</label>
                        <input type="time" name="break_start" id="edit_sched_break_start" class="form-control">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Break End</label>
                        <input type="time" name="break_end" id="edit_sched_break_end" class="form-control">
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label">Status *</label>
                    <select name="is_active" id="edit_sched_active" class="form-select">
                        <option value="1">Active Working Day</option>
                        <option value="0">Off Duty / Inactive</option>
                    </select>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('editScheduleModal')">Cancel</button>
                <button type="submit" class="btn btn-primary">
                    <span class="material-symbols-outlined">save</span>
                    <span>Update Schedule</span>
                </button>
            </div>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../shared/footer.php'; ?>
