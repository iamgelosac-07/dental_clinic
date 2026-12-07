<?php
/**
 * Receptionist Module: Notifications & Front Desk Alerts
 * Location: dental_clinic/frontend/receptionist/notifications/notifications.php
 * Connected to Admin, Dentist, & Patient Notifications (notifications, appointments, dental_records)
 */
require_once __DIR__ . '/../../../backend/config/session.php';
require_once __DIR__ . '/../../../backend/config/database.php';
require_once __DIR__ . '/../../../backend/config/notifications.php';
requireReceptionistAuth();

$db = getDB();
$receptionistId = get_auth_user_id();

if (function_exists('process_due_reminders')) {
    process_due_reminders();
}

// Handle POST Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'approve_pending_appointment') {
        $apptId = (int)($_POST['appointment_id'] ?? 0);
        $stmt = $db->prepare("SELECT * FROM appointments WHERE id = ?");
        $stmt->execute([$apptId]);
        $apt = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($apt) {
            $db->beginTransaction();
            $db->prepare("UPDATE appointments SET status = 'Confirmed', updated_at = NOW() WHERE id = ?")->execute([$apptId]);
            $db->prepare("INSERT INTO appointment_history (appointment_id, previous_status, new_status, changed_by, change_reason) VALUES (?, ?, 'Confirmed', ?, 'Approved by Front Desk from Notifications')")
               ->execute([$apptId, $apt['status'], $receptionistId]);

            if (!empty($apt['dentist_id'])) {
                $db->prepare("INSERT IGNORE INTO patient_assignments (patient_id, dentist_id, assigned_by, assignment_date, notes, status) VALUES (?, ?, ?, CURDATE(), 'Assigned upon appointment confirmation', 'Active')")
                   ->execute([(int)$apt['patient_id'], (int)$apt['dentist_id'], $receptionistId]);
                $db->prepare("INSERT INTO notifications (user_id, patient_id, appointment_id, notification_type, title, message) VALUES (?, ?, ?, 'Approval', ?, ?)")
                   ->execute([
                       (int)$apt['dentist_id'],
                       (int)$apt['patient_id'],
                       $apptId,
                       "Appointment Confirmed ({$apt['appointment_code']})",
                       "Front Desk confirmed {$apt['service_type']} on " . date('M d, Y', strtotime($apt['appointment_date'])) . " at " . date('g:i A', strtotime($apt['start_time'])) . "."
                   ]);
            }
            $db->commit();

            if (function_exists('send_patient_notification')) {
                send_patient_notification(
                    (int)$apt['patient_id'],
                    $apptId,
                    'Approval',
                    "Appointment Confirmed ({$apt['appointment_code']})",
                    "Your appointment for {$apt['service_type']} on " . date('M d, Y', strtotime($apt['appointment_date'])) . " at " . date('g:i A', strtotime($apt['start_time'])) . " has been confirmed by the Front Desk."
                );
            }

            log_activity('APPROVE_APPOINTMENT', 'appointments', $apptId, "Front Desk approved appointment {$apt['appointment_code']}");
            set_flash('success', "Appointment {$apt['appointment_code']} confirmed. Patient & Dentist notified.");
        }
        header("Location: notifications.php");
        exit;
    }

    if ($action === 'mark_read') {
        $notifId = (int)($_POST['notification_id'] ?? 0);
        $db->prepare("UPDATE notifications SET read_at = NOW() WHERE id = ?")->execute([$notifId]);
        header("Location: notifications.php");
        exit;
    }

    if ($action === 'mark_all_read') {
        $db->prepare("UPDATE notifications SET read_at = NOW() WHERE (user_id = ? OR user_id IS NULL) AND read_at IS NULL")->execute([$receptionistId]);
        set_flash('success', 'All front-desk notifications marked as read.');
        header("Location: notifications.php");
        exit;
    }

    if ($action === 'send_custom_notification') {
        $patientId = (int)($_POST['patient_id'] ?? 0);
        $dentistId = (int)($_POST['dentist_id'] ?? 0);
        $title     = trim($_POST['title'] ?? '');
        $message   = trim($_POST['message'] ?? '');
        $type      = in_array($_POST['type'] ?? 'Reminder', ['Reminder', 'Approval', 'Reschedule', 'System']) ? $_POST['type'] : 'Reminder';

        if (!empty($title) && !empty($message)) {
            if ($patientId > 0 && function_exists('send_patient_notification')) {
                send_patient_notification($patientId, null, $type, $title, $message);
            }
            if ($dentistId > 0) {
                $db->prepare("INSERT INTO notifications (user_id, patient_id, notification_type, title, message) VALUES (?, ?, ?, ?, ?)")
                   ->execute([$dentistId, $patientId ?: null, $type, $title, $message]);
            }
            if ($patientId === 0 && $dentistId === 0) {
                $db->prepare("INSERT INTO notifications (user_id, notification_type, title, message) VALUES (?, ?, ?, ?)")
                   ->execute([$receptionistId, $type, $title, $message]);
            }
            log_activity('SEND_NOTIFICATION', 'notifications', $patientId ?: $dentistId, "Front Desk sent notification: {$title}");
            set_flash('success', 'Notification dispatched successfully.');
        } else {
            set_flash('error', 'Notification title and message are required.');
        }
        header("Location: notifications.php");
        exit;
    }
}

