<?php
/**
 * Google Sign-In Real-Time Email Verification Code (OTP)
 * Location: dental_clinic/frontend/login/google_verify.php
 */
require_once __DIR__ . '/../../backend/config/session.php';
require_once __DIR__ . '/../../backend/config/database.php';
require_once __DIR__ . '/../../backend/config/mailer.php';

$baseUrl = get_base_url();
$pending = $_SESSION['google_2fa_pending'] ?? null;

if (!$pending || empty($pending['email']) || empty($pending['code_hash'])) {
    set_flash('error', 'Your Google verification session expired. Please sign in with Google again.');
    header('Location: login.php');
    exit;
}

$db = getDB();
$clinicName = get_clinic_setting('clinic_name', 'D.O.C Clinic');
$errorMsg   = '';
$successMsg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? 'verify';

    if ($action === 'resend') {
        $elapsed = time() - (int)($pending['last_sent_at'] ?? 0);
        if ($elapsed < 30) {
            $wait = 30 - $elapsed;
            $errorMsg = "Please wait {$wait} seconds before requesting a new verification code.";
        } else {
            $newCode = sprintf('%06d', random_int(0, 999999));
            $mailRes = send_google_login_code_email($pending['email'], $pending['full_name'] ?? 'Patient', $newCode);
            $_SESSION['google_2fa_pending']['code_hash']    = password_hash($newCode, PASSWORD_DEFAULT);
            $_SESSION['google_2fa_pending']['expires_at']   = time() + 600;
            $_SESSION['google_2fa_pending']['attempts']     = 0;
            $_SESSION['google_2fa_pending']['last_sent_at'] = time();
            $_SESSION['google_2fa_pending']['mail_error']   = !empty($mailRes['sent']) ? '' : ($mailRes['error'] ?? 'Failed to send verification email.');
            $pending = $_SESSION['google_2fa_pending'];

            if (!empty($mailRes['sent'])) {
                $successMsg = 'A new 6-digit verification code has been sent to your Gmail.';
            } else {
                $errorMsg = 'Could not send email: ' . ($pending['mail_error'] ?? 'SMTP configuration required.');
            }
        }
    } else {
        $codeInput = preg_replace('/\D+/', '', trim($_POST['verification_code'] ?? ''));

        if (time() > (int)$pending['expires_at']) {
            $errorMsg = 'This verification code has expired. Click "Resend Code" to receive a new one.';
        } elseif ((int)$pending['attempts'] >= 5) {
            $errorMsg = 'Too many incorrect attempts. Click "Resend Code" to generate a new verification code.';
        } elseif (strlen($codeInput) !== 6) {
            $errorMsg = 'Please enter the 6-digit verification code sent to your Gmail.';
        } elseif (!password_verify($codeInput, $pending['code_hash'])) {
            $_SESSION['google_2fa_pending']['attempts'] = (int)$pending['attempts'] + 1;
            $remaining = max(0, 5 - (int)$_SESSION['google_2fa_pending']['attempts']);
            $errorMsg = "Incorrect verification code. {$remaining} attempt(s) remaining.";
        } else {
            // Code verified: complete the pending Google sign-in flow
            $flow = $pending['flow'] ?? 'existing_user';
            unset($_SESSION['google_2fa_pending']);

            if ($flow === 'onboarding') {
                $_SESSION['google_pending_profile'] = $pending['profile'];
                session_write_close();
                header('Location: google_onboarding.php');
                exit;
            }

            if ($flow === 'link_email') {
                $db->prepare("
                    UPDATE users
                    SET google_id = ?, auth_provider = 'google', email_verified_at = IFNULL(email_verified_at, NOW())
                    WHERE id = ?
                ")->execute([$pending['google_sub'], $pending['user_id']]);

                $ptStmt = $db->prepare("SELECT id, user_id FROM patients WHERE email = ? OR user_id = ? LIMIT 1");
                $ptStmt->execute([$pending['email'], $pending['user_id']]);
                $pt = $ptStmt->fetch();
                if ($pt && empty($pt['user_id'])) {
                    $db->prepare("UPDATE patients SET user_id = ? WHERE id = ?")->execute([$pending['user_id'], $pt['id']]);
                }
                $pending['patient_id'] = $pt ? (int)$pt['id'] : null;
                log_activity('GOOGLE_ACCOUNT_LINK', 'users', $pending['user_id'], "Linked existing patient account with Google identity after email code verification");
                set_flash('success', "Google account verified and linked! Welcome back, {$pending['full_name']}.");
            } else {
                log_activity('GOOGLE_LOGIN', 'users', $pending['user_id'], "Patient '{$pending['username']}' logged in via Google OAuth + email verification code");
                set_flash('success', "Welcome back, {$pending['full_name']}!");
            }

            session_regenerate_id(true);
            $_SESSION['user_id']    = $pending['user_id'];
            $_SESSION['username']   = $pending['username'];
            $_SESSION['full_name']  = $pending['full_name'];
            $_SESSION['email']      = $pending['email'];
            $_SESSION['role']       = 'Patient';
            $_SESSION['patient_id'] = $pending['patient_id'] ?? null;
            $_SESSION['status']     = $pending['status'] ?? 'Active';
            $_SESSION['show_patient_terms_on_login'] = true;
            session_write_close();

            header('Location: ../patient/appointments/appointments.php');
            exit;
        }
    }
}

