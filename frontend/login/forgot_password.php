<?php
/**
 * Standard Forgot Password Flow (via Gmail/Email or Mobile Number Lookup + 6-Digit OTP)
 * Location: dental_clinic/frontend/login/forgot_password.php
 */
require_once __DIR__ . '/../../backend/config/session.php';
require_once __DIR__ . '/../../backend/config/database.php';
require_once __DIR__ . '/../../backend/config/mailer.php';

$baseUrl = get_base_url();
$db = getDB();
$clinicName = get_clinic_setting('clinic_name', 'D.O.C Clinic');

$errorMsg   = '';
$successMsg = '';

if (!function_exists('mask_email_address')) {
    function mask_email_address($email) {
        $parts = explode('@', (string)$email, 2);
        if (count($parts) !== 2) return $email;
        $name = $parts[0];
        $domain = $parts[1];
        $prefix = mb_substr($name, 0, min(2, mb_strlen($name)));
        return $prefix . str_repeat('*', max(2, mb_strlen($name) - 2)) . '@' . $domain;
    }
}

if (!function_exists('normalize_phone_variants')) {
    function normalize_phone_variants($raw) {
        $digits = preg_replace('/\D+/', '', (string)$raw);
        $variants = [];
        if ($digits !== '') {
            $variants[] = $digits;
            if (strpos($digits, '63') === 0 && strlen($digits) >= 12) {
                $variants[] = '0' . substr($digits, 2);
                $variants[] = '+' . $digits;
            } elseif (strpos($digits, '09') === 0 && strlen($digits) === 11) {
                $variants[] = '63' . substr($digits, 1);
                $variants[] = '+63' . substr($digits, 1);
            }
        }
        return array_values(array_unique($variants));
    }
}

if (isset($_GET['reset'])) {
    unset($_SESSION['password_reset_pending']);
    header('Location: forgot_password.php');
    exit;
}

