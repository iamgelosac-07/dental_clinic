<?php
/**
 * Patient Public Registration Module
 * Location: dental_clinic/frontend/login/register.php
 */
require_once __DIR__ . '/../../backend/config/session.php';
require_once __DIR__ . '/../../backend/config/database.php';

$baseUrl = get_base_url();

// If already logged in, redirect
if (!empty($_SESSION['user_id'])) {
    if (($_SESSION['role'] ?? '') === 'Patient') {
        header("Location: " . $baseUrl . "patient/appointments/appointments.php");
        exit;
    } else {
        header("Location: " . $baseUrl . "dashboard/dashboard.php");
        exit;
    }
}

$errorMessage = '';
$db = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $firstName      = trim($_POST['first_name'] ?? '');
    $middleName     = trim($_POST['middle_name'] ?? '');
    $lastName       = trim($_POST['last_name'] ?? '');
    $email          = strtolower(trim($_POST['email'] ?? ''));
    $contactNumber  = trim($_POST['contact_number'] ?? '');
    $dob            = $_POST['date_of_birth'] ?? '';
    $gender         = $_POST['gender'] ?? 'Other';
    $address        = trim($_POST['address'] ?? '');
    $password       = $_POST['password'] ?? '';
    $confirmPassword= $_POST['confirm_password'] ?? '';
    $agreeTerms     = isset($_POST['agree_terms']);

    // Validation
    if (empty($firstName) || empty($lastName) || empty($email) || empty($contactNumber) || empty($dob) || empty($password)) {
        $errorMessage = 'Please complete all required fields.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errorMessage = 'Please provide a valid email address.';
    } elseif (strlen($firstName) > 30 || strlen($middleName) > 30 || strlen($lastName) > 30 || strlen($email) > 30 || strlen($contactNumber) > 30) {
        $errorMessage = 'Name, email, and contact fields must be at most 30 characters in length.';
    } elseif (strlen($address) > 60) {
        $errorMessage = 'Complete Address must be at most 60 characters in length.';
    } elseif (strlen($password) > 30) {
        $errorMessage = 'Password must be at most 30 characters in length.';
    } elseif ($password !== $confirmPassword) {
        $errorMessage = 'Password and confirmation password do not match.';
    } elseif (!$agreeTerms) {
        $errorMessage = 'You must agree to the clinic Privacy Notice and Terms of Service.';
    } else {
        // Check if email already registered in users table
        $chkUser = $db->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
        $chkUser->execute([$email]);
        if ($chkUser->fetch()) {
            $errorMessage = 'An account with this email address is already registered. Please sign in or use another email.';
        } else {
            // Check if email registered in existing patient directory
            $chkPt = $db->prepare("SELECT id, user_id FROM patients WHERE email = ? LIMIT 1");
            $chkPt->execute([$email]);
            $existingPt = $chkPt->fetch();

            if ($existingPt && !empty($existingPt['user_id'])) {
                $errorMessage = 'A patient account with this email already exists. Please proceed to the sign in page.';
            } else {
                $db->beginTransaction();
                try {
                    $fullName = trim($firstName . ' ' . ($middleName ? $middleName . ' ' : '') . $lastName);
                    $hash = password_hash($password, PASSWORD_BCRYPT);

                    // Generate clean unique username
                    $baseUser = strtolower(preg_replace('/[^a-z0-9_\.]/', '', explode('@', $email)[0]));
                    if (strlen($baseUser) < 3) $baseUser = 'patient.' . rand(1000, 9999);
                    $username = $baseUser;
                    $dupUser = $db->prepare("SELECT id FROM users WHERE username = ?");
                    $dupUser->execute([$username]);
                    if ($dupUser->fetch()) {
                        $username = $baseUser . '.' . rand(100, 999);
                    }

                    // 1. Insert into users table
                    $stmtUser = $db->prepare("
                        INSERT INTO users (
                            full_name, username, email, contact_number, password_hash,
                            auth_provider, role, status
                        ) VALUES (?, ?, ?, ?, ?, 'local', 'Patient', 'Active')
                    ");
                    $stmtUser->execute([$fullName, $username, $email, $contactNumber, $hash]);
                    $newUserId = (int)$db->lastInsertId();

                    // 2. Insert or link existing patient profile
                    if ($existingPt) {
                        $patientId = (int)$existingPt['id'];
                        $updPt = $db->prepare("
                            UPDATE patients 
                            SET user_id = ?, first_name = ?, middle_name = ?, last_name = ?, 
                                date_of_birth = ?, gender = ?, contact_number = ?, address = ?
                            WHERE id = ?
                        ");
                        $updPt->execute([$newUserId, $firstName, $middleName, $lastName, $dob, $gender, $contactNumber, $address, $patientId]);
                    } else {
                        $year = date('Y');
                        $ptCount = (int)$db->query("SELECT COALESCE(MAX(id), 0) + 1 FROM patients")->fetchColumn();
                        $patientCode = sprintf("PT-%s-%04d", $year, $ptCount);

                        $insPt = $db->prepare("
                            INSERT INTO patients (
                                patient_code, user_id, first_name, middle_name, last_name,
                                date_of_birth, gender, contact_number, email, address, is_archived, created_by
                            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?)
                        ");
                        $insPt->execute([
                            $patientCode, $newUserId, $firstName, $middleName, $lastName,
                            $dob, $gender, $contactNumber, $email, $address, $newUserId
                        ]);
                        $patientId = (int)$db->lastInsertId();

                        // 3. Create default medical history record
                        $insMh = $db->prepare("
                            INSERT INTO medical_histories (patient_id, allergies, existing_conditions)
                            VALUES (?, 'None reported', 'None reported')
                        ");
                        $insMh->execute([$patientId]);
                    }

                    $db->commit();

                    log_activity('PATIENT_REGISTRATION', 'users', $newUserId, "New patient registered online: {$fullName} ({$email})");
                    set_flash('success', 'Your patient account has been created successfully! Please sign in with your email and password.');
                    header("Location: login.php");
                    exit;

                } catch (Exception $e) {
                    $db->rollBack();
                    $errorMessage = 'Registration transaction error: ' . $e->getMessage();
                }
            }
        }
    }
}

$clinicName = get_clinic_setting('clinic_name', 'D.O.C Clinic');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Your Patient Account - <?= htmlspecialchars($clinicName) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@20..48,100..700,0..1,-50..200&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= $baseUrl ?>shared/shared.css?v=2">
    <link rel="stylesheet" href="login.css?v=19">
</head>
<body class="login-page-body" style="padding: 40px 20px; overflow-y: auto;">

<div class="login-card-container" style="max-width: 620px;">
    <div class="login-brand-header" style="margin-bottom: 24px;">
        <div class="login-logo-circle" style="width:104px;height:120px;background:transparent;border:none;padding:0;overflow:visible;margin:0 auto 12px;display:flex;align-items:center;justify-content:center;">
            <img src="<?= $baseUrl ?>assets/images/doc_clinic_logo.png?v=2" alt="<?= htmlspecialchars($clinicName) ?> Logo" width="100" height="116" style="width:100px;height:116px;max-width:100px;max-height:116px;object-fit:contain;display:block;">
        </div>
        <h2>Create Your Patient Account</h2>
        <p>Register to view appointment schedules, dental records, and clinic invoices.</p>
    </div>

    <?php if (!empty($errorMessage)): ?>
        <div class="login-alert login-alert-danger">
            <span class="material-symbols-outlined">error</span>
            <span><?= htmlspecialchars($errorMessage) ?></span>
        </div>
    <?php endif; ?>

    <form method="POST" action="register.php" id="registerForm" autocomplete="off">
        <?= csrf_field() ?>

        <div style="display:grid; grid-template-columns: 1fr 1fr 1fr; gap:12px;">
            <div class="form-group">
                <label class="form-label">First Name *</label>
                <input type="text" name="first_name" class="form-control" placeholder="Maria" maxlength="30" required value="<?= htmlspecialchars($_POST['first_name'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Middle Name</label>
                <input type="text" name="middle_name" class="form-control" placeholder="Santos" maxlength="30" value="<?= htmlspecialchars($_POST['middle_name'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Last Name *</label>
                <input type="text" name="last_name" class="form-control" placeholder="Cruz" maxlength="30" required value="<?= htmlspecialchars($_POST['last_name'] ?? '') ?>">
            </div>
        </div>

        <div style="display:grid; grid-template-columns: 1.2fr 1fr; gap:12px;">
            <div class="form-group">
                <label class="form-label">Email Address *</label>
                <input type="email" name="email" class="form-control" placeholder="patient@example.com" maxlength="30" required value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Mobile Number *</label>
                <input type="tel" name="contact_number" class="form-control" placeholder="09171234567" maxlength="30" required value="<?= htmlspecialchars($_POST['contact_number'] ?? '') ?>">
            </div>
        </div>

        <div style="display:grid; grid-template-columns: 1fr 1fr; gap:12px;">
            <div class="form-group">
                <label class="form-label">Date of Birth *</label>
                <input type="date" name="date_of_birth" class="form-control" required value="<?= htmlspecialchars($_POST['date_of_birth'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Sex / Gender *</label>
                <select name="gender" class="form-control" required>
                    <option value="Male" <?= (($_POST['gender'] ?? '') === 'Male') ? 'selected' : '' ?>>Male</option>
                    <option value="Female" <?= (($_POST['gender'] ?? '') === 'Female') ? 'selected' : '' ?>>Female</option>
                    <option value="Other" <?= (($_POST['gender'] ?? '') === 'Other') ? 'selected' : '' ?>>Other</option>
                </select>
            </div>
        </div>

        <div class="form-group">
            <label class="form-label">Complete Address *</label>
            <input type="text" name="address" class="form-control" placeholder="House/Unit #, Street, Barangay, City, Province" maxlength="60" required value="<?= htmlspecialchars($_POST['address'] ?? '') ?>">
        </div>

        <div style="display:grid; grid-template-columns: 1fr 1fr; gap:12px;">
            <div class="form-group">
                <label class="form-label">Create Password *</label>
                <div class="password-input-group">
                    <input type="password" id="regPassword" name="password" class="form-control" placeholder="••••••••" maxlength="30" required>
                    <button type="button" class="toggle-password-btn" id="toggleRegPassword" title="Show password">
                        <span class="material-symbols-outlined" id="regPasswordIcon">visibility</span>
                    </button>
                </div>
            </div>
            <div class="form-group">
                <label class="form-label">Confirm Password *</label>
                <div class="password-input-group">
                    <input type="password" id="regConfirmPassword" name="confirm_password" class="form-control" placeholder="••••••••" maxlength="30" required>
                    <button type="button" class="toggle-password-btn" id="toggleRegConfirmPassword" title="Show password">
                        <span class="material-symbols-outlined" id="regConfirmPasswordIcon">visibility</span>
                    </button>
                </div>
            </div>
        </div>

        <div class="form-group" style="margin-top:14px; background:#faf8ff; border:1px solid #ede9fe; border-radius:10px; padding:12px 14px;">
            <label style="display:flex; align-items:flex-start; gap:8px; font-size:12.5px; color:#334155; cursor:pointer;">
                <input type="checkbox" name="agree_terms" value="1" required style="margin-top:3px; accent-color:#7c3aed;">
                <span>
                    I have read and agree to the clinic's 
                    <a href="#" onclick="openPatientTermsModal(); return false;" style="color:#7c3aed; font-weight:700; text-decoration:underline;">Terms &amp; Conditions</a> 
                    and 
                    <a href="#" onclick="openPatientTermsModal(); return false;" style="color:#7c3aed; font-weight:700; text-decoration:underline;">Data Privacy Policy</a>.
                </span>
            </label>
        </div>

        <button type="submit" class="login-submit-btn" id="registerSubmitBtn" style="margin-top:18px;">
            <span class="material-symbols-outlined">app_registration</span>
            <span>Create Patient Account</span>
        </button>

        <div style="display:flex; align-items:center; justify-content:center; gap:8px; margin-top:20px; font-size:13px; color:#64748b;">
            <span>Already have an account?</span>
            <a href="login.php" style="color:#7c3aed; font-weight:700; text-decoration:none;">Sign in</a>
        </div>
    </form>
</div>

<?php require_once __DIR__ . '/../shared/terms_conditions_modal.php'; ?>

<script>
document.addEventListener('DOMContentLoaded', function() {
    function setupToggle(btnId, inputId, iconId) {
        const btn = document.getElementById(btnId);
        const input = document.getElementById(inputId);
        const icon = document.getElementById(iconId);
        if (btn && input && icon) {
            btn.addEventListener('click', function() {
                if (input.type === 'password') {
                    input.type = 'text';
                    icon.textContent = 'visibility_off';
                } else {
                    input.type = 'password';
                    icon.textContent = 'visibility';
                }
            });
        }
    }
    setupToggle('toggleRegPassword', 'regPassword', 'regPasswordIcon');
    setupToggle('toggleRegConfirmPassword', 'regConfirmPassword', 'regConfirmPasswordIcon');

    const form = document.getElementById('registerForm');
    if (form) {
        form.addEventListener('submit', function(e) {
            const p1 = document.getElementById('regPassword').value;
            const p2 = document.getElementById('regConfirmPassword').value;
            if (p1 !== p2) {
                e.preventDefault();
                alert('Password and Confirm Password do not match.');
            }
        });
    }
});
</script>
</body>
</html>
