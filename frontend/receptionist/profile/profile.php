<?php
/**
 * Receptionist Profile & Security Management Module
 * Location: dental_clinic/frontend/receptionist/profile/profile.php
 */
require_once __DIR__ . '/../../../backend/config/session.php';
require_once __DIR__ . '/../../../backend/config/database.php';
requireReceptionistAuth();

$db = getDB();
$userId = get_auth_user_id();

// Process-First POST Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    // Action A: Update Profile Information
    if ($action === 'update_profile') {
        $fullName      = trim($_POST['full_name'] ?? '');
        $email         = trim($_POST['email'] ?? '');
        $contactNumber = trim($_POST['contact_number'] ?? $_POST['phone'] ?? '');

        if (empty($fullName) || empty($email)) {
            set_flash('error', 'Full Name and Email address are required.');
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            set_flash('error', 'Please provide a valid email format.');
        } else {
            // Check email uniqueness among other users
            $dupStmt = $db->prepare("SELECT id FROM users WHERE email = ? AND id != ? LIMIT 1");
            $dupStmt->execute([$email, $userId]);
            if ($dupStmt->fetch()) {
                set_flash('error', 'This email address is already in use by another account.');
            } else {
                $upd = $db->prepare("UPDATE users SET full_name = ?, email = ?, contact_number = ? WHERE id = ?");
                $upd->execute([$fullName, $email, $contactNumber, $userId]);

                $_SESSION['full_name'] = $fullName;
                $_SESSION['email']     = $email;

                log_activity('PROFILE_UPDATE', 'users', $userId, 'Updated front desk receptionist profile information');
                set_flash('success', 'Profile information updated and synced with Admin User Management.');
                header("Location: profile.php");
                exit;
            }
        }
    }

    // Action B: Change Password
    elseif ($action === 'change_password') {
        $currentPassword = $_POST['current_password'] ?? '';
        $newPassword     = $_POST['new_password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';

        if (empty($currentPassword) || empty($newPassword) || empty($confirmPassword)) {
            set_flash('error', 'Please fill in all password fields.');
        } elseif ($newPassword !== $confirmPassword) {
            set_flash('error', 'The new passwords do not match.');
        } elseif (strlen($newPassword) > 20) {
            set_flash('error', 'New password must not exceed 20 characters.');
        } else {
            // Verify current password
            $userStmt = $db->prepare("SELECT password_hash FROM users WHERE id = ?");
            $userStmt->execute([$userId]);
            $userData = $userStmt->fetch();

            if (!$userData || !password_verify($currentPassword, $userData['password_hash'])) {
                set_flash('error', 'The current password you entered is incorrect.');
            } else {
                $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
                $updPass = $db->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
                $updPass->execute([$newHash, $userId]);

                log_activity('PASSWORD_CHANGE', 'users', $userId, 'Receptionist successfully changed their account password');
                set_flash('success', 'Password successfully changed! Please use your new password next time you sign in.');
                header("Location: profile.php");
                exit;
            }
        }
    }
}

// Fetch current user details
$stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$userId]);
$user = $stmt->fetch();

$pageTitle = 'Receptionist Profile & Security';
$activeNav = 'profile';
require_once __DIR__ . '/../shared/header.php';
?>

<!-- Header Toolbar -->
<div class="card" style="margin-bottom: 20px;">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:16px;">
        <div>
            <h1 style="font-size:22px; font-weight:800; color:var(--text-primary); display:flex; align-items:center; gap:8px;">
                <span class="material-symbols-outlined" style="color:var(--primary); font-size:28px;">badge</span>
                My Profile &amp; Account Settings
            </h1>
            <p style="font-size:13px; color:var(--text-secondary); margin-top:2px;">
                Manage front desk credentials, contact details, and account security.
            </p>
        </div>
    </div>
</div>

