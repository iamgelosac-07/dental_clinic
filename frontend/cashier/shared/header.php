<?php
/**
 * Shared Cashier Layout Header
 * Location: dental_clinic/frontend/cashier/shared/header.php
 */
require_once __DIR__ . '/../../../backend/config/session.php';
require_once __DIR__ . '/../../../backend/config/database.php';
requireCashierAuth();
backfill_missing_admin_bills();

$baseUrl = get_base_url();
$cashierId = (int)$_SESSION['user_id'];
$cashierName = $_SESSION['full_name'] ?? 'Billing Cashier';
$cashierRole = $_SESSION['role'] ?? 'Cashier';
$clinicName = get_clinic_setting('clinic_name', 'D.O.C Clinic');
$initials = strtoupper(substr($cashierName, 0, 2));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle ?? 'Cashier & Billing Portal') ?> - <?= htmlspecialchars($clinicName) ?></title>
    <!-- Google Fonts: Plus Jakarta Sans & Material Symbols -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@20..48,100..700,0..1,-50..200&display=swap" rel="stylesheet">
    <!-- Shared Styles -->
    <link rel="stylesheet" href="<?= $baseUrl ?>shared/shared.css?v=20">
    <!-- Cashier Specialized Styles -->
    <link rel="stylesheet" href="<?= $baseUrl ?>cashier/shared/cashier.css?v=15">
    <?php if (!empty($customCss)): ?>
        <link rel="stylesheet" href="<?= htmlspecialchars($customCss) ?>">
    <?php endif; ?>
</head>
<body>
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
                    <h2 class="page-title"><?= htmlspecialchars($pageTitle ?? 'Billing Desk') ?></h2>
                </div>
            </div>

            <div class="header-right">
                <?php if ($cashierRole === 'Admin'): ?>
                    <a href="<?= $baseUrl ?>dashboard/dashboard.php" class="btn btn-secondary btn-sm" style="display:inline-flex; align-items:center; gap:6px; font-weight:700; color:#7c3aed; border-color:#ddd6fe;">
                        <span class="material-symbols-outlined" style="font-size:16px;">arrow_back</span>
                        <span>Admin Panel</span>
                    </a>
                <?php endif; ?>
                <div class="clinic-badge" style="background:#f3e8ff; color:#6d28d9; border-color:#ddd6fe;" title="Cashier Terminal Active">
                    <span class="material-symbols-outlined" style="font-size:16px;">payments</span>
                    <span>Billing &amp; Collections Desk</span>
                </div>

                <a href="<?= $baseUrl ?>cashier/profile/profile.php" class="admin-profile-pill" style="text-decoration:none;" title="View My Profile">
                    <div class="profile-avatar" style="background: linear-gradient(135deg, #7c3aed 0%, #9333ea 100%);">
                        <span><?= htmlspecialchars($initials) ?></span>
                    </div>
                    <div class="profile-info">
                        <span class="profile-name"><?= htmlspecialchars($cashierName) ?></span>
                        <span class="profile-role" style="color: #7c3aed; font-weight:700;"><?= htmlspecialchars(strtoupper($cashierRole)) ?></span>
                    </div>
                </a>
            </div>
        </header>

        <!-- Main Workspace Body -->
        <main class="page-content">
            <?php
            // Render flash notifications if available
            $flash = get_flash();
            if ($flash):
            ?>
                <div class="alert alert-<?= $flash['type'] === 'error' ? 'danger' : htmlspecialchars($flash['type']) ?>" style="margin-bottom: 20px;">
                    <span class="material-symbols-outlined">
                        <?= $flash['type'] === 'error' ? 'error' : ($flash['type'] === 'warning' ? 'warning' : 'check_circle') ?>
                    </span>
                    <span><?= htmlspecialchars($flash['message']) ?></span>
                </div>
            <?php endif; ?>
