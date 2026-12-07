<?php
/**
 * Shared Admin Sidebar Navigation
 * Location: dental_clinic/frontend/shared/sidebar.php
 */
$baseUrl = get_base_url();
$activeNav = $activeNav ?? 'dashboard';

$navItems = [
    'dashboard'      => ['label' => 'Dashboard',         'icon' => 'dashboard',         'url' => $baseUrl . 'admin/dashboard/dashboard.php'],
    'users'          => ['label' => 'User Management',   'icon' => 'manage_accounts',   'url' => $baseUrl . 'admin/users/users.php'],
    'patients'       => ['label' => 'Patients',          'icon' => 'patient_list',      'url' => $baseUrl . 'admin/patients/patients.php'],
    'appointments'   => ['label' => 'Appointments',      'icon' => 'calendar_month',    'url' => $baseUrl . 'admin/appointments/appointments.php'],
    'schedules'      => ['label' => 'Dentist Schedules', 'icon' => 'schedule',          'url' => $baseUrl . 'admin/schedules/schedules.php'],
    'dental_records' => ['label' => 'Dental Records',    'icon' => 'clinical_notes',    'url' => $baseUrl . 'admin/dental_records/dental_records.php'],
    'reports'        => ['label' => 'Reports',           'icon' => 'bar_chart',         'url' => $baseUrl . 'admin/reports/reports.php'],
    'logs'           => ['label' => 'Activity Logs',     'icon' => 'receipt_long',      'url' => $baseUrl . 'admin/logs/logs.php'],
    'settings'       => ['label' => 'Settings',          'icon' => 'settings',          'url' => $baseUrl . 'admin/settings/settings.php'],
];
?>
<aside class="sidebar" id="appSidebar">
    <!-- Branding Header -->
    <div class="sidebar-header">
        <div class="brand-icon" style="width:44px;height:44px;min-width:44px;background:#c4b5fd;border:1.5px solid #a78bfa;border-radius:12px;padding:3px;overflow:hidden;display:flex;align-items:center;justify-content:center;">
            <img src="<?= $baseUrl ?>assets/images/doc_clinic_icon.png" alt="D.O.C Clinic Logo" width="38" height="38" style="width:38px;height:38px;max-width:38px;max-height:38px;object-fit:contain;border-radius:9px;display:block;">
        </div>
        <div class="brand-details">
            <h1>D.O.C Clinic</h1>
            <span style="color: #7c3aed; font-weight: 700; font-size: 11px; letter-spacing: 0.5px;">ADMIN PORTAL</span>
        </div>
    </div>

    <!-- Navigation Menu -->
    <nav class="sidebar-nav">
        <span class="nav-section-title">Core Operations</span>
        <?php foreach ($navItems as $key => $item): ?>
            <?php if ($key === 'reports'): ?>
                <span class="nav-section-title" style="margin-top: 10px;">Analytics &amp; Audit</span>
            <?php endif; ?>
            <a href="<?= $item['url'] ?>" class="nav-link <?= ($activeNav === $key) ? 'active' : '' ?>">
                <span class="material-symbols-outlined"><?= $item['icon'] ?></span>
                <span><?= htmlspecialchars($item['label']) ?></span>
            </a>
        <?php endforeach; ?>
    </nav>

    <!-- Sidebar Bottom Action -->
    <div class="sidebar-footer">
        <a href="<?= $baseUrl ?>logout/logout.php" class="logout-link" onclick="return confirm('Are you sure you want to log out of the admin panel?');">
            <span class="material-symbols-outlined">logout</span>
            <span>Logout</span>
        </a>
    </div>
</aside>