<div style="display:grid; grid-template-columns: 1fr 1fr; gap:20px;">
    <!-- Profile Card & Form -->
    <div class="card">
        <div style="display:flex; align-items:center; gap:16px; margin-bottom:20px; padding-bottom:16px; border-bottom:1px solid var(--border);">
            <div style="width:64px; height:64px; border-radius:50%; background:linear-gradient(135deg, #7c3aed 0%, #9333ea 100%); color:#fff; display:flex; align-items:center; justify-content:center; font-size:24px; font-weight:800;">
                <?= strtoupper(substr($user['full_name'], 0, 1)) ?>
            </div>
            <div>
                <h2 style="font-size:18px; font-weight:800; color:var(--text-primary); margin:0;">
                    <?= htmlspecialchars($user['full_name']) ?>
                </h2>
                <div style="display:flex; align-items:center; gap:8px; margin-top:4px;">
                    <span class="badge" style="background:#f3e8ff; color:#6d28d9; font-weight:800; font-size:11px;">
                        <?= htmlspecialchars($user['role']) ?>
                    </span>
                    <span class="badge" style="background:#d1fae5; color:#065f46; font-weight:700; font-size:11px;">
                        <?= htmlspecialchars($user['status']) ?>
                    </span>
                    <span style="font-size:12px; color:var(--text-secondary); font-family:monospace;">
                        @<?= htmlspecialchars($user['username']) ?>
                    </span>
                </div>
            </div>
        </div>

        <form method="POST" action="profile.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update_profile">

            <div class="form-group" style="margin-bottom:14px;">
                <label class="form-label" style="font-weight:700;">Username</label>
                <input type="text" class="form-control" value="<?= htmlspecialchars($user['username']) ?>" disabled style="background:#f8fafc; font-size:13px;">
                <span style="font-size:11px; color:var(--text-muted);">Usernames are system-managed by Clinic Administrators.</span>
            </div>

            <div class="form-group" style="margin-bottom:14px;">
                <label class="form-label" style="font-weight:700;">Full Name <span style="color:#ef4444;">*</span></label>
                <input type="text" name="full_name" class="form-control" value="<?= htmlspecialchars($user['full_name']) ?>" required style="font-size:13px;">
            </div>

            <div class="form-group" style="margin-bottom:14px;">
                <label class="form-label" style="font-weight:700;">Email Address <span style="color:#ef4444;">*</span></label>
                <input type="email" name="email" class="form-control" value="<?= htmlspecialchars($user['email'] ?? '') ?>" required style="font-size:13px;">
            </div>

            <div class="form-group" style="margin-bottom:16px;">
                <label class="form-label" style="font-weight:700;">Contact / Mobile Number</label>
                <input type="text" name="contact_number" class="form-control" value="<?= htmlspecialchars($user['contact_number'] ?? '') ?>" placeholder="+63 9xx xxx xxxx" style="font-size:13px;">
            </div>

            <div style="display:flex; justify-content:flex-end;">
                <button type="submit" class="btn btn-primary btn-sm" style="display:inline-flex; align-items:center; gap:6px;">
                    <span class="material-symbols-outlined" style="font-size:16px;">save</span>
                    Save Profile Changes
                </button>
            </div>
        </form>
    </div>

    <!-- Security & Password Reset -->
    <div class="card">
        <div style="display:flex; align-items:center; gap:10px; margin-bottom:16px; padding-bottom:12px; border-bottom:1px solid var(--border);">
            <span class="material-symbols-outlined" style="color:var(--primary); font-size:24px;">lock_reset</span>
            <div>
                <h2 style="font-size:16px; font-weight:800; color:var(--text-primary); margin:0;">
                    Update Security Password
                </h2>
                <span style="font-size:12px; color:var(--text-secondary);">
                    Ensure your account uses a strong, private password.
                </span>
            </div>
        </div>

        <form method="POST" action="profile.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="change_password">

            <div class="form-group" style="margin-bottom:14px;">
                <label class="form-label" style="font-weight:700;">Current Password <span style="color:#ef4444;">*</span></label>
                <input type="password" name="current_password" class="form-control" required style="font-size:13px;" placeholder="••••••••">
            </div>

            <div class="form-group" style="margin-bottom:14px;">
                <label class="form-label" style="font-weight:700;">New Password <span style="color:#ef4444;">*</span></label>
                <input type="password" name="new_password" class="form-control" required maxlength="20" style="font-size:13px;" placeholder="Up to 20 characters">
            </div>

            <div class="form-group" style="margin-bottom:16px;">
                <label class="form-label" style="font-weight:700;">Confirm New Password <span style="color:#ef4444;">*</span></label>
                <input type="password" name="confirm_password" class="form-control" required maxlength="20" style="font-size:13px;" placeholder="Re-type new password">
            </div>

            <div style="display:flex; justify-content:flex-end;">
                <button type="submit" class="btn btn-secondary btn-sm" style="display:inline-flex; align-items:center; gap:6px; color:var(--primary); border-color:var(--primary);">
                    <span class="material-symbols-outlined" style="font-size:16px;">key</span>
                    Update Password
                </button>
            </div>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../shared/footer.php'; ?>