$mailError = $pending['mail_error'] ?? '';
$secondsLeft = max(0, (int)$pending['expires_at'] - time());
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verify Google Sign-In - <?= htmlspecialchars($clinicName) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@20..48,100..700,0..1,-50..200&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= $baseUrl ?>shared/shared.css?v=2">
    <link rel="stylesheet" href="login.css?v=32">
    <style>
        .verify-shell {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px 14px;
            background: linear-gradient(135deg, rgba(15, 23, 42, 0.72), rgba(109, 40, 217, 0.55)), url('<?= $baseUrl ?>assets/images/login_bg_hd.jpg') center/cover no-repeat fixed;
        }
        .verify-card {
            width: 100%;
            max-width: 440px;
            background: rgba(255, 255, 255, 0.96);
            backdrop-filter: blur(18px);
            border: 1px solid rgba(255, 255, 255, 0.8);
            border-radius: 22px;
            padding: 28px 24px;
            box-shadow: 0 24px 50px rgba(15, 23, 42, 0.25);
        }
        .verify-code-input {
            width: 100%;
            text-align: center;
            font-size: 26px;
            font-weight: 800;
            letter-spacing: 10px;
            font-family: monospace;
            padding: 14px 12px;
            border: 2px solid #ddd6fe;
            border-radius: 12px;
            background: #faf8ff;
            color: #1e1b4b;
            outline: none;
            box-sizing: border-box;
        }
        .verify-code-input:focus {
            border-color: #7c3aed;
            box-shadow: 0 0 0 4px rgba(124, 58, 237, 0.14);
        }
    </style>
</head>
<body>
<div class="verify-shell">
    <div class="verify-card">
        <div style="text-align:center; margin-bottom:20px;">
            <div style="width:52px; height:52px; border-radius:14px; background:#f3e8ff; color:#7c3aed; display:inline-flex; align-items:center; justify-content:center; margin-bottom:12px;">
                <span class="material-symbols-outlined" style="font-size:28px;">mark_email_read</span>
            </div>
            <h2 style="margin:0 0 6px; font-size:21px; font-weight:800; color:#1e1b4b;">Check Your Gmail</h2>
            <p style="margin:0; font-size:13px; color:#475569; line-height:1.5;">
                We sent a 6-digit verification code to<br>
                <strong style="color:#6d28d9; word-break:break-all;"><?= htmlspecialchars($pending['email']) ?></strong>
            </p>
        </div>

        <?php if ($mailError !== ''): ?>
            <div style="background:#fef2f2; border:1px solid #fecaca; color:#b91c1c; border-radius:10px; padding:12px 14px; font-size:12px; margin-bottom:16px; line-height:1.45;">
                <strong>Email Delivery Notice:</strong> <?= htmlspecialchars($mailError) ?>
            </div>
        <?php endif; ?>

        <?php if ($errorMsg !== ''): ?>
            <div style="background:#fef2f2; border:1px solid #fecaca; color:#b91c1c; border-radius:10px; padding:10px 14px; font-size:12px; font-weight:600; margin-bottom:16px;">
                <?= htmlspecialchars($errorMsg) ?>
            </div>
        <?php endif; ?>

        <?php if ($successMsg !== ''): ?>
            <div style="background:#f0fdf4; border:1px solid #bbf7d0; color:#15803d; border-radius:10px; padding:10px 14px; font-size:12px; font-weight:600; margin-bottom:16px;">
                <?= htmlspecialchars($successMsg) ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="google_verify.php" style="margin-bottom:14px;">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="verify">
            <label for="verificationCode" style="display:block; font-size:12px; font-weight:700; color:#334155; margin-bottom:8px; text-align:center;">
                Enter 6-Digit Verification Code
            </label>
            <input type="text"
                   id="verificationCode"
                   name="verification_code"
                   class="verify-code-input"
                   inputmode="numeric"
                   autocomplete="one-time-code"
                   pattern="[0-9]{6}"
                   maxlength="6"
                   placeholder="000000"
                   required
                   autofocus>
            <div style="text-align:center; font-size:11px; color:#64748b; margin-top:8px;">
                Code expires in <span id="otpCountdown" style="font-weight:700; color:#6d28d9;"><?= gmdate('i:s', $secondsLeft) ?></span>
            </div>
            <button type="submit" class="portal-btn-primary" style="width:100%; justify-content:center; margin-top:16px; padding:12px 16px;">
                <span class="material-symbols-outlined">verified_user</span>
                <span>Verify &amp; Sign In</span>
            </button>
        </form>

        <div style="display:flex; align-items:center; justify-content:space-between; gap:10px; flex-wrap:wrap; border-top:1px solid #e2e8f0; padding-top:14px;">
            <form method="POST" action="google_verify.php" style="margin:0;">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="resend">
                <button type="submit" style="background:none; border:none; color:#7c3aed; font-size:12px; font-weight:700; cursor:pointer; padding:4px 0;">
                    Resend Code
                </button>
            </form>
            <a href="login.php" style="font-size:12px; color:#64748b; font-weight:600; text-decoration:none;">
                &larr; Back to Sign In
            </a>
        </div>
    </div>
</div>
<script>
(function() {
    var secs = <?= (int)$secondsLeft ?>;
    var el = document.getElementById('otpCountdown');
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
</body>
</html>
