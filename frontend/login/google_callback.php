<?php
/**
 * Google OAuth 2.0 Callback Handler
 * Location: dental_clinic/frontend/login/google_callback.php
 */
require_once __DIR__ . '/../../backend/config/session.php';
require_once __DIR__ . '/../../backend/config/database.php';
require_once __DIR__ . '/../../backend/config/google.php';
require_once __DIR__ . '/../../backend/config/mailer.php';

$baseUrl = get_base_url();

// 1. Check for errors returned by Google
if (isset($_GET['error'])) {
    $err = htmlspecialchars($_GET['error']);
    set_flash('error', "Google authentication was cancelled or rejected ($err).");
    header("Location: login.php");
    exit;
}

// 2. Validate CSRF state parameter
$state = $_GET['state'] ?? '';
$sessionState = $_SESSION['oauth_state'] ?? '';
unset($_SESSION['oauth_state']);

if (empty($state) || empty($sessionState) || !hash_equals($sessionState, $state)) {
    set_flash('error', 'Security check failed: OAuth state parameter mismatch. Please try signing in again.');
    header("Location: login.php");
    exit;
}

// 3. Ensure authorization code is present
$code = $_GET['code'] ?? '';
if (empty($code)) {
    set_flash('error', 'No authorization code received from Google.');
    header("Location: login.php");
    exit;
}

try {
    // 4. Exchange authorization code for tokens
    $tokenData = exchange_google_code($code);
    $accessToken = $tokenData['access_token'] ?? '';

    if (empty($accessToken)) {
        throw new Exception("Invalid access token returned from Google.");
    }

    // 5. Fetch verified Google userinfo profile
    $profile = fetch_google_userinfo($accessToken);
    $googleSub = trim($profile['sub'] ?? '');
    $email     = strtolower(trim($profile['email'] ?? ''));
    $fullName  = trim($profile['name'] ?? '');
    $firstName = trim($profile['given_name'] ?? '');
    $lastName  = trim($profile['family_name'] ?? '');

    if (empty($googleSub) || empty($email)) {
        throw new Exception("Unable to retrieve verified subject ID or email from Google profile.");
    }

    $db = getDB();

    // 6. Check if user already exists by google_id
    $stmtGoogle = $db->prepare("SELECT * FROM users WHERE google_id = ? LIMIT 1");
    $stmtGoogle->execute([$googleSub]);
    $existingUser = $stmtGoogle->fetch();

    if ($existingUser) {
        // Enforce role isolation: do not permit staff account login via patient Google flow
        if ($existingUser['role'] !== 'Patient') {
            set_flash('error', "Security Notice: Account '{$existingUser['username']}' has a staff role ({$existingUser['role']}). Clinic staff must use their official staff username and password to log in.");
            header("Location: login.php");
            exit;
        }

        if ($existingUser['status'] !== 'Active') {
            set_flash('error', "Account Suspended: Your patient account has been deactivated. Please contact the clinic.");
            header("Location: login.php");
            exit;
        }

        // Retrieve linked patient profile ID
        $ptStmt = $db->prepare("SELECT id FROM patients WHERE user_id = ? OR email = ? LIMIT 1");
        $ptStmt->execute([$existingUser['id'], $existingUser['email']]);
        $pt = $ptStmt->fetch();

        $code = sprintf('%06d', random_int(0, 999999));
        $mailRes = send_google_login_code_email($existingUser['email'], $existingUser['full_name'], $code);

        session_regenerate_id(true);
        $_SESSION['google_2fa_pending'] = [
            'flow'         => 'existing_user',
            'user_id'      => (int)$existingUser['id'],
            'username'     => $existingUser['username'],
            'full_name'    => $existingUser['full_name'],
            'email'        => $existingUser['email'],
            'patient_id'   => $pt ? (int)$pt['id'] : null,
            'status'       => $existingUser['status'],
            'code_hash'    => password_hash($code, PASSWORD_DEFAULT),
            'expires_at'   => time() + 600,
            'attempts'     => 0,
            'last_sent_at' => time(),
            'mail_error'   => !empty($mailRes['sent']) ? '' : ($mailRes['error'] ?? 'Failed to send verification email.'),
        ];

        session_write_close();
        header("Location: google_verify.php");
        exit;
    }

    // 7. Check if user already exists by verified email address
    $stmtEmail = $db->prepare("SELECT * FROM users WHERE email = ? LIMIT 1");
    $stmtEmail->execute([$email]);
    $userByEmail = $stmtEmail->fetch();

    if ($userByEmail) {
        // Enforce anti-hijacking: NEVER auto-link or demote staff accounts!
        if ($userByEmail['role'] !== 'Patient') {
            set_flash('error', "Security Notice: The email '{$email}' belongs to an existing clinic staff account ({$userByEmail['role']}). Staff accounts cannot be accessed or converted via Google Patient sign-in.");
            header("Location: login.php");
            exit;
        }

        if ($userByEmail['status'] !== 'Active') {
            set_flash('error', "Account Suspended: Your patient account has been deactivated. Please contact the clinic.");
            header("Location: login.php");
            exit;
        }

        $ptStmt = $db->prepare("SELECT id, user_id FROM patients WHERE email = ? OR user_id = ? LIMIT 1");
        $ptStmt->execute([$email, $userByEmail['id']]);
        $pt = $ptStmt->fetch();

        $code = sprintf('%06d', random_int(0, 999999));
        $mailRes = send_google_login_code_email($userByEmail['email'], $userByEmail['full_name'], $code);

        session_regenerate_id(true);
        $_SESSION['google_2fa_pending'] = [
            'flow'         => 'link_email',
            'google_sub'   => $googleSub,
            'user_id'      => (int)$userByEmail['id'],
            'username'     => $userByEmail['username'],
            'full_name'    => $userByEmail['full_name'],
            'email'        => $userByEmail['email'],
            'patient_id'   => $pt ? (int)$pt['id'] : null,
            'status'       => $userByEmail['status'],
            'code_hash'    => password_hash($code, PASSWORD_DEFAULT),
            'expires_at'   => time() + 600,
            'attempts'     => 0,
            'last_sent_at' => time(),
            'mail_error'   => !empty($mailRes['sent']) ? '' : ($mailRes['error'] ?? 'Failed to send verification email.'),
        ];

        session_write_close();
        header("Location: google_verify.php");
        exit;
    }

    // 8. Brand new patient: verify real-time code sent to Gmail before onboarding
    $displayName = $fullName ?: trim($firstName . ' ' . $lastName);
    $code = sprintf('%06d', random_int(0, 999999));
    $mailRes = send_google_login_code_email($email, $displayName, $code);

    session_regenerate_id(true);
    $_SESSION['google_2fa_pending'] = [
        'flow'         => 'onboarding',
        'email'        => $email,
        'full_name'    => $displayName,
        'profile'      => [
            'sub'        => $googleSub,
            'email'      => $email,
            'full_name'  => $displayName,
            'first_name' => $firstName ?: $fullName,
            'last_name'  => $lastName ?: 'Patient',
        ],
        'code_hash'    => password_hash($code, PASSWORD_DEFAULT),
        'expires_at'   => time() + 600,
        'attempts'     => 0,
        'last_sent_at' => time(),
        'mail_error'   => !empty($mailRes['sent']) ? '' : ($mailRes['error'] ?? 'Failed to send verification email.'),
    ];

    session_write_close();
    header("Location: google_verify.php");
    exit;

} catch (Exception $e) {
    set_flash('error', 'Google Authentication Error: ' . $e->getMessage());
    header("Location: login.php");
    exit;
}
