<?php
/**
 * Patient Notifications & Automated Appointment Reminder System
 * Location: dental_clinic/backend/config/notifications.php
 */
require_once __DIR__ . '/database.php';

/**
 * Dispatch an in-app or multi-channel notification to a patient
 *
 * @param int $patientId
 * @param int|null $appointmentId
 * @param string $type
 * @param string $title
 * @param string $message
 * @param string $channel
 * @return int Notification ID
 */
function send_patient_notification($patientId, $appointmentId, $type, $title, $message, $channel = 'in_app') {
    $db = getDB();
    $patientId = (int)$patientId;
    $appointmentId = $appointmentId ? (int)$appointmentId : null;

    // Resolve linked user_id for this patient
    $userStmt = $db->prepare("SELECT user_id FROM patients WHERE id = ? LIMIT 1");
    $userStmt->execute([$patientId]);
    $userId = $userStmt->fetchColumn() ?: null;

    $stmt = $db->prepare("
        INSERT INTO notifications (
            user_id, patient_id, appointment_id, notification_type,
            title, message, channel, delivery_status, created_at
        ) VALUES (?, ?, ?, ?, ?, ?, ?, 'sent', NOW())
    ");
    $stmt->execute([
        $userId,
        $patientId,
        $appointmentId,
        $type,
        $title,
        $message,
        $channel
    ]);

    return (int)$db->lastInsertId();
}

/**
 * Schedule automated reminders (24h and 2h prior) for an approved or confirmed appointment
 *
 * @param int $appointmentId
 * @return bool
 */
function schedule_reminders_for_appointment($appointmentId) {
    $db = getDB();
    $appointmentId = (int)$appointmentId;

    $stmt = $db->prepare("
        SELECT id, patient_id, appointment_date, start_time, service_type, status 
        FROM appointments 
        WHERE id = ? LIMIT 1
    ");
    $stmt->execute([$appointmentId]);
    $appt = $stmt->fetch();

    if (!$appt || in_array($appt['status'], ['Cancelled', 'Rejected'])) {
        return false;
    }

    $patientId = (int)$appt['patient_id'];
    $apptDateTimeStr = $appt['appointment_date'] . ' ' . $appt['start_time'];
    $apptTimestamp = strtotime($apptDateTimeStr);

    if (!$apptTimestamp) {
        return false;
    }

    // 1. 24 Hours prior reminder
    $rem24hTimestamp = $apptTimestamp - 86400;
    $rem24hScheduledAt = date('Y-m-d H:i:s', $rem24hTimestamp);
    $key24h = "appt_{$appointmentId}_24_hours";

    $ins24 = $db->prepare("
        INSERT INTO appointment_reminders (
            appointment_id, patient_id, reminder_type, reminder_key, scheduled_at, status, channel
        ) VALUES (?, ?, '24_hours', ?, ?, 'scheduled', 'in_app')
        ON DUPLICATE KEY UPDATE 
            scheduled_at = VALUES(scheduled_at),
            status = IF(status = 'cancelled', 'scheduled', status)
    ");
    $ins24->execute([$appointmentId, $patientId, $key24h, $rem24hScheduledAt]);

    // 2. 2 Hours prior reminder
    $rem2hTimestamp = $apptTimestamp - 7200;
    $rem2hScheduledAt = date('Y-m-d H:i:s', $rem2hTimestamp);
    $key2h = "appt_{$appointmentId}_2_hours";

    $ins2 = $db->prepare("
        INSERT INTO appointment_reminders (
            appointment_id, patient_id, reminder_type, reminder_key, scheduled_at, status, channel
        ) VALUES (?, ?, '2_hours', ?, ?, 'scheduled', 'in_app')
        ON DUPLICATE KEY UPDATE 
            scheduled_at = VALUES(scheduled_at),
            status = IF(status = 'cancelled', 'scheduled', status)
    ");
    $ins2->execute([$appointmentId, $patientId, $key2h, $rem2hScheduledAt]);

    return true;
}

/**
 * Invalidate pending reminders when an appointment is cancelled or rejected
 *
 * @param int $appointmentId
 * @return bool
 */
function cancel_reminders_for_appointment($appointmentId) {
    $db = getDB();
    $appointmentId = (int)$appointmentId;

    $stmt = $db->prepare("
        UPDATE appointment_reminders 
        SET status = 'cancelled' 
        WHERE appointment_id = ? AND status = 'scheduled'
    ");
    $stmt->execute([$appointmentId]);
    return true;
}

/**
 * Process due reminders engine
 * Evaluates all scheduled reminders where scheduled_at <= NOW() and dispatches in-app notifications
 *
 * @return int Number of processed reminders
 */
function process_due_reminders() {
    $db = getDB();
    $processedCount = 0;

    $stmt = $db->query("
        SELECT r.id AS reminder_id, r.appointment_id, r.patient_id, r.reminder_type,
               a.appointment_code, a.appointment_date, a.start_time, a.service_type, a.status AS appt_status,
               u.full_name AS dentist_name
        FROM appointment_reminders r
        JOIN appointments a ON r.appointment_id = a.id
        LEFT JOIN users u ON a.dentist_id = u.id
        WHERE r.status = 'scheduled' 
          AND r.scheduled_at <= NOW()
          AND a.status NOT IN ('Cancelled', 'Rejected')
        LIMIT 50
    ");

    $dueReminders = $stmt->fetchAll();

    foreach ($dueReminders as $r) {
        $apptId = (int)$r['appointment_id'];
        $ptId   = (int)$r['patient_id'];
        $fDate  = date('l, M d, Y', strtotime($r['appointment_date']));
        $fTime  = date('h:i A', strtotime($r['start_time']));
        $dentist = $r['dentist_name'] ? "Dr. {$r['dentist_name']}" : "your dental specialist";

        if ($r['reminder_type'] === '24_hours') {
            $notifType = 'REMINDER_24H';
            $title     = 'Upcoming Dental Visit Reminder (Tomorrow)';
            $msg       = "Reminder: You have an appointment tomorrow ({$fDate}) at {$fTime} with {$dentist} for {$r['service_type']}. Ref: {$r['appointment_code']}. Please arrive 10 minutes early.";
        } else {
            $notifType = 'REMINDER_2H';
            $title     = 'Urgent Appointment Reminder (In 2 Hours)';
            $msg       = "Your dental appointment is scheduled today at {$fTime} with {$dentist} for {$r['service_type']}. Ref: {$r['appointment_code']}. See you soon!";
        }

        // Send notification
        send_patient_notification($ptId, $apptId, $notifType, $title, $msg);

        // Mark reminder as sent
        $upd = $db->prepare("UPDATE appointment_reminders SET status = 'sent', sent_at = NOW() WHERE id = ?");
        $upd->execute([$r['reminder_id']]);

        $processedCount++;
    }

    return $processedCount;
}

/**
 * Get unread notification count for a patient
 *
 * @param int $patientId
 * @return int
 */
function get_unread_notification_count($patientId) {
    $db = getDB();
    $stmt = $db->prepare("SELECT COUNT(*) FROM notifications WHERE patient_id = ? AND read_at IS NULL");
    $stmt->execute([(int)$patientId]);
    return (int)$stmt->fetchColumn();
}

/**
 * Get notifications for a patient
 *
 * @param int $patientId
 * @param int $limit
 * @param string $filter 'all' | 'unread'
 * @return array
 */
function get_patient_notifications($patientId, $limit = 20, $filter = 'all') {
    $db = getDB();
    $sql = "
        SELECT n.*, a.appointment_code, a.appointment_date, a.start_time
        FROM notifications n
        LEFT JOIN appointments a ON n.appointment_id = a.id
        WHERE n.patient_id = ?
    ";

    if ($filter === 'unread') {
        $sql .= " AND n.read_at IS NULL";
    }

    $sql .= " ORDER BY n.created_at DESC LIMIT " . (int)$limit;

    $stmt = $db->prepare($sql);
    $stmt->execute([(int)$patientId]);
    return $stmt->fetchAll();
}

/**
 * Mark a single notification as read
 *
 * @param int $notificationId
 * @param int $patientId
 * @return bool
 */
function mark_notification_as_read($notificationId, $patientId) {
    $db = getDB();
    $stmt = $db->prepare("UPDATE notifications SET read_at = NOW() WHERE id = ? AND patient_id = ? AND read_at IS NULL");
    $stmt->execute([(int)$notificationId, (int)$patientId]);
    return $stmt->rowCount() > 0;
}

/**
 * Mark all notifications as read for a patient
 *
 * @param int $patientId
 * @return bool
 */
function mark_all_notifications_read($patientId) {
    $db = getDB();
    $stmt = $db->prepare("UPDATE notifications SET read_at = NOW() WHERE patient_id = ? AND read_at IS NULL");
    $stmt->execute([(int)$patientId]);
    return true;
}
