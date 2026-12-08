<?php
/**
 * Patient Profile & Account Security Management Module
 * Location: dental_clinic/frontend/patient/profile/profile.php
 */
require_once __DIR__ . '/../../../backend/config/session.php';
require_once __DIR__ . '/../../../backend/config/database.php';
requirePatientAuth();

$db = getDB();
$userId = get_auth_user_id();

// POST Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    // Action A: Update Profile Information
    if ($action === 'update_profile') {
        $contactNumber  = preg_replace('/\D+/', '', trim($_POST['contact_number'] ?? ''));
        $address        = mb_substr(trim($_POST['address'] ?? ''), 0, 50);
        $emergencyName  = mb_substr(trim($_POST['emergency_contact_name'] ?? ''), 0, 50);
        $emergencyPhone = preg_replace('/\D+/', '', trim($_POST['emergency_contact_number'] ?? ''));

        if (empty($contactNumber) || empty($address)) {
            set_flash('error', 'Contact number and address are required.');
        } elseif (strlen($contactNumber) !== 11) {
            set_flash('error', 'Mobile / Contact Number must be exactly 11 digits.');
        } elseif ($emergencyPhone !== '' && strlen($emergencyPhone) !== 11) {
            set_flash('error', 'Emergency Contact Phone must be exactly 11 digits.');
        } else {
            $db->beginTransaction();
            try {
                // Update users contact number
                $db->prepare("UPDATE users SET contact_number = ? WHERE id = ?")->execute([$contactNumber, $userId]);

                // Update patients demographic info
                $db->prepare("
                    UPDATE patients 
                    SET contact_number = ?, address = ?, emergency_contact_name = ?, emergency_contact_number = ?
                    WHERE user_id = ?
                ")->execute([$contactNumber, $address, $emergencyName, $emergencyPhone, $userId]);

                $db->commit();
                log_activity('PROFILE_UPDATE', 'users', $userId, 'Patient updated contact and address details');
                set_flash('success', 'Your profile information has been updated successfully.');
                header("Location: profile.php");
                exit;
            } catch (Exception $e) {
                $db->rollBack();
                set_flash('error', 'Update failed: ' . $e->getMessage());
            }
        }
    }

    // Action B: Change Security Password (for local or Google users adding password)
    elseif ($action === 'change_password') {
        $currentPassword = $_POST['current_password'] ?? '';
        $newPassword     = $_POST['new_password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';

        if (empty($newPassword) || empty($confirmPassword)) {
            set_flash('error', 'Please fill in all password fields.');
        } elseif ($newPassword !== $confirmPassword) {
            set_flash('error', 'New password and confirmation password do not match.');
        } elseif (strlen($newPassword) < 6 || strlen($newPassword) > 50) {
            set_flash('error', 'New password must be between 6 and 50 characters in length.');
        } else {
            $userStmt = $db->prepare("SELECT password_hash, auth_provider FROM users WHERE id = ?");
            $userStmt->execute([$userId]);
            $userData = $userStmt->fetch();

            // Verify current password only if user already has a password set
            if (!empty($userData['password_hash']) && !password_verify($currentPassword, $userData['password_hash'])) {
                set_flash('error', 'The current password you entered is incorrect.');
            } else {
                $newHash = password_hash($newPassword, PASSWORD_BCRYPT);
                $updPass = $db->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
                $updPass->execute([$newHash, $userId]);

                log_activity('PASSWORD_CHANGE', 'users', $userId, 'Patient updated their account security password');
                set_flash('success', 'Password updated successfully! You can now use your password to sign in.');
                header("Location: profile.php");
                exit;
            }
        }
    }
}

// Fetch user and patient details
$stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$userId]);
$user = $stmt->fetch();

$ptStmt = $db->prepare("SELECT * FROM patients WHERE user_id = ? OR email = ? LIMIT 1");
$ptStmt->execute([$userId, $user['email'] ?? '']);
$patient = $ptStmt->fetch();

$isGoogleAccount = ($user['auth_provider'] ?? '') === 'google' || !empty($user['google_id']);

$pageTitle = 'My Profile & Account Security';
$activeNav = 'profile';
require_once __DIR__ . '/../shared/header.php';
?>

<!-- Header Toolbar -->
<div class="card" style="margin-bottom: 20px;">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:16px;">
        <div>
            <h1 style="font-size:22px; font-weight:800; color:var(--text-primary); display:flex; align-items:center; gap:8px;">
                <span class="material-symbols-outlined" style="color:var(--primary); font-size:28px;">account_circle</span>
                My Profile &amp; Security Settings
            </h1>
            <p style="font-size:13px; color:var(--text-secondary); margin-top:2px;">
                Manage your patient contact information, emergency details, and login credentials.
            </p>
        </div>
    </div>
</div>