// 1. Pending Appointment Requests awaiting Front Desk Confirmation
$pendingAppts = $db->query("
    SELECT a.*, p.patient_code, p.first_name, p.last_name, p.contact_number,
           u.full_name AS dentist_name
    FROM appointments a
    JOIN patients p ON a.patient_id = p.id
    JOIN users u ON a.dentist_id = u.id
    WHERE a.status = 'Pending'
    ORDER BY a.appointment_date ASC, a.start_time ASC
")->fetchAll(PDO::FETCH_ASSOC);

// 2. Upcoming Follow-Up Recalls (Next 14 Days) from Dentist Clinical Records
$upcomingRecalls = $db->query("
    SELECT dr.id, dr.record_code, dr.patient_id, dr.dentist_id, dr.treatment_rendered, dr.follow_up_date,
           p.patient_code, p.first_name, p.last_name, p.contact_number,
           u.full_name AS dentist_name
    FROM dental_records dr
    JOIN patients p ON dr.patient_id = p.id
    JOIN users u ON dr.dentist_id = u.id
    WHERE dr.follow_up_date IS NOT NULL
      AND dr.follow_up_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 14 DAY)
    ORDER BY dr.follow_up_date ASC
    LIMIT 10
")->fetchAll(PDO::FETCH_ASSOC);

// 3. Notifications Feed (Front Desk + Clinic Broadcasts + Recent Patient Reminders)
$stmtNotifs = $db->prepare("
    SELECT n.*, n.notification_type AS type, (n.read_at IS NOT NULL) AS is_read,
           p.first_name, p.last_name, p.patient_code,
           u.full_name AS recipient_user_name, u.role AS recipient_role
    FROM notifications n
    LEFT JOIN patients p ON n.patient_id = p.id
    LEFT JOIN users u ON n.user_id = u.id
    ORDER BY (n.read_at IS NULL) DESC, n.created_at DESC
    LIMIT 50
");
$stmtNotifs->execute();
$notificationsList = $stmtNotifs->fetchAll(PDO::FETCH_ASSOC);

$unreadCount = count(array_filter($notificationsList, function($n) { return (int)$n['is_read'] === 0; }));

// Dropdowns for Dispatch Modal
$patientsDropdown = $db->query("SELECT id, patient_code, first_name, last_name FROM patients WHERE is_archived = 0 ORDER BY last_name ASC")->fetchAll(PDO::FETCH_ASSOC);
$dentistsDropdown = $db->query("SELECT id, full_name FROM users WHERE role = 'Dentist' AND status = 'Active' ORDER BY full_name ASC")->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = 'Notifications & Front Desk Alerts';
$activeNav = 'notifications';
require_once __DIR__ . '/../shared/header.php';
?>

<!-- Sub-Navigation Bar -->
<div class="module-subnav">
    <div class="module-subnav-links">
        <a href="<?= $baseUrl ?>receptionist/notifications/notifications.php" class="module-subnav-tab active">
            <span class="material-symbols-outlined" style="font-size:18px;">notifications</span>
            <span>Notifications &amp; Alerts</span>
        </a>
        <a href="<?= $baseUrl ?>receptionist/appointments/appointments.php?status=Pending" class="module-subnav-tab">
            <span class="material-symbols-outlined" style="font-size:18px;">pending_actions</span>
            <span>Pending Requests (<?= count($pendingAppts) ?>)</span>
        </a>
        <a href="<?= $baseUrl ?>receptionist/records/records.php?recall=upcoming" class="module-subnav-tab">
            <span class="material-symbols-outlined" style="font-size:18px;">event_repeat</span>
            <span>Follow-Up Recalls (<?= count($upcomingRecalls) ?>)</span>
        </a>
    </div>

    <div style="display:flex; gap:8px;">
        <button type="button" class="btn btn-teal btn-sm" onclick="openModal('sendNotifModal')">
            <span class="material-symbols-outlined" style="font-size:16px;">send</span>
            <span>Send Patient / Dentist Alert</span>
        </button>
        <?php if ($unreadCount > 0): ?>
            <form method="POST" action="notifications.php" style="margin:0;">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="mark_all_read">
                <button type="submit" class="btn btn-secondary btn-sm">
                    <span class="material-symbols-outlined" style="font-size:16px;">done_all</span>
                    <span>Mark All Read</span>
                </button>
            </form>
        <?php endif; ?>
    </div>
</div>

<!-- Top Operational Alert Cards -->
<div style="display:grid; grid-template-columns: 1fr 1fr; gap:20px; margin-bottom:24px;">

    <!-- Left: Pending Appointment Approvals -->
    <div class="card">
        <div class="card-header" style="display:flex; justify-content:space-between; align-items:center;">
            <div style="display:flex; align-items:center; gap:8px;">
                <span class="material-symbols-outlined" style="color:#7c3aed;">pending_actions</span>
                <h3 style="font-size:15px; font-weight:800; color:#7c3aed; margin:0;">Pending Appointment Requests (<?= count($pendingAppts) ?>)</h3>
            </div>
            <a href="<?= $baseUrl ?>receptionist/appointments/appointments.php?status=Pending" style="font-size:12px; font-weight:700; color:#7c3aed;">View All</a>
        </div>
        <div class="card-body" style="padding:12px 16px;">
            <?php if (empty($pendingAppts)): ?>
                <div style="padding:20px; text-align:center; color:var(--text-muted); font-size:13px;">
                    All appointment requests have been triaged.
                </div>
            <?php else: ?>
                <div style="display:flex; flex-direction:column; gap:10px;">
                    <?php foreach ($pendingAppts as $pa): ?>
                    <div style="display:flex; justify-content:space-between; align-items:center; gap:12px; padding:10px 12px; background:#f5f3ff; border:1px solid #ddd6fe; border-left:4px solid #7c3aed; border-radius:8px;">
                        <div>
                            <div style="font-weight:800; font-size:13px; color:var(--text-primary);">
                                <?= htmlspecialchars($pa['first_name'] . ' ' . $pa['last_name']) ?>
                                <span style="font-family:monospace; color:#7c3aed; font-size:11px;">(<?= htmlspecialchars($pa['appointment_code']) ?>)</span>
                            </div>
                            <div style="font-size:12px; color:var(--text-secondary);">
                                <?= htmlspecialchars($pa['service_type']) ?> • <?= htmlspecialchars($pa['dentist_name']) ?>
                            </div>
                            <div style="font-size:11px; font-weight:700; color:#6d28d9; margin-top:2px;">
                                <?= date('M d, Y', strtotime($pa['appointment_date'])) ?> at <?= date('g:i A', strtotime($pa['start_time'])) ?>
                            </div>
                        </div>
                        <form method="POST" action="notifications.php" style="margin:0;">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="approve_pending_appointment">
                            <input type="hidden" name="appointment_id" value="<?= (int)$pa['id'] ?>">
                            <button type="submit" class="btn btn-teal btn-sm" title="Confirm & Notify Patient + Dentist">
                                <span class="material-symbols-outlined" style="font-size:15px;">check_circle</span>
                                <span>Approve</span>
                            </button>
                        </form>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Right: Dentist Follow-Up Recall Alerts -->
    <div class="card">
        <div class="card-header" style="display:flex; justify-content:space-between; align-items:center;">
            <div style="display:flex; align-items:center; gap:8px;">
                <span class="material-symbols-outlined" style="color:#7c3aed;">event_repeat</span>
                <h3 style="font-size:15px; font-weight:800; margin:0;">Dentist Follow-Up Recalls Due (<?= count($upcomingRecalls) ?>)</h3>
            </div>
            <a href="<?= $baseUrl ?>receptionist/records/records.php?recall=upcoming" style="font-size:12px; font-weight:700; color:#7c3aed;">Open Records</a>
        </div>
        <div class="card-body" style="padding:12px 16px;">
            <?php if (empty($upcomingRecalls)): ?>
                <div style="padding:20px; text-align:center; color:var(--text-muted); font-size:13px;">
                    No patient follow-up recalls due in the next 14 days.
                </div>
            <?php else: ?>
                <div style="display:flex; flex-direction:column; gap:10px;">
                    <?php foreach ($upcomingRecalls as $rc): ?>
                    <div style="display:flex; justify-content:space-between; align-items:center; gap:12px; padding:10px 12px; background:#f5f3ff; border:1px solid #ddd6fe; border-left:4px solid #7c3aed; border-radius:8px;">
                        <div>
                            <div style="font-weight:800; font-size:13px; color:#4c1d95;">
                                <?= htmlspecialchars($rc['first_name'] . ' ' . $rc['last_name']) ?>
                                <span style="font-size:11px; color:var(--text-muted);">(<?= htmlspecialchars($rc['contact_number']) ?>)</span>
                            </div>
                            <div style="font-size:12px; color:var(--text-secondary);">
                                Follow-up for: <?= htmlspecialchars($rc['treatment_rendered']) ?> • <?= htmlspecialchars($rc['dentist_name']) ?>
                            </div>
                            <div style="font-size:11px; font-weight:700; color:#6d28d9; margin-top:2px;">
                                Target Recall Date: <?= date('M d, Y', strtotime($rc['follow_up_date'])) ?>
                            </div>
                        </div>
                        <a href="<?= $baseUrl ?>receptionist/appointments/appointments.php?action=new&patient_id=<?= (int)$rc['patient_id'] ?>&dentist_id=<?= (int)$rc['dentist_id'] ?>&date=<?= urlencode($rc['follow_up_date']) ?>"
                           class="btn btn-teal btn-sm">
                            <span class="material-symbols-outlined" style="font-size:15px;">calendar_add_on</span>
                            <span>Book</span>
                        </a>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

</div>

<!-- System & Clinic Notifications Feed -->
<div class="card">
    <div class="card-header" style="display:flex; justify-content:space-between; align-items:center;">
        <div style="display:flex; align-items:center; gap:8px;">
            <span class="material-symbols-outlined" style="color:#7c3aed;">notifications_active</span>
            <h3 style="font-size:16px; font-weight:800; margin:0;">Clinic Notification &amp; Reminder Log (<?= count($notificationsList) ?>)</h3>
        </div>
        <span class="badge" style="background:#f3e8ff; color:#6d28d9; font-weight:700;">
            <?= $unreadCount ?> Unread
        </span>
    </div>

    <div class="card-body" style="padding:0;">
        <?php if (empty($notificationsList)): ?>
            <div style="padding:48px 20px; text-align:center; color:var(--text-muted);">
                <span class="material-symbols-outlined" style="font-size:46px; opacity:0.4;">notifications_off</span>
                <p style="margin-top:10px; font-size:14px;">No notifications logged yet.</p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Timestamp</th>
                            <th>Type</th>
                            <th>Recipient</th>
                            <th>Notification Title &amp; Message</th>
                            <th>Status</th>
                            <th style="text-align:right;">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($notificationsList as $n):
                            $isUnread = (int)$n['is_read'] === 0;
                        ?>
                        <tr style="<?= $isUnread ? 'background:#faf5ff;' : '' ?>">
                            <td style="font-size:12px; white-space:nowrap; color:var(--text-secondary);">
                                <div style="font-weight:700; color:var(--text-primary);"><?= date('M d, Y', strtotime($n['created_at'])) ?></div>
                                <span><?= date('g:i A', strtotime($n['created_at'])) ?></span>
                            </td>
                            <td>
                                <span class="badge badge-checked-in"><?= htmlspecialchars($n['type']) ?></span>
                            </td>
                            <td style="font-size:12px;">
                                <?php if (!empty($n['first_name'])): ?>
                                    <div style="font-weight:700; color:var(--text-primary);">
                                        Patient: <?= htmlspecialchars($n['first_name'] . ' ' . $n['last_name']) ?>
                                    </div>
                                    <span style="font-size:11px; color:var(--text-muted); font-family:monospace;"><?= htmlspecialchars($n['patient_code']) ?></span>
                                <?php elseif (!empty($n['recipient_user_name'])): ?>
                                    <div style="font-weight:700; color:#6d28d9;">
                                        <?= htmlspecialchars($n['recipient_user_name']) ?>
                                    </div>
                                    <span style="font-size:11px; color:var(--text-muted);"><?= htmlspecialchars($n['recipient_role']) ?></span>
                                <?php else: ?>
                                    <span style="color:var(--text-muted);">Clinic Staff</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div style="font-weight:800; font-size:13px; color:var(--text-primary);">
                                    <?= htmlspecialchars($n['title']) ?>
                                </div>
                                <div style="font-size:12px; color:var(--text-secondary); margin-top:2px;">
                                    <?= htmlspecialchars($n['message']) ?>
                                </div>
                            </td>
                            <td>
                                <?php if ($isUnread): ?>
                                    <span class="badge" style="background:#7c3aed; color:#ffffff; font-weight:700;">Unread</span>
                                <?php else: ?>
                                    <span class="badge badge-draft">Read</span>
                                <?php endif; ?>
                            </td>
                            <td style="text-align:right;">
                                <?php if ($isUnread): ?>
                                    <form method="POST" action="notifications.php" style="display:inline; margin:0;">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="mark_read">
                                        <input type="hidden" name="notification_id" value="<?= (int)$n['id'] ?>">
                                        <button type="submit" class="btn btn-outline btn-sm">Mark Read</button>
                                    </form>
                                <?php else: ?>
                                    <span style="font-size:11px; color:var(--text-muted);">—</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Modal: Send Custom Patient / Dentist Alert -->
<div class="modal-overlay" id="sendNotifModal">
    <div class="modal-box">
        <div class="modal-header">
            <h3 class="modal-title">Send Patient Reminder / Dentist Alert</h3>
            <button type="button" class="modal-close-btn" onclick="closeModal('sendNotifModal')">
                <span class="material-symbols-outlined">close</span>
            </button>
        </div>
        <form method="POST" action="notifications.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="send_custom_notification">
            <div class="modal-body">
                <div class="form-row">
                    <div class="form-group" style="flex:1;">
                        <label class="form-label">Notify Patient (Optional)</label>
                        <select name="patient_id" class="form-control">
                            <option value="0">-- None --</option>
                            <?php foreach ($patientsDropdown as $pt): ?>
                                <option value="<?= (int)$pt['id'] ?>">
                                    <?= htmlspecialchars($pt['last_name'] . ', ' . $pt['first_name'] . ' (' . $pt['patient_code'] . ')') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group" style="flex:1;">
                        <label class="form-label">Notify Dentist (Optional)</label>
                        <select name="dentist_id" class="form-control">
                            <option value="0">-- None --</option>
                            <?php foreach ($dentistsDropdown as $d): ?>
                                <option value="<?= (int)$d['id'] ?>"><?= htmlspecialchars($d['full_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group" style="flex:2;">
                        <label class="form-label">Alert Subject / Title *</label>
                        <input type="text" name="title" class="form-control" placeholder="e.g. Dental Recall Reminder / Patient Arrived" required>
                    </div>
                    <div class="form-group" style="flex:1;">
                        <label class="form-label">Category</label>
                        <select name="type" class="form-control">
                            <option value="Reminder">Reminder</option>
                            <option value="Approval">Approval</option>
                            <option value="Reschedule">Reschedule</option>
                            <option value="System">System Alert</option>
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label">Message Content *</label>
                    <textarea name="message" class="form-control" rows="3" placeholder="Enter notification message..." required></textarea>
                </div>
            </div>
            <div class="modal-footer" style="display:flex; justify-content:flex-end; gap:10px; padding:16px; border-top:1px solid var(--border);">
                <button type="button" class="btn btn-outline" onclick="closeModal('sendNotifModal')">Cancel</button>
                <button type="submit" class="btn btn-teal">
                    <span class="material-symbols-outlined">send</span>
                    <span>Dispatch Alert</span>
                </button>
            </div>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../shared/footer.php'; ?>

