<?php
/**
 * Shared Receptionist Layout Header
 * Location: dental_clinic/frontend/receptionist/shared/header.php
 */
require_once __DIR__ . '/../../../backend/config/session.php';
require_once __DIR__ . '/../../../backend/config/database.php';
requireReceptionistAuth();

if (function_exists('sync_all_clinic_records')) {
    sync_all_clinic_records();
}

$baseUrl = get_base_url();
$receptionistId = (int)$_SESSION['user_id'];
$receptionistName = $_SESSION['full_name'] ?? 'Front Desk Staff';
$receptionistRole = $_SESSION['role'] ?? 'Receptionist';
$clinicName = get_clinic_setting('clinic_name', 'D.O.C Clinic');
$initials = strtoupper(substr($receptionistName, 0, 2));

$headerAlertCount = 0;
try {
    $pdoHdr = getDB();
    $stHdr = $pdoHdr->prepare("SELECT COUNT(*) FROM notifications WHERE (user_id = ? OR user_id IS NULL) AND read_at IS NULL");
    $stHdr->execute([$receptionistId]);
    $headerAlertCount = (int)$stHdr->fetchColumn() + (int)$pdoHdr->query("SELECT COUNT(*) FROM appointments WHERE status = 'Pending'")->fetchColumn();
} catch (Exception $e) {}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle ?? 'Receptionist Desk') ?> - <?= htmlspecialchars($clinicName) ?></title>
    <!-- Google Fonts: Plus Jakarta Sans & Material Symbols -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@20..48,100..700,0..1,-50..200&display=swap" rel="stylesheet">
    <!-- Shared Styles -->
    <link rel="stylesheet" href="<?= $baseUrl ?>shared/shared.css?v=20">
    <!-- Receptionist Specialized Styles -->
    <link rel="stylesheet" href="<?= $baseUrl ?>receptionist/shared/receptionist.css?v=27">
    <?php if (!empty($customCss)): ?>
        <link rel="stylesheet" href="<?= htmlspecialchars($customCss) ?>">
    <?php endif; ?>
</head>
<body class="receptionist-portal-body">
<div class="app-container">
    <!-- Sidebar -->
    <?php include __DIR__ . '/sidebar.php'; ?>

    <!-- Main Content Wrapper -->
    <div class="main-wrapper">
        <!-- Top Sticky Header -->
        <header class="top-header">
            <div class="header-left">
                <button type="button" class="menu-toggle-btn" id="menuToggleBtn" title="Toggle Sidebar">
                    <span class="material-symbols-outlined">menu</span>
                </button>
                <div class="page-title-badge">
                    <h2 class="page-title"><?= htmlspecialchars($pageTitle ?? 'Reception Desk') ?></h2>
                </div>
            </div>

            <div class="header-right">
                <a href="<?= $baseUrl ?>receptionist/schedules/schedules.php" class="clinic-badge" style="background:#f5f3ff; color:#6d28d9; border-color:#ddd6fe; text-decoration:none;" title="View Dentist Schedules">
                    <span class="material-symbols-outlined" style="font-size:16px;">calendar_clock</span>
                    <span>Dentist Schedules</span>
                </a>

                <a href="<?= $baseUrl ?>receptionist/notifications/notifications.php" class="clinic-badge" style="background:<?= $headerAlertCount > 0 ? '#ede9fe' : '#f8fafc' ?>; color:#6d28d9; border-color:#ddd6fe; text-decoration:none; position:relative;" title="Front Desk Notifications">
                    <span class="material-symbols-outlined" style="font-size:17px;">notifications</span>
                    <span>Alerts</span>
                    <?php if ($headerAlertCount > 0): ?>
                        <span style="background:#7c3aed; color:#fff; font-size:10px; font-weight:800; padding:1px 6px; border-radius:999px; margin-left:2px;"><?= $headerAlertCount ?></span>
                    <?php endif; ?>
                </a>

                <a href="<?= $baseUrl ?>receptionist/profile/profile.php" class="admin-profile-pill" style="text-decoration:none;">
                    <div class="profile-avatar" style="background: linear-gradient(135deg, #7c3aed 0%, #9333ea 100%);" title="<?= htmlspecialchars($receptionistName) ?>">
                        <?= htmlspecialchars($initials) ?>
                    </div>
                    <div class="profile-info">
                        <span class="profile-name"><?= htmlspecialchars($receptionistName) ?></span>
                        <span class="profile-role" style="color:#7c3aed; font-weight:700;"><?= htmlspecialchars($receptionistRole) ?></span>
                    </div>
                </a>
            </div>
        </header>

        <!-- Main Page Content Starts -->
        <main class="page-content">
