<?php
/**
 * Settings & System Configuration Module
 * Location: dental_clinic/frontend/settings/settings.php
 */
$pageTitle = 'Settings & Configuration';
$activeNav = 'settings';
$customCss = 'settings.css';
$customJs  = 'settings.js';

require_once __DIR__ . '/../../../backend/config/session.php';
require_once __DIR__ . '/../../../backend/config/database.php';
requireAdminAuth();

$db             = getDB();
$currentAdminId = (int)$_SESSION['user_id'];

// ─── Handle POST Actions ─────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    // 1. Update Clinic Info
    if ($action === 'update_clinic_info') {
        $fields = [
            'clinic_name'     => trim($_POST['clinic_name']     ?? ''),
            'clinic_email'    => trim($_POST['clinic_email']    ?? ''),
            'clinic_phone'    => trim($_POST['clinic_phone']    ?? ''),
            'clinic_address'  => trim($_POST['clinic_address']  ?? ''),
            'clinic_hours'    => trim($_POST['clinic_hours']    ?? ''),
        ];

        $stmt = $db->prepare("
            INSERT INTO clinic_settings (setting_key, setting_value)
            VALUES (?, ?)
            ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
        ");
        foreach ($fields as $key => $val) {
            $stmt->execute([$key, $val]);
        }

        log_activity('SETTINGS_UPDATE', 'clinic_settings', null, 'Updated clinic contact and operating details.');
        set_flash('success', 'Clinic settings updated successfully.');
        header('Location: settings.php');
        exit;
    }

    // 2. Change Admin Password
    elseif ($action === 'change_admin_password') {
        $currPassword = $_POST['current_password'] ?? '';
        $newPassword  = $_POST['new_password']     ?? '';
        $confirmPass  = $_POST['confirm_password'] ?? '';

        $userStmt = $db->prepare("SELECT password_hash FROM users WHERE id = ?");
        $userStmt->execute([$currentAdminId]);
        $user = $userStmt->fetch();

        if (!$user || !password_verify($currPassword, $user['password_hash'])) {
            set_flash('error', 'Incorrect current password. Verification failed.');
        } elseif (strlen($newPassword) < 6) {
            set_flash('error', 'New password must be at least 6 characters.');
        } elseif ($newPassword !== $confirmPass) {
            set_flash('error', 'New password confirmation does not match.');
        } else {
            $newHash = password_hash($newPassword, PASSWORD_BCRYPT);
            $db->prepare("UPDATE users SET password_hash = ? WHERE id = ?")->execute([$newHash, $currentAdminId]);
            log_activity('ADMIN_PASSWORD_CHANGE', 'users', $currentAdminId, 'Administrator changed account password.');
            set_flash('success', 'Your administrator password has been updated securely.');
            header('Location: settings.php');
            exit;
        }
    }
}

require_once __DIR__ . '/../shared/header.php';

// ─── Fetch Current Clinic Settings ──────────────────────────────────────
$clinicName    = get_clinic_setting('clinic_name',     'D.O.C Clinic');
$clinicEmail   = get_clinic_setting('clinic_email',    'admin@docclinic.com');
$clinicPhone   = get_clinic_setting('clinic_phone',    '09171404904');
$clinicAddress = get_clinic_setting('clinic_address',  'Suite 402, Medical Plaza, Metro Manila');
$clinicHours   = get_clinic_setting('clinic_hours',    'Tuesday – Sunday: 9:00 AM – 5:00 PM (Closed on Mondays)');
$currency      = get_clinic_setting('currency_symbol', 'PHP ');

// Fetch current admin user info
$adminUser = $db->prepare("SELECT full_name, username, email, role, status, created_at FROM users WHERE id = ?");
$adminUser->execute([$currentAdminId]);
$adminInfo = $adminUser->fetch();
?>

<!-- ══ Settings Module ══════════════════════════════════════════════════════ -->

