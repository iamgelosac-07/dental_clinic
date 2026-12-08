<?php
/**
 * Patient Notifications & Appointment Reminders Center
 * Location: dental_clinic/frontend/patient/notifications/notifications.php
 */
require_once __DIR__ . '/../../../backend/config/session.php';
require_once __DIR__ . '/../../../backend/config/database.php';
require_once __DIR__ . '/../../../backend/config/notifications.php';
requirePatientAuth();

$db = getDB();
$userId = get_auth_user_id();

// Resolve patient record
$ptStmt = $db->prepare("SELECT id, patient_code, first_name, last_name FROM patients WHERE user_id = ? OR email = ? LIMIT 1");
$ptStmt->execute([$userId, $_SESSION['email'] ?? '']);
$patient = $ptStmt->fetch();

if (!$patient) {
    header("Location: ../appointments/appointments.php");
    exit;
}
$patientId = (int)$patient['id'];

// Process due reminders first
$newlyProcessed = process_due_reminders();

// POST Actions: Mark as Read / Mark All as Read
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'mark_read') {
        $notifId = (int)($_POST['notification_id'] ?? 0);
        if ($notifId) {
            mark_notification_as_read($notifId, $patientId);
            set_flash('success', 'Notification marked as read.');
        }
        header("Location: notifications.php");
        exit;
    } elseif ($action === 'mark_all_read') {
        mark_all_notifications_read($patientId);
        set_flash('success', 'All notifications have been marked as read.');
        header("Location: notifications.php");
        exit;
    }
}

// Filter
$filter = $_GET['filter'] ?? 'all';

$query = "
    SELECT n.*, a.appointment_code, a.appointment_date, a.start_time
    FROM notifications n
    LEFT JOIN appointments a ON n.appointment_id = a.id
    WHERE n.patient_id = ?
";

if ($filter === 'unread') {
    $query .= " AND n.read_at IS NULL";
} elseif ($filter === 'reminders') {
    $query .= " AND n.notification_type LIKE '%REMINDER%'";
}

$query .= " ORDER BY n.created_at DESC LIMIT 50";

$stmt = $db->prepare($query);
$stmt->execute([$patientId]);
$notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);

$totalNotifs = (int)$db->query("SELECT COUNT(*) FROM notifications WHERE patient_id = {$patientId}")->fetchColumn();
$unreadCount = get_unread_notification_count($patientId);

$pageTitle = 'Notifications';
$activeNav = 'notifications';
require_once __DIR__ . '/../shared/header.php';
?>

<!-- Header Toolbar -->
<div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:20px; flex-wrap:wrap; gap:16px;">
    <div>
        <h1 style="font-size:22px; font-weight:800; color:#1e1b4b; margin:0 0 4px; display:flex; align-items:center; gap:8px;">
            <span class="material-symbols-outlined" style="color:#7c3aed; font-size:28px;">notifications</span>
            Notifications
        </h1>
        <p style="font-size:13px; color:#64748b; margin:0;">
            Track appointment approvals, clinical updates, and clinic notifications.
        </p>
    </div>

    <?php if ($unreadCount > 0): ?>
        <form action="notifications.php" method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="mark_all_read">
            <button type="submit" class="btn btn-outline btn-sm" style="display:inline-flex; align-items:center; gap:6px;">
                <span class="material-symbols-outlined" style="font-size:16px;">done_all</span>
                Mark All as Read
            </button>
        </form>
    <?php endif; ?>
</div>

