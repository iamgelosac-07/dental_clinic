<?php
/**
 * Shared Patient Header Layout
 * Location: dental_clinic/frontend/patient/shared/header.php
 */
require_once __DIR__ . '/../../../backend/config/session.php';
require_once __DIR__ . '/../../../backend/config/database.php';
require_once __DIR__ . '/../../../backend/config/notifications.php';
requirePatientAuth();
sync_all_clinic_records();

$baseUrl = get_base_url();
$pageTitle = $pageTitle ?? 'Patient Portal';
$activeNav = $activeNav ?? 'appointments';

// Resolve patient profile
$db = getDB();
$userId = get_auth_user_id();
$ptStmt = $db->prepare("SELECT id, patient_code, first_name, last_name FROM patients WHERE user_id = ? OR email = ? LIMIT 1");
$ptStmt->execute([$userId, $_SESSION['email'] ?? '']);
$patientRecord = $ptStmt->fetch();

$patientCode = $patientRecord['patient_code'] ?? 'PATIENT';
$patientId = $patientRecord ? (int)$patientRecord['id'] : 0;
if ($patientRecord && empty($_SESSION['patient_id'])) {
    $_SESSION['patient_id'] = $patientId;
}

// Process due reminders and query unread notifications
process_due_reminders();
$unreadNotifsCount = $patientId ? get_unread_notification_count($patientId) : 0;
$recentHeaderNotifs = $patientId ? get_patient_notifications($patientId, 5) : [];

// Check if Terms & Conditions modal should auto-display upon patient sign-in
$autoShowPatientTerms = false;
if (!empty($_SESSION['show_patient_terms_on_login'])) {
    $autoShowPatientTerms = true;
    unset($_SESSION['show_patient_terms_on_login']);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle) ?> - D.O.C Clinic</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@20..48,100..700,0..1,-50..200&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= $baseUrl ?>shared/shared.css?v=20">
    <link rel="stylesheet" href="<?= $baseUrl ?>patient/shared/patient.css?v=20">
</head>
<body class="patient-portal-body">