<div class="patient-split-grid">
    <!-- Profile Details & Form -->
    <div class="card">
        <div style="display:flex; align-items:center; gap:16px; margin-bottom:20px; padding-bottom:16px; border-bottom:1px solid var(--border);">
            <div style="width:64px; height:64px; border-radius:50%; background:linear-gradient(135deg, #7c3aed 0%, #9333ea 100%); color:#fff; display:flex; align-items:center; justify-content:center; font-size:24px; font-weight:800;">
                <?= strtoupper(substr($user['full_name'] ?? 'P', 0, 1)) ?>
            </div>
            <div>
                <h2 style="font-size:18px; font-weight:800; color:var(--text-primary); margin:0;">
                    <?= htmlspecialchars($user['full_name']) ?>
                </h2>
                <div style="display:flex; align-items:center; gap:8px; margin-top:4px;">
                    <?php if ($isGoogleAccount): ?>
                        <span class="badge" style="background:#ede9fe; color:#5b21b6; font-weight:700; font-size:11px; display:inline-flex; align-items:center; gap:4px;">
                            <span>Google Linked</span>
                        </span>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <form method="POST" action="profile.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update_profile">

            <div style="display:grid; grid-template-columns: 1fr 1fr; gap:12px; margin-bottom:14px;">
                <div class="form-group">
                    <label class="form-label">Full Name</label>
                    <input type="text" class="form-control" value="<?= htmlspecialchars($user['full_name']) ?>" disabled style="background:#f8fafc; font-size:13px;">
                </div>
                <div class="form-group">
                    <label class="form-label">Email Address</label>
                    <input type="email" class="form-control" value="<?= htmlspecialchars($user['email']) ?>" disabled style="background:#f8fafc; font-size:13px;">
                </div>
            </div>

            <div style="display:grid; grid-template-columns: 1fr 1fr; gap:12px; margin-bottom:14px;">
                <div class="form-group">
                    <label class="form-label">Date of Birth</label>
                    <input type="text" class="form-control" value="<?= htmlspecialchars($patient['date_of_birth'] ?? 'Not set') ?>" disabled style="background:#f8fafc; font-size:13px;">
                </div>
                <div class="form-group">
                    <label class="form-label">Sex / Gender</label>
                    <input type="text" class="form-control" value="<?= htmlspecialchars($patient['gender'] ?? 'Not set') ?>" disabled style="background:#f8fafc; font-size:13px;">
                </div>
            </div>

            <div class="form-group" style="margin-bottom:14px;">
                <label class="form-label" style="font-weight:700;">Mobile / Contact Number <span style="color:#ef4444;">*</span></label>
                <input type="tel" name="contact_number" class="form-control" inputmode="numeric" pattern="[0-9]{11}" maxlength="11" oninput="this.value=this.value.replace(/\D/g,'').slice(0,11)" value="<?= htmlspecialchars(substr(preg_replace('/\D+/', '', $patient['contact_number'] ?? $user['contact_number']), 0, 11)) ?>" required style="font-size:13px;">
            </div>

            <div class="form-group" style="margin-bottom:14px;">
                <label class="form-label" style="font-weight:700;">Residential Address <span style="color:#ef4444;">*</span></label>
                <input type="text" name="address" class="form-control" maxlength="50" value="<?= htmlspecialchars($patient['address'] ?? '') ?>" required style="font-size:13px;">
            </div>

            <div style="display:grid; grid-template-columns: 1fr 1fr; gap:12px; margin-bottom:16px;">
                <div class="form-group">
                    <label class="form-label">Emergency Contact Name</label>
                    <input type="text" name="emergency_contact_name" class="form-control" maxlength="50" value="<?= htmlspecialchars($patient['emergency_contact_name'] ?? '') ?>" placeholder="e.g. Spouse / Parent" style="font-size:13px;">
                </div>
                <div class="form-group">
                    <label class="form-label">Emergency Contact Phone</label>
                    <input type="tel" name="emergency_contact_number" class="form-control" inputmode="numeric" pattern="[0-9]{11}" maxlength="11" oninput="this.value=this.value.replace(/\D/g,'').slice(0,11)" value="<?= htmlspecialchars(substr(preg_replace('/\D+/', '', $patient['emergency_contact_number'] ?? ''), 0, 11)) ?>" placeholder="09XXXXXXXXX" style="font-size:13px;">
                </div>
            </div>

            <div style="display:flex; justify-content:flex-end;">
                <button type="submit" class="btn btn-primary btn-sm" style="display:inline-flex; align-items:center; gap:6px;">
                    <span class="material-symbols-outlined" style="font-size:16px;">save</span>
                    Save Profile Changes
                </button>
            </div>
        </form>
    </div>

    <!-- Security & Password -->
    <div>
        <div class="card" style="margin-bottom:20px;">
            <div style="display:flex; align-items:center; gap:10px; margin-bottom:16px; padding-bottom:12px; border-bottom:1px solid var(--border);">
                <span class="material-symbols-outlined" style="color:var(--primary); font-size:24px;">lock_reset</span>
                <div>
                    <h2 style="font-size:16px; font-weight:800; color:var(--text-primary); margin:0;">
                        <?= $isGoogleAccount ? 'Set Account Password' : 'Change Password' ?>
                    </h2>
                    <span style="font-size:12px; color:var(--text-secondary);">
                        <?= $isGoogleAccount ? 'Optionally configure a direct password login for your account.' : 'Ensure your patient account has a strong password.' ?>
                    </span>
                </div>
            </div>

            <form method="POST" action="profile.php">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="change_password">

                <?php if (!empty($user['password_hash'])): ?>
                    <div class="form-group" style="margin-bottom:14px;">
                        <label class="form-label" style="font-weight:700;">Current Password <span style="color:#ef4444;">*</span></label>
                        <input type="password" name="current_password" class="form-control" maxlength="50" required style="font-size:13px;" placeholder="••••••••">
                    </div>
                <?php endif; ?>

                <div class="form-group" style="margin-bottom:14px;">
                    <label class="form-label" style="font-weight:700;">New Password <span style="color:#ef4444;">*</span> (Min. 6 chars)</label>
                    <input type="password" name="new_password" class="form-control" required minlength="6" maxlength="50" style="font-size:13px;" placeholder="Min. 6 characters">
                </div>

                <div class="form-group" style="margin-bottom:16px;">
                    <label class="form-label" style="font-weight:700;">Confirm New Password <span style="color:#ef4444;">*</span></label>
                    <input type="password" name="confirm_password" class="form-control" required minlength="6" maxlength="50" style="font-size:13px;" placeholder="Re-type new password">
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
</div>

<?php require_once __DIR__ . '/../shared/footer.php'; ?>