<!-- In-App Notifications Feed -->
<div>
    <!-- Filter Tabs -->
    <div style="display:flex; flex-wrap:wrap; gap:8px; margin-bottom:16px; border-bottom:1px solid #ede9fe; padding-bottom:10px;">
        <a href="notifications.php?filter=all" class="btn btn-sm <?= ($filter === 'all') ? 'btn-primary' : 'btn-outline' ?>" style="border-radius:20px; font-size:12px;">
            All (<?= $totalNotifs ?>)
        </a>
        <a href="notifications.php?filter=unread" class="btn btn-sm <?= ($filter === 'unread') ? 'btn-primary' : 'btn-outline' ?>" style="border-radius:20px; font-size:12px; <?= ($unreadCount > 0 && $filter !== 'unread') ? 'border-color:#7c3aed; color:#7c3aed;' : '' ?>">
            Unread (<?= $unreadCount ?>)
        </a>
        <a href="notifications.php?filter=reminders" class="btn btn-sm <?= ($filter === 'reminders') ? 'btn-primary' : 'btn-outline' ?>" style="border-radius:20px; font-size:12px;">
            Appointment Reminders
        </a>
    </div>

        <div class="card">
            <div class="card-body" style="padding:16px;">
                <?php if (empty($notifications)): ?>
                    <div style="padding:50px 20px; text-align:center; color:#94a3b8;">
                        <span class="material-symbols-outlined" style="font-size:44px; opacity:0.35; color:#7c3aed;">notifications_off</span>
                        <h4 style="font-size:15px; font-weight:700; margin:10px 0 4px; color:#1e1b4b;">No notifications in this filter</h4>
                        <p style="font-size:12px; margin:0;">When the clinic confirms, reschedules, or reminds you of appointments, they will appear here.</p>
                    </div>
                <?php else: ?>
                    <div style="display:flex; flex-direction:column; gap:12px;">
                        <?php foreach ($notifications as $n): 
                            $isUnread = empty($n['read_at']);
                            $icon = 'notifications';
                            $iconColor = '#7c3aed';
                            $iconBg = '#f3e8ff';

                            if (strpos($n['notification_type'], 'REMINDER') !== false) {
                                $icon = 'alarm';
                                $iconColor = '#7c3aed';
                                $iconBg = '#f3e8ff';
                            } elseif ($n['notification_type'] === 'APPOINTMENT_APPROVED') {
                                $icon = 'check_circle';
                                $iconColor = '#7c3aed';
                                $iconBg = '#f3e8ff';
                            } elseif ($n['notification_type'] === 'APPOINTMENT_CANCELLED' || $n['notification_type'] === 'APPOINTMENT_REJECTED') {
                                $icon = 'cancel';
                                $iconColor = '#6d28d9';
                                $iconBg = '#ede9fe';
                            } elseif ($n['notification_type'] === 'APPOINTMENT_RESCHEDULED') {
                                $icon = 'update';
                                $iconColor = '#8b5cf6';
                                $iconBg = '#ede9fe';
                            } elseif ($n['notification_type'] === 'REQUEST_SUBMITTED') {
                                $icon = 'schedule_send';
                                $iconColor = '#7c3aed';
                                $iconBg = '#f5f3ff';
                            }
                        ?>
                            <div class="notif-feed-item" style="padding:16px; border-radius:12px; border:1px solid <?= $isUnread ? '#c4b5fd' : '#ede9fe' ?>; background:<?= $isUnread ? '#faf5ff' : '#ffffff' ?>; display:flex; gap:12px; align-items:flex-start; max-width:100%; box-sizing:border-box;">
                                <div style="width:40px; height:40px; border-radius:10px; background:<?= $iconBg ?>; color:<?= $iconColor ?>; display:flex; align-items:center; justify-content:center; flex-shrink:0;">
                                    <span class="material-symbols-outlined" style="font-size:22px;"><?= $icon ?></span>
                                </div>
                                <div style="flex:1; min-width:0;">
                                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:4px; flex-wrap:wrap; gap:8px;">
                                        <div style="display:flex; align-items:center; gap:8px;">
                                            <span style="font-size:14px; font-weight:800; color:#1e1b4b;">
                                                <?= htmlspecialchars($n['title']) ?>
                                            </span>
                                            <?php if ($isUnread): ?>
                                                <span style="background:#7c3aed; color:#fff; font-size:9px; font-weight:800; padding:1px 6px; border-radius:6px; text-transform:uppercase;">
                                                    NEW
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                        <span style="font-size:11px; color:#94a3b8;">
                                            <?= date('M d, Y • g:i A', strtotime($n['created_at'])) ?>
                                        </span>
                                    </div>

                                    <p style="font-size:13px; color:#334155; margin:0 0 10px; line-height:1.5; overflow-wrap:anywhere; word-break:break-word;">
                                        <?= htmlspecialchars($n['message']) ?>
                                    </p>

                                    <div style="display:flex; flex-wrap:wrap; justify-content:space-between; align-items:center; gap:8px 12px; font-size:11px; color:#64748b;">
                                        <div>
                                            <?php if (!empty($n['appointment_code'])): ?>
                                                <span style="white-space:nowrap;">Appointment Code: <strong style="font-family:monospace; color:#7c3aed;"><?= htmlspecialchars($n['appointment_code']) ?></strong></span>
                                            <?php endif; ?>
                                        </div>

                                        <div style="display:flex; flex-wrap:wrap; align-items:center; gap:10px;">
                                            <?php if ($isUnread): ?>
                                                <form action="notifications.php" method="POST" style="margin:0;">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="action" value="mark_read">
                                                    <input type="hidden" name="notification_id" value="<?= $n['id'] ?>">
                                                    <button type="submit" class="btn btn-outline btn-sm" style="padding:4px 10px; font-size:11px; white-space:nowrap;">
                                                        Mark as Read
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                            <?php if (!empty($n['appointment_id'])): ?>
                                                <a href="../appointments/appointments.php" style="color:#7c3aed; font-weight:600; text-decoration:none; white-space:nowrap;">
                                                    View Appointment &rarr;
                                                </a>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../shared/footer.php'; ?>