<div class="settings-layout">

    <!-- ── Left Column: Navigation Tabs ── -->
    <div class="settings-tab-nav">
        <div class="settings-nav-header">
            <span class="material-symbols-outlined">settings</span>
            Configuration
        </div>
        <a href="#section-clinic"    class="settings-nav-link active" data-section="section-clinic">
            <span class="material-symbols-outlined">local_hospital</span>
            Clinic Profile
        </a>
        <a href="#section-password"  class="settings-nav-link" data-section="section-password">
            <span class="material-symbols-outlined">lock</span>
            Security & Password
        </a>
        <a href="#section-account"   class="settings-nav-link" data-section="section-account">
            <span class="material-symbols-outlined">account_circle</span>
            My Account
        </a>
        <a href="#section-system"    class="settings-nav-link" data-section="section-system">
            <span class="material-symbols-outlined">dns</span>
            System Diagnostics
        </a>
    </div>

    <!-- ── Right Column: Setting Sections ── -->
    <div class="settings-content-area">

        <!-- ─── Section 1: Clinic Profile ─────────────────────────────── -->
        <div class="settings-section" id="section-clinic">
            <div class="settings-section-header">
                <span class="material-symbols-outlined settings-section-icon">local_hospital</span>
                <div>
                    <h3>Clinic Profile</h3>
                </div>
            </div>

            <form method="POST" action="settings.php" id="clinicInfoForm">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update_clinic_info">

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Official Clinic Name <span class="required">*</span></label>
                        <div class="input-with-icon">
                            <span class="material-symbols-outlined">business</span>
                            <input type="text" name="clinic_name" class="form-control"
                                   value="<?= htmlspecialchars($clinicName) ?>" required>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Clinic Contact Email <span class="required">*</span></label>
                        <div class="input-with-icon">
                            <span class="material-symbols-outlined">mail</span>
                            <input type="email" name="clinic_email" class="form-control"
                                   value="<?= htmlspecialchars($clinicEmail) ?>" required>
                        </div>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label">Primary Telephone / Hotline <span class="required">*</span></label>
                    <div class="input-with-icon">
                        <span class="material-symbols-outlined">phone</span>
                        <input type="text" name="clinic_phone" class="form-control"
                               value="<?= htmlspecialchars($clinicPhone) ?>" required>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label">Clinic Physical Address <span class="required">*</span></label>
                    <div class="input-with-icon">
                        <span class="material-symbols-outlined">location_on</span>
                        <input type="text" name="clinic_address" class="form-control"
                               value="<?= htmlspecialchars($clinicAddress) ?>" required>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label">Standard Clinic Operating Hours</label>
                    <div class="input-with-icon">
                        <span class="material-symbols-outlined">schedule</span>
                        <input type="text" name="clinic_hours" class="form-control"
                               value="<?= htmlspecialchars($clinicHours) ?>"
                               placeholder="e.g. Tuesday – Sunday: 9:00 AM – 5:00 PM (Closed on Mondays)">
                    </div>
                </div>

                <div class="settings-action-bar">
                    <button type="submit" class="btn btn-teal">
                        <span class="material-symbols-outlined">save</span>
                        Save Clinic Settings
                    </button>
                </div>
            </form>
        </div>

        <!-- ─── Section 2: Security & Password ────────────────────────── -->
        <div class="settings-section hidden" id="section-password">
            <div class="settings-section-header">
                <span class="material-symbols-outlined settings-section-icon">lock</span>
                <div>
                    <h3>Security &amp; Password</h3>
                </div>
            </div>

            <form method="POST" action="settings.php" id="changePasswordForm">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="change_admin_password">

                <div class="form-group">
                    <label class="form-label">Current Password <span class="required">*</span></label>
                    <div class="input-with-icon password-wrapper">
                        <span class="material-symbols-outlined">key</span>
                        <input type="password" name="current_password" id="currentPass"
                               class="form-control" placeholder="Enter your current password" required>
                        <button type="button" class="toggle-pass-btn" data-target="currentPass">
                            <span class="material-symbols-outlined">visibility</span>
                        </button>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">New Password <span class="required">*</span> <span style="color:var(--text-muted);font-weight:400;">(Min. 6 characters)</span></label>
                        <div class="input-with-icon password-wrapper">
                            <span class="material-symbols-outlined">lock_reset</span>
                            <input type="password" name="new_password" id="newPass"
                                   class="form-control" placeholder="Enter new password" minlength="6" required>
                            <button type="button" class="toggle-pass-btn" data-target="newPass">
                                <span class="material-symbols-outlined">visibility</span>
                            </button>
                        </div>
                        <!-- Password Strength Meter -->
                        <div class="password-strength-bar" id="strengthBar">
                            <div id="strengthFill"></div>
                        </div>
                        <div id="strengthLabel" class="strength-label"></div>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Confirm New Password <span class="required">*</span></label>
                        <div class="input-with-icon password-wrapper">
                            <span class="material-symbols-outlined">lock_reset</span>
                            <input type="password" name="confirm_password" id="confirmPass"
                                   class="form-control" placeholder="Re-type new password" minlength="6" required>
                            <button type="button" class="toggle-pass-btn" data-target="confirmPass">
                                <span class="material-symbols-outlined">visibility</span>
                            </button>
                        </div>
                        <div id="matchLabel" class="match-label"></div>
                    </div>
                </div>

                <div class="settings-action-bar">
                    <button type="submit" class="btn btn-primary" id="updatePassBtn">
                        <span class="material-symbols-outlined">security_update_good</span>
                        Update My Password
                    </button>
                </div>
            </form>
        </div>

        <!-- ─── Section 3: My Account ──────────────────────────────────── -->
        <div class="settings-section hidden" id="section-account">
            <div class="settings-section-header">
                <span class="material-symbols-outlined settings-section-icon">account_circle</span>
                <div>
                    <h3>My Account</h3>
                </div>
            </div>

            <!-- Account Info Card -->
            <div class="account-info-card">
                <div class="account-avatar">
                    <?= strtoupper(substr($adminInfo['full_name'] ?? 'A', 0, 2)) ?>
                </div>
                <div class="account-details">
                    <h4><?= htmlspecialchars($adminInfo['full_name'] ?? 'Dra. Julie B. Surara') ?></h4>
                    <p>@<?= htmlspecialchars($adminInfo['username'] ?? 'admin') ?></p>
                    <p><?= htmlspecialchars($adminInfo['email'] ?? '') ?></p>
                </div>
                <div class="account-badges">
                    <span class="badge badge-admin"><?= htmlspecialchars($adminInfo['role'] ?? 'Admin') ?></span>
                    <span class="badge badge-active"><?= htmlspecialchars($adminInfo['status'] ?? 'Active') ?></span>
                </div>
            </div>

            <table class="env-diagnostic-table">
                <tr>
                    <td class="env-diagnostic-label">Full Name:</td>
                    <td><strong><?= htmlspecialchars($adminInfo['full_name'] ?? '—') ?></strong></td>
                </tr>
                <tr>
                    <td class="env-diagnostic-label">Username:</td>
                    <td>@<?= htmlspecialchars($adminInfo['username'] ?? '—') ?></td>
                </tr>
                <tr>
                    <td class="env-diagnostic-label">Email Address:</td>
                    <td><?= htmlspecialchars($adminInfo['email'] ?? '—') ?></td>
                </tr>
                <tr>
                    <td class="env-diagnostic-label">System Role:</td>
                    <td><span class="badge badge-admin"><?= htmlspecialchars($adminInfo['role'] ?? 'Admin') ?></span></td>
                </tr>
                <tr>
                    <td class="env-diagnostic-label">Account Status:</td>
                    <td><span class="badge badge-active"><?= htmlspecialchars($adminInfo['status'] ?? 'Active') ?></span></td>
                </tr>
                <tr>
                    <td class="env-diagnostic-label">Member Since:</td>
                    <td><?= !empty($adminInfo['created_at']) ? date('F j, Y', strtotime($adminInfo['created_at'])) : '—' ?></td>
                </tr>
                <tr>
                    <td class="env-diagnostic-label">Current Session:</td>
                    <td><?= date('F j, Y • g:i A') ?></td>
                </tr>
            </table>
        </div>

        <!-- ─── Section 4: System Diagnostics ─────────────────────────── -->
        <div class="settings-section hidden" id="section-system">
            <div class="settings-section-header">
                <span class="material-symbols-outlined settings-section-icon">dns</span>
                <div>
                    <h3>System Diagnostics</h3>
                </div>
            </div>

            <!-- Status Pills -->
            <div class="system-status-pills">
                <div class="status-pill status-ok">
                    <span class="material-symbols-outlined">check_circle</span>
                    PHP <?= PHP_VERSION ?>
                </div>
                <div class="status-pill status-ok">
                    <span class="material-symbols-outlined">check_circle</span>
                    PDO MySQL Active
                </div>
                <div class="status-pill status-ok">
                    <span class="material-symbols-outlined">check_circle</span>
                    Sessions Secured
                </div>
                <div class="status-pill status-ok">
                    <span class="material-symbols-outlined">check_circle</span>
                    CSRF Protected
                </div>
                <div class="status-pill status-ok">
                    <span class="material-symbols-outlined">check_circle</span>
                    Bcrypt Passwords
                </div>
            </div>

            <table class="env-diagnostic-table">
                <tr>
                    <td class="env-diagnostic-label">Target Environment:</td>
                    <td><strong style="color:var(--primary);">MAMP Local Stack (Windows Compatible)</strong></td>
                </tr>
                <tr>
                    <td class="env-diagnostic-label">PHP Version:</td>
                    <td><?= PHP_VERSION ?> (PDO MySQL, Bcrypt, Session Guard Enabled)</td>
                </tr>
                <tr>
                    <td class="env-diagnostic-label">Server Software:</td>
                    <td><?= htmlspecialchars($_SERVER['SERVER_SOFTWARE'] ?? 'Apache (MAMP)') ?></td>
                </tr>
                <tr>
                    <td class="env-diagnostic-label">Database Name:</td>
                    <td><code>dental_clinic_db</code> (UTF8mb4 Unicode)</td>
                </tr>
                <tr>
                    <td class="env-diagnostic-label">PDO Extensions:</td>
                    <td><?= implode(', ', array_filter(['pdo_mysql', 'pdo_sqlite'], function($e){ return extension_loaded($e); })) ?></td>
                </tr>
                <tr>
                    <td class="env-diagnostic-label">Session Handler:</td>
                    <td><?= ini_get('session.save_handler') ?> (<?= session_save_path() ?: 'Default' ?>)</td>
                </tr>
                <tr>
                    <td class="env-diagnostic-label">Server Time:</td>
                    <td><?= date('F j, Y • H:i:s T') ?></td>
                </tr>
                <tr>
                    <td class="env-diagnostic-label">Current Session User:</td>
                    <td><?= htmlspecialchars($_SESSION['full_name'] ?? 'Admin') ?> (@<?= htmlspecialchars($_SESSION['username'] ?? 'admin') ?>)</td>
                </tr>
                <tr>
                    <td class="env-diagnostic-label">Role Authorization:</td>
                    <td><span class="badge badge-admin">Administrator (Highest Level Access)</span></td>
                </tr>
                <tr>
                    <td class="env-diagnostic-label">Data Privacy Compliance:</td>
                    <td>Complies with Republic Act No. 10173 (Philippine Data Privacy Act of 2012)</td>
                </tr>
            </table>
        </div>

    </div><!-- /.settings-content-area -->
</div><!-- /.settings-layout -->

<?php require_once __DIR__ . '/../shared/footer.php'; ?>