$pending = $_SESSION['password_reset_pending'] ?? null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'find_account') {
        $identifier = trim($_POST['identifier'] ?? '');
        if ($identifier === '') {
            $errorMsg = 'Please enter your registered Gmail / email address or mobile number.';
        } else {
            $user = null;
            if (strpos($identifier, '@') !== false) {
                $stmt = $db->prepare("SELECT id, username, full_name, email, contact_number, status FROM users WHERE LOWER(email) = LOWER(?) LIMIT 1");
                $stmt->execute([$identifier]);
                $user = $stmt->fetch(PDO::FETCH_ASSOC);
            } else {
                $variants = normalize_phone_variants($identifier);
                $digitsOnly = preg_replace('/\D+/', '', $identifier);
                if (empty($variants)) {
                    $errorMsg = 'Please enter a valid Gmail / email address or mobile number.';
                } else {
                    $placeholders = implode(',', array_fill(0, count($variants), '?'));
                    $stmt = $db->prepare("
                        SELECT id, username, full_name, email, contact_number, status
                        FROM users
                        WHERE REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(contact_number, ''), ' ', ''), '-', ''), '(', ''), ')', '') IN ({$placeholders})
                        LIMIT 1
                    ");
                    $stmt->execute($variants);
                    $user = $stmt->fetch(PDO::FETCH_ASSOC);

                    // Fallback: check patients.contact_number linked to a user account
                    if (!$user && $digitsOnly !== '') {
                        $pStmt = $db->prepare("
                            SELECT u.id, u.username, u.full_name, u.email, u.contact_number, u.status
                            FROM patients p
                            JOIN users u ON u.id = p.user_id
                            WHERE REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(p.contact_number, ''), ' ', ''), '-', ''), '(', ''), ')', '') IN ({$placeholders})
                            LIMIT 1
                        ");
                        $pStmt->execute($variants);
                        $user = $pStmt->fetch(PDO::FETCH_ASSOC);
                    }
                }
            }

            if ($errorMsg === '') {
                if (!$user) {
                    $errorMsg = 'No account found with that Gmail / email or mobile number.';
                } elseif (($user['status'] ?? 'Active') !== 'Active') {
                    $errorMsg = 'This account is currently inactive. Please contact the clinic administrator.';
                } elseif (empty($user['email'])) {
                    $errorMsg = 'No email address is registered on this account to receive a verification code.';
                } else {
                    $code = sprintf('%06d', random_int(0, 999999));
                    $mailRes = send_password_reset_code_email($user['email'], $user['full_name'], $code);

                    session_regenerate_id(true);
                    $_SESSION['password_reset_pending'] = [
                        'step'         => 'verify_code',
                        'user_id'      => (int)$user['id'],
                        'username'     => $user['username'],
                        'full_name'    => $user['full_name'],
                        'email'        => $user['email'],
                        'masked_email' => mask_email_address($user['email']),
                        'code_hash'    => password_hash($code, PASSWORD_DEFAULT),
                        'expires_at'   => time() + 600,
                        'attempts'     => 0,
                        'last_sent_at' => time(),
                        'mail_error'   => !empty($mailRes['sent']) ? '' : ($mailRes['error'] ?? 'Failed to send verification email.'),
                    ];
                    $pending = $_SESSION['password_reset_pending'];
                    if (!empty($mailRes['sent'])) {
                        $successMsg = 'A 6-digit password reset code has been sent to ' . $pending['masked_email'] . '.';
                    }
                }
            }
        }
    } elseif ($action === 'resend_code' && $pending) {
        $elapsed = time() - (int)($pending['last_sent_at'] ?? 0);
        if ($elapsed < 30) {
            $wait = 30 - $elapsed;
            $errorMsg = "Please wait {$wait} seconds before requesting a new code.";
        } else {
            $newCode = sprintf('%06d', random_int(0, 999999));
            $mailRes = send_password_reset_code_email($pending['email'], $pending['full_name'], $newCode);
            $_SESSION['password_reset_pending']['code_hash']    = password_hash($newCode, PASSWORD_DEFAULT);
            $_SESSION['password_reset_pending']['expires_at']   = time() + 600;
            $_SESSION['password_reset_pending']['attempts']     = 0;
            $_SESSION['password_reset_pending']['last_sent_at'] = time();
            $_SESSION['password_reset_pending']['mail_error']   = !empty($mailRes['sent']) ? '' : ($mailRes['error'] ?? 'Failed to send verification email.');
            $pending = $_SESSION['password_reset_pending'];

            if (!empty($mailRes['sent'])) {
                $successMsg = 'A new 6-digit reset code has been sent to ' . $pending['masked_email'] . '.';
            } else {
                $errorMsg = 'Could not send email: ' . ($pending['mail_error'] ?? 'SMTP configuration required.');
            }
        }
    } elseif ($action === 'verify_code' && $pending) {
        $codeInput = preg_replace('/\D+/', '', trim($_POST['verification_code'] ?? ''));
        if (time() > (int)$pending['expires_at']) {
            $errorMsg = 'This verification code has expired. Click "Resend Code" for a new one.';
        } elseif ((int)$pending['attempts'] >= 5) {
            $errorMsg = 'Too many incorrect attempts. Click "Resend Code" to generate a new code.';
        } elseif (strlen($codeInput) !== 6) {
            $errorMsg = 'Please enter the 6-digit verification code.';
        } elseif (!password_verify($codeInput, $pending['code_hash'])) {
            $_SESSION['password_reset_pending']['attempts'] = (int)$pending['attempts'] + 1;
            $remaining = max(0, 5 - (int)$_SESSION['password_reset_pending']['attempts']);
            $errorMsg = "Incorrect verification code. {$remaining} attempt(s) remaining.";
        } else {
            $_SESSION['password_reset_pending']['step'] = 'new_password';
            $pending = $_SESSION['password_reset_pending'];
            $successMsg = 'Code verified. Please enter your new password below.';
        }
    } elseif ($action === 'set_password' && $pending && ($pending['step'] ?? '') === 'new_password') {
        $newPass = $_POST['new_password'] ?? '';
        $confirmPass = $_POST['confirm_password'] ?? '';

        if (strlen($newPass) < 6) {
            $errorMsg = 'New password must be at least 6 characters long.';
        } elseif ($newPass !== $confirmPass) {
            $errorMsg = 'New password and confirmation do not match.';
        } else {
            $newHash = password_hash($newPass, PASSWORD_DEFAULT);
            $upd = $db->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
            $upd->execute([$newHash, (int)$pending['user_id']]);

            log_activity('PASSWORD_RESET', 'users', (int)$pending['user_id'], "User '{$pending['username']}' reset password via verification code");
            unset($_SESSION['password_reset_pending']);

            set_flash('success', 'Your password has been reset successfully. You can now sign in with your new password.');
            header('Location: login.php?open_login=1');
            exit;
        }
    }
}