<div class="app-container">
    <!-- Sidebar Navigation -->
    <?php require_once __DIR__ . '/sidebar.php'; ?>

    <!-- Main Content Area -->
    <div class="main-wrapper">
        <!-- Top Header Bar -->
        <header class="top-header">
            <div class="header-left">
                <button type="button" class="menu-toggle-btn" id="menuToggleBtn" title="Toggle Sidebar">
                    <span class="material-symbols-outlined">menu</span>
                </button>
                <div class="page-title-badge">
                    <h2 class="page-title"><?= htmlspecialchars($pageTitle ?? 'Patient Portal') ?></h2>
                </div>
            </div>

            <!-- Header Actions: Notifications & Profile Pill -->
            <div class="header-right">
                <!-- Notification Bell -->
                <div style="position:relative;">
                    <button type="button" class="btn btn-outline btn-sm" id="notifBellBtn" onclick="toggleNotifDropdown()" style="position:relative; width:38px; height:38px; padding:0; display:flex; align-items:center; justify-content:center; border-radius:10px;" title="Notifications & Reminders">
                        <span class="material-symbols-outlined" style="font-size:20px; color:#475569;">notifications</span>
                        <?php if ($unreadNotifsCount > 0): ?>
                            <span style="position:absolute; top:-4px; right:-4px; background:#ef4444; color:#fff; font-size:10px; font-weight:800; min-width:18px; height:18px; border-radius:9px; display:flex; align-items:center; justify-content:center; padding:0 4px; box-shadow:0 0 0 2px #fff;">
                                <?= $unreadNotifsCount > 9 ? '9+' : $unreadNotifsCount ?>
                            </span>
                        <?php endif; ?>
                    </button>

                    <!-- Dropdown Menu -->
                    <div id="notifDropdown" style="display:none; position:absolute; right:0; top:46px; width:340px; background:#fff; border:1px solid #ede9fe; border-radius:12px; box-shadow:0 10px 25px -5px rgba(109,40,217,0.12), 0 8px 10px -6px rgba(109,40,217,0.08); z-index:1050; overflow:hidden;">
                        <div style="padding:12px 16px; background:#faf8ff; border-bottom:1px solid #ede9fe; display:flex; align-items:center; justify-content:space-between;">
                            <span style="font-size:13px; font-weight:700; color:#1e1b4b;">Notifications &amp; Reminders</span>
                            <?php if ($unreadNotifsCount > 0): ?>
                                <span style="font-size:11px; background:#f3e8ff; color:#7c3aed; padding:2px 8px; border-radius:10px; font-weight:700;"><?= $unreadNotifsCount ?> new</span>
                            <?php endif; ?>
                        </div>

                        <div style="max-height:280px; overflow-y:auto;">
                            <?php if (empty($recentHeaderNotifs)): ?>
                                <div style="padding:24px; text-align:center; color:#94a3b8; font-size:12px;">
                                    <span class="material-symbols-outlined" style="font-size:28px; display:block; margin-bottom:4px; opacity:0.5;">notifications_off</span>
                                    No notifications right now
                                </div>
                            <?php else: ?>
                                <?php foreach ($recentHeaderNotifs as $notif): ?>
                                    <div style="padding:12px 16px; border-bottom:1px solid #f5f3ff; <?= empty($notif['read_at']) ? 'background:#faf5ff;' : '' ?>">
                                        <div style="display:flex; justify-content:space-between; align-items:baseline; margin-bottom:2px;">
                                            <span style="font-size:12px; font-weight:700; color:#1e1b4b;"><?= htmlspecialchars($notif['title']) ?></span>
                                            <span style="font-size:10px; color:#94a3b8;"><?= date('M d, g:i A', strtotime($notif['created_at'])) ?></span>
                                        </div>
                                        <p style="font-size:11px; color:#475569; margin:0; line-height:1.4;"><?= htmlspecialchars($notif['message']) ?></p>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>

                        <div style="padding:10px 16px; background:#faf8ff; border-top:1px solid #ede9fe; text-align:center;">
                            <a href="<?= $baseUrl ?>patient/notifications/notifications.php" style="font-size:12px; color:#7c3aed; font-weight:700; text-decoration:none;">
                                View All Notifications &amp; Reminders &rarr;
                            </a>
                        </div>
                    </div>
                </div>

                <!-- Profile Pill -->
                <a href="<?= $baseUrl ?>patient/profile/profile.php" class="admin-profile-pill" style="text-decoration:none;">
                    <div class="profile-avatar" style="background:linear-gradient(135deg, #7c3aed 0%, #9333ea 100%);">
                        <?= strtoupper(substr($_SESSION['full_name'] ?? 'P', 0, 1)) ?>
                    </div>
                    <div class="profile-info">
                        <div class="profile-name">
                            <?= htmlspecialchars($_SESSION['full_name'] ?? 'Patient') ?>
                        </div>
                        <div class="profile-role" style="color:#7c3aed;">
                            Verified Patient
                        </div>
                    </div>
                </a>
            </div>
        </header>

        <script>
        function toggleNotifDropdown() {
            var dd = document.getElementById('notifDropdown');
            if (dd) {
                dd.style.display = (dd.style.display === 'none' || dd.style.display === '') ? 'block' : 'none';
            }
        }
        document.addEventListener('click', function(e) {
            var btn = document.getElementById('notifBellBtn');
            var dd = document.getElementById('notifDropdown');
            if (btn && dd && !btn.contains(e.target) && !dd.contains(e.target)) {
                dd.style.display = 'none';
            }
        });
        </script>

        <!-- Main Body Wrapper -->
        <main class="page-content">
            <?php require_once __DIR__ . '/../../shared/terms_conditions_modal.php'; ?>
            <!-- Global Flash Toast Display -->
            <?php $flash = get_flash(); if ($flash): ?>
                <div class="toast-notification <?= ($flash['type'] === 'success') ? 'toast-success' : 'toast-error' ?>" id="globalFlashToast">
                    <span class="material-symbols-outlined">
                        <?= ($flash['type'] === 'success') ? 'check_circle' : 'error' ?>
                    </span>
                    <span><?= htmlspecialchars($flash['message']) ?></span>
                </div>
            <?php endif; ?>
