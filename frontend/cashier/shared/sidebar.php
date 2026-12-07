<?php
/**
 * Shared Cashier Sidebar Navigation
 * Location: dental_clinic/frontend/cashier/shared/sidebar.php
 */
$baseUrl = get_base_url();
$activeNav = $activeNav ?? 'dashboard';

$cashierNavItems = [
    'dashboard'         => ['label' => 'Dashboard',          'icon' => 'dashboard',              'url' => $baseUrl . 'cashier/dashboard/dashboard.php'],
    'record_payment'    => ['label' => 'Record Payment',     'icon' => 'point_of_sale',          'url' => $baseUrl . 'cashier/payments/record.php'],
    'patient_balances'  => ['label' => 'Patient Balances',   'icon' => 'account_balance_wallet', 'url' => $baseUrl . 'cashier/balances/balances.php'],
    'payment_history'   => ['label' => 'Payment History',    'icon' => 'receipt_long',           'url' => $baseUrl . 'cashier/payments/history.php'],
    'receipts'          => ['label' => 'Receipts',           'icon' => 'receipt',                'url' => $baseUrl . 'cashier/receipts/receipts.php'],
    'reports'           => ['label' => 'Collection Reports', 'icon' => 'query_stats',            'url' => $baseUrl . 'cashier/reports/reports.php'],
    'profile'           => ['label' => 'My Profile',         'icon' => 'badge',                  'url' => $baseUrl . 'cashier/profile/profile.php'],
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
            <span style="color: #7c3aed; font-weight: 700; font-size: 11px; letter-spacing: 0.5px;">CASHIER &amp; BILLING</span>
        </div>
    </div>

    <!-- Navigation Menu -->
    <nav class="sidebar-nav">
        <span class="nav-section-title">Billing Desk</span>
        <?php foreach ($cashierNavItems as $key => $item): ?>
            <?php if ($key === 'record_payment'): ?>
                <span class="nav-section-title" style="margin-top: 10px;">Payment Operations</span>
            <?php elseif ($key === 'reports'): ?>
                <span class="nav-section-title" style="margin-top: 10px;">Audit &amp; Finance</span>
            <?php elseif ($key === 'profile'): ?>
                <span class="nav-section-title" style="margin-top: 10px;">Account</span>
            <?php endif; ?>
            <a href="<?= $item['url'] ?>" class="nav-link <?= ($activeNav === $key) ? 'active' : '' ?>">
                <span class="material-symbols-outlined"><?= $item['icon'] ?></span>
                <span><?= htmlspecialchars($item['label']) ?></span>
            </a>
        <?php endforeach; ?>
    </nav>

    <!-- Sidebar Bottom Action -->
    <div class="sidebar-footer">
        <a href="<?= $baseUrl ?>logout/logout.php" class="logout-link" onclick="return confirm('Are you sure you want to log out of the cashier billing portal?');">
            <span class="material-symbols-outlined">logout</span>
            <span>Logout</span>
        </a>
    </div>
</aside>
