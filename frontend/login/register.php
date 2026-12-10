<?php
/**
 * Patient Public Registration Module
 * Location: dental_clinic/frontend/login/register.php
 */
require_once __DIR__ . '/../../backend/config/session.php';
require_once __DIR__ . '/../../backend/config/database.php';
require_once __DIR__ . '/../../backend/config/mailer.php';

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
$modalError   = '';
$modalSuccess = '';
$db = getDB();

if (isset($_GET['cancel_verify'])) {
    if (!empty($_SESSION['register_2fa_pending'])) {
        $p = $_SESSION['register_2fa_pending'];
        $_SESSION['register_draft'] = [
            'first_name'     => $p['first_name'] ?? '',
            'middle_name'    => $p['middle_name'] ?? '',
            'last_name'      => $p['last_name'] ?? '',
            'email'          => $p['email'] ?? '',
            'contact_number' => $p['contact_number'] ?? '',
            'date_of_birth'  => $p['dob'] ?? '',
            'gender'         => $p['gender'] ?? 'Male',
            'address'        => $p['address'] ?? '',
        ];
    }
    unset($_SESSION['register_2fa_pending']);
    session_write_close();
    header("Location: register.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? 'start_register';

    if ($action === 'resend_code' && !empty($_SESSION['register_2fa_pending'])) {
        $pending = $_SESSION['register_2fa_pending'];
        $elapsed = time() - (int)($pending['last_sent_at'] ?? 0);
        if ($elapsed < 30) {
            $wait = 30 - $elapsed;
            $modalError = "Please wait {$wait} seconds before requesting a new verification code.";
        } else {
            $newCode = sprintf('%06d', random_int(0, 999999));
            $mailRes = send_registration_code_email($pending['email'], $pending['full_name'], $newCode);
            $_SESSION['register_2fa_pending']['code_hash']    = password_hash($newCode, PASSWORD_DEFAULT);
            $_SESSION['register_2fa_pending']['expires_at']   = time() + 600;
            $_SESSION['register_2fa_pending']['attempts']     = 0;
            $_SESSION['register_2fa_pending']['last_sent_at'] = time();
            $_SESSION['register_2fa_pending']['mail_error']   = !empty($mailRes['sent']) ? '' : ($mailRes['error'] ?? 'Failed to send verification email.');

            if (!empty($mailRes['sent'])) {
                $modalSuccess = 'A new 6-digit verification code has been sent to your Gmail.';
            } else {
                $modalError = 'Could not send email: ' . ($_SESSION['register_2fa_pending']['mail_error'] ?? 'SMTP configuration required.');
            }
        }
    } elseif ($action === 'verify_code' && !empty($_SESSION['register_2fa_pending'])) {
        $pending   = $_SESSION['register_2fa_pending'];
        $codeInput = preg_replace('/\D+/', '', trim($_POST['verification_code'] ?? ''));

        if (time() > (int)$pending['expires_at']) {
            $modalError = 'This verification code has expired. Click "Resend Code" to receive a new one.';
        } elseif ((int)$pending['attempts'] >= 5) {
            $modalError = 'Too many incorrect attempts. Click "Resend Code" to generate a new code.';
        } elseif (strlen($codeInput) !== 6) {
            $modalError = 'Please enter the 6-digit verification code sent to your Gmail.';
        } elseif (!password_verify($codeInput, $pending['code_hash'])) {
            $_SESSION['register_2fa_pending']['attempts'] = (int)$pending['attempts'] + 1;
            $remaining = max(0, 5 - (int)$_SESSION['register_2fa_pending']['attempts']);
            $modalError = "Incorrect verification code. {$remaining} attempt(s) remaining.";
        } else {
            // Re-check email availability inside transaction and create account
            $db->beginTransaction();
            try {
                $email         = $pending['email'];
                $fullName      = $pending['full_name'];
                $firstName     = $pending['first_name'];
                $middleName    = $pending['middle_name'];
                $lastName      = $pending['last_name'];
                $contactNumber = $pending['contact_number'];
                $dob           = $pending['dob'];
                $gender        = $pending['gender'];
                $address       = $pending['address'];
                $hash          = $pending['password_hash'];

                $chkUser = $db->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
                $chkUser->execute([$email]);
                if ($chkUser->fetch()) {
                    throw new Exception('An account with this Gmail is already registered.');
                }

                $chkPt = $db->prepare("SELECT id, user_id FROM patients WHERE email = ? LIMIT 1");
                $chkPt->execute([$email]);
                $existingPt = $chkPt->fetch();
                if ($existingPt && !empty($existingPt['user_id'])) {
                    throw new Exception('A patient account with this Gmail already exists.');
                }

                $baseUser = strtolower(preg_replace('/[^a-z0-9_\.]/', '', explode('@', $email)[0]));
                if (strlen($baseUser) < 3) $baseUser = 'patient.' . rand(1000, 9999);
                $username = $baseUser;
                $dupUser = $db->prepare("SELECT id FROM users WHERE username = ?");
                $dupUser->execute([$username]);
                if ($dupUser->fetch()) {
                    $username = $baseUser . '.' . rand(100, 999);
                }

                $stmtUser = $db->prepare("
                    INSERT INTO users (
                        full_name, username, email, contact_number, password_hash,
                        auth_provider, email_verified_at, role, status
                    ) VALUES (?, ?, ?, ?, ?, 'local', NOW(), 'Patient', 'Active')
                ");
                $stmtUser->execute([$fullName, $username, $email, $contactNumber, $hash]);
                $newUserId = (int)$db->lastInsertId();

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

                    $insMh = $db->prepare("
                        INSERT INTO medical_histories (patient_id, allergies, existing_conditions)
                        VALUES (?, 'None reported', 'None reported')
                    ");
                    $insMh->execute([$patientId]);
                }

                $db->commit();
                unset($_SESSION['register_2fa_pending']);

                log_activity('PATIENT_REGISTRATION', 'users', $newUserId, "New patient registered online (Gmail verified): {$fullName} ({$email})");
                set_flash('success', 'Gmail verified! Your patient account has been created successfully. Please sign in.');
                session_write_close();
                header("Location: login.php?open_login=1");
                exit;
            } catch (Exception $e) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                unset($_SESSION['register_2fa_pending']);
                $errorMessage = 'Registration error: ' . $e->getMessage();
            }
        }
    } else {
        $firstName       = trim($_POST['first_name'] ?? '');
        $middleName      = trim($_POST['middle_name'] ?? '');
        $lastName        = trim($_POST['last_name'] ?? '');
        $email           = strtolower(trim($_POST['email'] ?? ''));
        $contactNumber   = preg_replace('/\D+/', '', trim($_POST['contact_number'] ?? ''));
        $dob             = $_POST['date_of_birth'] ?? '';
        $gender          = $_POST['gender'] ?? 'Other';
        $address         = trim($_POST['address'] ?? '');
        $password        = $_POST['password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';
        $agreeTerms      = isset($_POST['agree_terms']);

        // Validation
        if (empty($firstName) || empty($lastName) || empty($email) || empty($contactNumber) || empty($dob) || empty($password)) {
            $errorMessage = 'Please complete all required fields.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || !preg_match('/@gmail\.com$/i', $email)) {
            $errorMessage = 'Please provide a valid Gmail account (@gmail.com).';
        } elseif (strlen($firstName) > 30 || strlen($middleName) > 30 || strlen($lastName) > 30) {
            $errorMessage = 'Name fields must be at most 30 characters in length.';
        } elseif (strlen($contactNumber) !== 11) {
            $errorMessage = 'Mobile Number must be exactly 11 digits (numbers only).';
        } elseif (strlen($email) > 60) {
            $errorMessage = 'Gmail account must be at most 60 characters in length.';
        } elseif (strlen($address) > 60) {
            $errorMessage = 'Complete Address must be at most 60 characters in length.';
        } elseif (strlen($password) > 30) {
            $errorMessage = 'Password must be at most 30 characters in length.';
        } elseif ($password !== $confirmPassword) {
            $errorMessage = 'Password and confirmation password do not match.';
        } elseif (!$agreeTerms) {
            $errorMessage = 'You must agree to the clinic Privacy Notice and Terms of Service.';
        } else {
            // Check if Gmail already registered in users table
            $chkUser = $db->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
            $chkUser->execute([$email]);
            if ($chkUser->fetch()) {
                $errorMessage = 'An account with this Gmail address is already registered. Please sign in or use another Gmail.';
            } else {
                $chkPt = $db->prepare("SELECT id, user_id FROM patients WHERE email = ? LIMIT 1");
                $chkPt->execute([$email]);
                $existingPt = $chkPt->fetch();

                if ($existingPt && !empty($existingPt['user_id'])) {
                    $errorMessage = 'A patient account with this Gmail already exists. Please proceed to the sign in page.';
                } else {
                    $fullName = trim($firstName . ' ' . ($middleName ? $middleName . ' ' : '') . $lastName);
                    $code     = sprintf('%06d', random_int(0, 999999));
                    $mailRes  = send_registration_code_email($email, $fullName, $code);

                    $_SESSION['register_2fa_pending'] = [
                        'email'          => $email,
                        'full_name'      => $fullName,
                        'first_name'     => $firstName,
                        'middle_name'    => $middleName,
                        'last_name'      => $lastName,
                        'contact_number' => $contactNumber,
                        'dob'            => $dob,
                        'gender'         => $gender,
                        'address'        => $address,
                        'password_hash'  => password_hash($password, PASSWORD_BCRYPT),
                        'code_hash'      => password_hash($code, PASSWORD_DEFAULT),
                        'expires_at'     => time() + 600,
                        'attempts'       => 0,
                        'last_sent_at'   => time(),
                        'mail_error'     => !empty($mailRes['sent']) ? '' : ($mailRes['error'] ?? 'Failed to send verification email.'),
                    ];
                    if (!empty($mailRes['sent'])) {
                        $modalSuccess = 'A 6-digit verification code has been sent to your Gmail.';
                    }
                }
            }
        }
    }
}

$pendingReg = $_SESSION['register_2fa_pending'] ?? null;
$regDraft   = $_SESSION['register_draft'] ?? ($pendingReg ? [
    'first_name'     => $pendingReg['first_name'] ?? '',
    'middle_name'    => $pendingReg['middle_name'] ?? '',
    'last_name'      => $pendingReg['last_name'] ?? '',
    'email'          => $pendingReg['email'] ?? '',
    'contact_number' => $pendingReg['contact_number'] ?? '',
    'date_of_birth'  => $pendingReg['dob'] ?? '',
    'gender'         => $pendingReg['gender'] ?? 'Male',
    'address'        => $pendingReg['address'] ?? '',
] : []);
unset($_SESSION['register_draft']);
$regSecondsLeft = $pendingReg ? max(0, (int)$pendingReg['expires_at'] - time()) : 0;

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
                <input type="text" name="first_name" class="form-control" placeholder="Maria" maxlength="30" required value="<?= htmlspecialchars($_POST['first_name'] ?? ($regDraft['first_name'] ?? '')) ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Middle Name</label>
                <input type="text" name="middle_name" class="form-control" placeholder="Santos" maxlength="30" value="<?= htmlspecialchars($_POST['middle_name'] ?? ($regDraft['middle_name'] ?? '')) ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Last Name *</label>
                <input type="text" name="last_name" class="form-control" placeholder="Cruz" maxlength="30" required value="<?= htmlspecialchars($_POST['last_name'] ?? ($regDraft['last_name'] ?? '')) ?>">
            </div>
        </div>

        <div style="display:grid; grid-template-columns: 1.2fr 1fr; gap:12px;">
            <div class="form-group">
                <label class="form-label">Gmail Account *</label>
                <input type="email" name="email" class="form-control" placeholder="yourname@gmail.com" maxlength="60" pattern=".+@gmail\.com$" title="Please enter a valid @gmail.com address" required value="<?= htmlspecialchars($_POST['email'] ?? ($regDraft['email'] ?? '')) ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Mobile Number *</label>
                <input type="tel" name="contact_number" class="form-control" inputmode="numeric" pattern="[0-9]{11}" maxlength="11" oninput="this.value=this.value.replace(/\D/g,'').slice(0,11)" placeholder="09171234567 (11 digits)" required value="<?= htmlspecialchars(substr(preg_replace('/\D+/', '', $_POST['contact_number'] ?? ($regDraft['contact_number'] ?? '')), 0, 11)) ?>">
            </div>
        </div>

        <div style="display:grid; grid-template-columns: 1fr 1fr; gap:12px;">
            <div class="form-group">
                <label class="form-label">Date of Birth *</label>
                <input type="date" name="date_of_birth" class="form-control" required value="<?= htmlspecialchars($_POST['date_of_birth'] ?? ($regDraft['date_of_birth'] ?? '')) ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Sex / Gender *</label>
                <?php $selGender = $_POST['gender'] ?? ($regDraft['gender'] ?? ''); ?>
                <select name="gender" class="form-control" required>
                    <option value="Male" <?= ($selGender === 'Male') ? 'selected' : '' ?>>Male</option>
                    <option value="Female" <?= ($selGender === 'Female') ? 'selected' : '' ?>>Female</option>
                    <option value="Other" <?= ($selGender === 'Other') ? 'selected' : '' ?>>Other</option>
                </select>
            </div>
        </div>

        <div class="form-group">
            <label class="form-label">Complete Address *</label>
            <input type="text" name="address" class="form-control" placeholder="House/Unit #, Street, Barangay, City, Province" maxlength="60" required value="<?= htmlspecialchars($_POST['address'] ?? ($regDraft['address'] ?? '')) ?>">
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
                <input type="checkbox" name="agree_terms" value="1" required <?= (!empty($_POST['agree_terms']) || !empty($regDraft)) ? 'checked' : '' ?> style="margin-top:3px; accent-color:#7c3aed;">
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

<?php if ($pendingReg): ?>
<!-- Gmail Verification Code Pop-up Modal -->
<div style="position:fixed; inset:0; background:rgba(15, 23, 42, 0.6); backdrop-filter:blur(6px); -webkit-backdrop-filter:blur(6px); z-index:2000; display:flex; align-items:center; justify-content:center; padding:16px;">
    <div style="width:100%; max-width:420px; background:#ffffff; border-radius:20px; padding:26px 22px; box-shadow:0 24px 50px rgba(15, 23, 42, 0.3); position:relative;">
        <div style="text-align:center; margin-bottom:18px;">
            <div style="width:50px; height:50px; border-radius:14px; background:#f3e8ff; color:#7c3aed; display:inline-flex; align-items:center; justify-content:center; margin-bottom:10px;">
                <span class="material-symbols-outlined" style="font-size:26px;">mark_email_read</span>
            </div>
            <h3 style="margin:0 0 6px; font-size:19px; font-weight:800; color:#1e1b4b;">Verify Your Gmail</h3>
            <p style="margin:0; font-size:13px; color:#475569; line-height:1.45;">
                Enter the 6-digit verification code sent to<br>
                <strong style="color:#6d28d9; word-break:break-all;"><?= htmlspecialchars($pendingReg['email']) ?></strong>
            </p>
        </div>

        <?php if (!empty($pendingReg['mail_error'])): ?>
            <div style="background:#fef2f2; border:1px solid #fecaca; color:#b91c1c; border-radius:10px; padding:10px 12px; font-size:12px; margin-bottom:14px; line-height:1.4;">
                <strong>Email Delivery Notice:</strong> <?= htmlspecialchars($pendingReg['mail_error']) ?>
            </div>
        <?php endif; ?>

        <?php if ($modalError !== ''): ?>
            <div style="background:#fef2f2; border:1px solid #fecaca; color:#b91c1c; border-radius:10px; padding:10px 12px; font-size:12px; font-weight:600; margin-bottom:14px;">
                <?= htmlspecialchars($modalError) ?>
            </div>
        <?php endif; ?>

        <?php if ($modalSuccess !== ''): ?>
            <div style="background:#f0fdf4; border:1px solid #bbf7d0; color:#15803d; border-radius:10px; padding:10px 12px; font-size:12px; font-weight:600; margin-bottom:14px;">
                <?= htmlspecialchars($modalSuccess) ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="register.php" style="margin-bottom:14px;">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="verify_code">
            <input type="text"
                   name="verification_code"
                   inputmode="numeric"
                   autocomplete="one-time-code"
                   pattern="[0-9]{6}"
                   maxlength="6"
                   placeholder="000000"
                   required
                   autofocus
                   style="width:100%; text-align:center; font-size:26px; font-weight:800; letter-spacing:10px; font-family:monospace; padding:14px 12px; border:2px solid #ddd6fe; border-radius:12px; background:#faf8ff; color:#1e1b4b; outline:none; box-sizing:border-box;">
            <div style="text-align:center; font-size:11px; color:#64748b; margin-top:8px;">
                Code expires in <span id="regOtpCountdown" style="font-weight:700; color:#6d28d9;"><?= gmdate('i:s', $regSecondsLeft) ?></span>
            </div>
            <button type="submit" class="login-submit-btn" style="margin-top:16px;">
                <span class="material-symbols-outlined">verified_user</span>
                <span>Verify &amp; Create Account</span>
            </button>
        </form>

        <div style="display:flex; align-items:center; justify-content:space-between; gap:10px; flex-wrap:wrap; border-top:1px solid #e2e8f0; padding-top:12px;">
            <form method="POST" action="register.php" style="margin:0;">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="resend_code">
                <button type="submit" style="background:none; border:none; color:#7c3aed; font-size:12px; font-weight:700; cursor:pointer; padding:4px 0;">
                    Resend Code
                </button>
            </form>
            <a href="register.php?cancel_verify=1" style="font-size:12px; color:#64748b; font-weight:600; text-decoration:none;">
                &larr; Edit Details
            </a>
        </div>
    </div>
</div>
<script>
(function() {
    var secs = <?= (int)$regSecondsLeft ?>;
    var el = document.getElementById('regOtpCountdown');
    if (!el || secs <= 0) return;
    var t = setInterval(function() {
        secs--;
        if (secs <= 0) {
            el.textContent = '00:00 (Expired)';
            clearInterval(t);
            return;
        }
        var m = String(Math.floor(secs / 60)).padStart(2, '0');
        var s = String(secs % 60).padStart(2, '0');
        el.textContent = m + ':' + s;
    }, 1000);
})();
</script>
<?php endif; ?>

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