$step = $pending['step'] ?? 'find_account';
$mailError = $pending['mail_error'] ?? '';
$secondsLeft = $pending ? max(0, (int)$pending['expires_at'] - time()) : 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password - <?= htmlspecialchars($clinicName) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@20..48,100..700,0..1,-50..200&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= $baseUrl ?>shared/shared.css?v=2">
    <link rel="stylesheet" href="login.css?v=32">
    <style>
        .fp-shell {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px 14px;
            background: linear-gradient(135deg, rgba(15, 23, 42, 0.72), rgba(109, 40, 217, 0.55)), url('<?= $baseUrl ?>assets/images/login_bg_hd.jpg') center/cover no-repeat fixed;
        }
        .fp-card {
            width: 100%;
            max-width: 440px;
            background: rgba(255, 255, 255, 0.96);
            backdrop-filter: blur(18px);
            border: 1px solid rgba(255, 255, 255, 0.8);
            border-radius: 22px;
            padding: 28px 24px;
            box-shadow: 0 24px 50px rgba(15, 23, 42, 0.25);
        }
        .fp-input {
            width: 100%;
            padding: 12px 14px;
            border: 1.5px solid #cbd5e1;
            border-radius: 12px;
            font-size: 14px;
            color: #0f172a;
            background: #ffffff;
            outline: none;
            box-sizing: border-box;
        }
        .fp-input:focus {
            border-color: #7c3aed;
            box-shadow: 0 0 0 4px rgba(124, 58, 237, 0.14);
        }
        .fp-code-input {
            text-align: center;
            font-size: 26px;
            font-weight: 800;
            letter-spacing: 10px;
            font-family: monospace;
            padding: 14px 12px;
            background: #faf8ff;
            border: 2px solid #ddd6fe;
            color: #1e1b4b;
        }
    </style>
