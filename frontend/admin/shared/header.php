<?php
/**
 * Shared Admin Layout Header
 * Location: dental_clinic/frontend/shared/header.php
 */
require_once __DIR__ . '/../../../backend/config/session.php';
require_once __DIR__ . '/../../../backend/config/database.php';
requireAdminAuth();
sync_all_clinic_records();

$baseUrl = get_base_url();
$adminName = $_SESSION['full_name'] ?? 'Dra. Julie B. Surara';
$adminUsername = $_SESSION['username'] ?? 'admin';
$adminRole = $_SESSION['role'] ?? 'Admin';
$clinicName = get_clinic_setting('clinic_name', 'D.O.C Clinic');
$initials = strtoupper(substr($adminName, 0, 2));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle ?? 'Admin Portal') ?> - <?= htmlspecialchars($clinicName) ?></title>
    <!-- Google Fonts: Plus Jakarta Sans & Material Symbols -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@20..48,100..700,0..1,-50..200&display=swap" rel="stylesheet">
    <!-- Shared Styles -->
    <link rel="stylesheet" href="<?= $baseUrl ?>shared/shared.css?v=20">
    <?php if (!empty($customCss)): ?>
        <!-- Module-Specific Modular CSS -->
        <link rel="stylesheet" href="<?= htmlspecialchars($customCss) ?>">
    <?php endif; ?>
</head>
<body class="admin-portal-body">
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
                    <h2 class="page-title"><?= htmlspecialchars($pageTitle ?? 'Dashboard') ?></h2>
                </div>
            </div>

            <div class="header-right">
                <div class="clinic-badge" title="Clinic Online">
                    <span class="material-symbols-outlined" style="font-size:16px;">verified</span>
                    <span><?= htmlspecialchars($clinicName) ?></span>
                </div>

                <div class="admin-profile-pill">
                    <div class="profile-avatar" title="<?= htmlspecialchars($adminName) ?>">
                        <?= htmlspecialchars($initials) ?>
                    </div>
                    <div class="profile-info">
                        <span class="profile-name"><?= htmlspecialchars($adminName) ?></span>
                        <span class="profile-role"><?= htmlspecialchars($adminRole) ?></span>
                    </div>
                </div>
            </div>
        </header>

        <!-- Main Page Content Starts -->
        <main class="page-content">
