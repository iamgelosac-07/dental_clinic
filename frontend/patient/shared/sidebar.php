<?php
/**
 * Patient Portal Sidebar Navigation (Aligned Features - No Dashboard)
 * Location: dental_clinic/frontend/patient/shared/sidebar.php
 */
$baseUrl = get_base_url();
$activeNav = $activeNav ?? 'appointments';
$unreadBadge = $unreadNotifsCount ?? 0;

$navItems = [
    'appointments'  => ['label' => 'My Appointments',       'icon' => 'calendar_month',  'url' => $baseUrl . 'patient/appointments/appointments.php'],
    'request'       => ['label' => 'Request Appointment',  'icon' => 'calendar_add_on', 'url' => $baseUrl . 'patient/appointments/request.php'],
    'notifications' => ['label' => 'Notifications',         'icon' => 'notifications',   'url' => $baseUrl . 'patient/notifications/notifications.php', 'badge' => $unreadBadge],
    'records'       => ['label' => 'Dental History',        'icon' => 'clinical_notes',  'url' => $baseUrl . 'patient/records/records.php'],
    'billing'       => ['label' => 'My Invoices',           'icon' => 'receipt_long',    'url' => $baseUrl . 'patient/billing/billing.php'],
    'profile'       => ['label' => 'My Profile',            'icon' => 'account_circle', 'url' => $baseUrl . 'patient/profile/profile.php'],
];
?>
<aside class="sidebar" id="appSidebar">
    <!-- Branding Header -->
    <div class="sidebar-header">
        <div class="brand-icon" style="width:44px;height:44px;min-width:44px;background:#7c3aed;border:1.5px solid #6d28d9;border-radius:12px;padding:3px;overflow:hidden;display:flex;align-items:center;justify-content:center;">
            <img src="<?= $baseUrl ?>assets/images/doc_clinic_icon.png" alt="D.O.C Clinic Logo" width="38" height="38" style="width:38px;height:38px;max-width:38px;max-height:38px;object-fit:contain;border-radius:9px;display:block;">
        </div>
        <div class="brand-details">
            <h1>D.O.C Clinic</h1>
            <span style="color:#7c3aed; font-weight:700;">Patient Portal</span>
        </div>
    </div>

    <!-- Navigation Menu -->
    <nav class="sidebar-nav">
        <span class="nav-section-title">Patient Services</span>
        <?php foreach ($navItems as $key => $item): ?>
            <a href="<?= $item['url'] ?>" class="nav-link <?= ($activeNav === $key) ? 'active' : '' ?>">
                <span class="material-symbols-outlined"><?= $item['icon'] ?></span>
                <span style="flex:1;"><?= htmlspecialchars($item['label']) ?></span>
                <?php if (!empty($item['badge']) && $item['badge'] > 0): ?>
                    <span style="background:#ef4444; color:#fff; font-size:10px; font-weight:800; padding:1px 6px; border-radius:10px;">
                        <?= $item['badge'] ?>
                    </span>
                <?php endif; ?>
            </a>
        <?php endforeach; ?>

        <a href="#" onclick="openPatientTermsModal(); return false;" class="nav-link" style="margin-top:4px;">
            <span class="material-symbols-outlined">gavel</span>
            <span style="flex:1;">Terms &amp; Conditions</span>
        </a>
    </nav>

    <!-- Sidebar Bottom Action -->
    <div class="sidebar-footer">
        <a href="<?= $baseUrl ?>logout/logout.php" class="logout-link" onclick="return confirm('Are you sure you want to sign out of your patient portal?');">
            <span class="material-symbols-outlined">logout</span>
            <span>Sign Out</span>
        </a>
    </div>
</aside>
