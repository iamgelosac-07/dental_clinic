<?php
/**
 * Shared Receptionist Sidebar Navigation
 * Location: dental_clinic/frontend/receptionist/shared/sidebar.php
 */
$baseUrl = get_base_url();
$activeNav = $activeNav ?? 'dashboard';

// Normalize legacy sub-page keys into parent modules
$navGroupMap = [
    'register_patient' => 'patients',
    'patient_list'     => 'patients',
    'calendar'         => 'appointments',
    'history'          => 'appointments',
    'waiting_list'     => 'checkin',
];
$resolvedNav = $navGroupMap[$activeNav] ?? $activeNav;

// Live front-desk counters connected to Admin & Dentist tables
$sidebarPendingCount = 0;
$sidebarWaitingCount = 0;
$sidebarUnreadNotifs = 0;
try {
    $pdoNav = getDB();
    $sidebarPendingCount = (int)$pdoNav->query("SELECT COUNT(*) FROM appointments WHERE status = 'Pending'")->fetchColumn();
    $sidebarWaitingCount = (int)$pdoNav->query("SELECT COUNT(*) FROM appointments WHERE appointment_date = CURDATE() AND status IN ('Checked-in', 'In Progress')")->fetchColumn();
    $stNav = $pdoNav->prepare("SELECT COUNT(*) FROM notifications WHERE (user_id = ? OR user_id IS NULL) AND read_at IS NULL");
    $stNav->execute([(int)($_SESSION['user_id'] ?? 0)]);
    $sidebarUnreadNotifs = (int)$stNav->fetchColumn();
} catch (Exception $e) {}

$receptionistNavItems = [
    'dashboard'     => ['label' => 'Dashboard',                        'icon' => 'desk',             'url' => $baseUrl . 'receptionist/dashboard/dashboard.php',       'badge' => 0],
    'patients'      => ['label' => 'Patient Management',               'icon' => 'groups',           'url' => $baseUrl . 'receptionist/patients/patients.php',         'badge' => 0],
    'appointments'  => ['label' => 'Appointment Management',           'icon' => 'event_available',  'url' => $baseUrl . 'receptionist/appointments/appointments.php', 'badge' => $sidebarPendingCount],
    'schedules'     => ['label' => 'Dentist Schedules',                'icon' => 'calendar_clock',   'url' => $baseUrl . 'receptionist/schedules/schedules.php',       'badge' => 0],
    'checkin'       => ['label' => 'Check-in / Patient Visits',        'icon' => 'how_to_reg',       'url' => $baseUrl . 'receptionist/checkin/checkin.php',           'badge' => $sidebarWaitingCount],
    'records'       => ['label' => 'Patient Records',                  'icon' => 'folder_shared',    'url' => $baseUrl . 'receptionist/records/records.php',           'badge' => 0],
    'notifications' => ['label' => 'Notifications',                    'icon' => 'notifications',    'url' => $baseUrl . 'receptionist/notifications/notifications.php', 'badge' => $sidebarUnreadNotifs + $sidebarPendingCount],
    'profile'       => ['label' => 'My Profile',                       'icon' => 'badge',            'url' => $baseUrl . 'receptionist/profile/profile.php',           'badge' => 0],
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
            <span style="color: #7c3aed; font-weight: 700; font-size: 11px; letter-spacing: 0.5px;">FRONT DESK PORTAL</span>
        </div>
    </div>

    <!-- Navigation Menu -->
    <nav class="sidebar-nav">
        <span class="nav-section-title">Front Desk Modules</span>
        <?php foreach ($receptionistNavItems as $key => $item): ?>
            <a href="<?= $item['url'] ?>" class="nav-link <?= ($resolvedNav === $key) ? 'active' : '' ?>" style="display:flex;align-items:center;justify-content:space-between;">
                <span style="display:flex;align-items:center;gap:12px;min-width:0;">
                    <span class="material-symbols-outlined"><?= $item['icon'] ?></span>
                    <span style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?= htmlspecialchars($item['label']) ?></span>
                </span>
                <?php if (!empty($item['badge']) && $item['badge'] > 0): ?>
                    <span style="background:<?= ($resolvedNav === $key) ? '#ffffff' : '#7c3aed' ?>;color:<?= ($resolvedNav === $key) ? '#7c3aed' : '#ffffff' ?>;font-size:10px;font-weight:800;padding:2px 7px;border-radius:999px;line-height:1.4;flex-shrink:0;">
                        <?= (int)$item['badge'] ?>
                    </span>
                <?php endif; ?>
            </a>
        <?php endforeach; ?>

        <?php if (($_SESSION['role'] ?? '') === 'Admin'): ?>
            <span class="nav-section-title" style="margin-top: 12px;">Admin Control</span>
            <a href="<?= $baseUrl ?>dashboard/dashboard.php" class="nav-link" style="background:#f5f3ff;color:#6d28d9;border:1px dashed #c4b5fd;">
                <span class="material-symbols-outlined">admin_panel_settings</span>
                <span>Return to Admin Panel</span>
            </a>
        <?php endif; ?>
    </nav>

    <!-- Sidebar Bottom Action -->
    <div class="sidebar-footer">
        <a href="<?= $baseUrl ?>logout/logout.php" class="logout-link" onclick="return confirm('Are you sure you want to log out of the reception desk?');">
            <span class="material-symbols-outlined">logout</span>
            <span>Logout</span>
        </a>
    </div>
</aside>