</head>
<body>
<div class="fp-shell">
    <div class="fp-card">
        <div style="text-align:center; margin-bottom:20px;">
            <div style="width:52px; height:52px; border-radius:14px; background:#f3e8ff; color:#7c3aed; display:inline-flex; align-items:center; justify-content:center; margin-bottom:12px;">
                <span class="material-symbols-outlined" style="font-size:28px;">
                    <?= $step === 'new_password' ? 'lock_reset' : ($step === 'verify_code' ? 'mark_email_read' : 'key') ?>
                </span>
            </div>
            <h2 style="margin:0 0 6px; font-size:21px; font-weight:800; color:#1e1b4b;">
                <?= $step === 'new_password' ? 'Set New Password' : ($step === 'verify_code' ? 'Enter Verification Code' : 'Forgot Password') ?>
            </h2>
            <p style="margin:0; font-size:13px; color:#475569; line-height:1.5;">
                <?php if ($step === 'find_account'): ?>
                    Enter your registered <strong>Gmail / Email</strong> or <strong>Mobile Number</strong> to receive a 6-digit reset code.
                <?php elseif ($step === 'verify_code'): ?>
                    We sent a 6-digit reset code to <strong style="color:#6d28d9;"><?= htmlspecialchars($pending['masked_email']) ?></strong>.
                <?php else: ?>
                    Create a new password for <strong style="color:#6d28d9;"><?= htmlspecialchars($pending['full_name']) ?></strong>.
                <?php endif; ?>
            </p>
        </div>

        <?php if ($mailError !== '' && $step === 'verify_code'): ?>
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

        <?php if ($step === 'find_account'): ?>
            <form method="POST" action="forgot_password.php" style="margin-bottom:16px;">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="find_account">
                <label for="identifier" style="display:block; font-size:12px; font-weight:700; color:#334155; margin-bottom:6px;">
                    Gmail / Email Address or Mobile Number
                </label>
                <input type="text"
                       id="identifier"
                       name="identifier"
                       class="fp-input"
                       placeholder="e.g. yourname@gmail.com or 09171234567"
                       required
                       autofocus>
                <button type="submit" class="portal-btn-primary" style="width:100%; justify-content:center; margin-top:16px; padding:12px 16px;">
                    <span class="material-symbols-outlined">send</span>
                    <span>Send Verification Code</span>
                </button>
            </form>
        <?php elseif ($step === 'verify_code'): ?>
            <form method="POST" action="forgot_password.php" style="margin-bottom:14px;">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="verify_code">
                <label for="verificationCode" style="display:block; font-size:12px; font-weight:700; color:#334155; margin-bottom:8px; text-align:center;">
                    Enter 6-Digit Code
                </label>
                <input type="text"
                       id="verificationCode"
                       name="verification_code"
                       class="fp-input fp-code-input"
                       inputmode="numeric"
                       autocomplete="one-time-code"
                       pattern="[0-9]{6}"
                       maxlength="6"
                       placeholder="000000"
                       required
                       autofocus>
                <div style="text-align:center; font-size:11px; color:#64748b; margin-top:8px;">
                    Code expires in <span id="fpCountdown" style="font-weight:700; color:#6d28d9;"><?= gmdate('i:s', $secondsLeft) ?></span>
                </div>
                <button type="submit" class="portal-btn-primary" style="width:100%; justify-content:center; margin-top:16px; padding:12px 16px;">
                    <span class="material-symbols-outlined">verified_user</span>
                    <span>Verify Code</span>
                </button>
            </form>
            <div style="display:flex; align-items:center; justify-content:space-between; gap:10px; flex-wrap:wrap; margin-bottom:12px;">
                <form method="POST" action="forgot_password.php" style="margin:0;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="resend_code">
                    <button type="submit" style="background:none; border:none; color:#7c3aed; font-size:12px; font-weight:700; cursor:pointer; padding:4px 0;">
                        Resend Code
                    </button>
                </form>
                <a href="forgot_password.php?reset=1" style="font-size:12px; color:#64748b; font-weight:600; text-decoration:none;">
                    Use another email / mobile
                </a>
            </div>
        <?php else: ?>
            <form method="POST" action="forgot_password.php" style="margin-bottom:16px;">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="set_password">
                <div style="margin-bottom:12px;">
                    <label for="newPassword" style="display:block; font-size:12px; font-weight:700; color:#334155; margin-bottom:6px;">
                        New Password (min. 6 characters)
                    </label>
                    <input type="password"
                           id="newPassword"
                           name="new_password"
                           class="fp-input"
                           minlength="6"
                           placeholder="Enter new password"
                           required
                           autofocus>
                </div>
                <div style="margin-bottom:16px;">
                    <label for="confirmPassword" style="display:block; font-size:12px; font-weight:700; color:#334155; margin-bottom:6px;">
                        Confirm New Password
                    </label>
                    <input type="password"
                           id="confirmPassword"
                           name="confirm_password"
                           class="fp-input"
                           minlength="6"
                           placeholder="Re-enter new password"
                           required>
                </div>
                <button type="submit" class="portal-btn-primary" style="width:100%; justify-content:center; padding:12px 16px;">
                    <span class="material-symbols-outlined">check_circle</span>
                    <span>Save New Password</span>
                </button>
            </form>
        <?php endif; ?>

        <div style="border-top:1px solid #e2e8f0; padding-top:14px; text-align:center;">
            <a href="login.php" style="font-size:12px; color:#64748b; font-weight:600; text-decoration:none;">
                &larr; Back to Sign In
            </a>
        </div>
    </div>
</div>
<?php if ($step === 'verify_code'): ?>
<script>
(function() {
    var secs = <?= (int)$secondsLeft ?>;
    var el = document.getElementById('fpCountdown');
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
</body>
</html>
