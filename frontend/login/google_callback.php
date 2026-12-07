<?php
/**
 * Google OAuth 2.0 Callback Handler
 * Location: dental_clinic/frontend/login/google_callback.php
 */
require_once __DIR__ . '/../../backend/config/session.php';
require_once __DIR__ . '/../../backend/config/database.php';
require_once __DIR__ . '/../../backend/config/google.php';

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

        // Regenerate session and log in patient
        session_regenerate_id(true);
        $_SESSION['user_id']    = $existingUser['id'];
        $_SESSION['username']   = $existingUser['username'];
        $_SESSION['full_name']  = $existingUser['full_name'];
        $_SESSION['email']      = $existingUser['email'];
        $_SESSION['role']       = 'Patient';
        $_SESSION['patient_id'] = $pt ? (int)$pt['id'] : null;
        $_SESSION['status']     = $existingUser['status'];
        $_SESSION['show_patient_terms_on_login'] = true;

        log_activity('GOOGLE_LOGIN', 'users', $existingUser['id'], "Patient '{$existingUser['username']}' logged in via Google OAuth");
        set_flash('success', "Welcome back, {$existingUser['full_name']}!");
        header("Location: ../patient/appointments/appointments.php");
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

        // Link existing Patient account to Google identity
        $db->prepare("
            UPDATE users 
            SET google_id = ?, auth_provider = 'google', email_verified_at = IFNULL(email_verified_at, NOW())
            WHERE id = ?
        ")->execute([$googleSub, $userByEmail['id']]);

        // Link patient profile if not already linked
        $ptStmt = $db->prepare("SELECT id, user_id FROM patients WHERE email = ? OR user_id = ? LIMIT 1");
        $ptStmt->execute([$email, $userByEmail['id']]);
        $pt = $ptStmt->fetch();
        if ($pt && empty($pt['user_id'])) {
            $db->prepare("UPDATE patients SET user_id = ? WHERE id = ?")->execute([$userByEmail['id'], $pt['id']]);
        }

        session_regenerate_id(true);
        $_SESSION['user_id']    = $userByEmail['id'];
        $_SESSION['username']   = $userByEmail['username'];
        $_SESSION['full_name']  = $userByEmail['full_name'];
        $_SESSION['email']      = $userByEmail['email'];
        $_SESSION['role']       = 'Patient';
        $_SESSION['patient_id'] = $pt ? (int)$pt['id'] : null;
        $_SESSION['status']     = $userByEmail['status'];
        $_SESSION['show_patient_terms_on_login'] = true;

        log_activity('GOOGLE_ACCOUNT_LINK', 'users', $userByEmail['id'], "Linked existing patient account with Google identity (sub: {$googleSub})");
        set_flash('success', "Google account successfully linked! Welcome back, {$userByEmail['full_name']}.");
        header("Location: ../patient/appointments/appointments.php");
        exit;
    }

    // 8. Brand new patient: Store verified Google profile and prompt onboarding
    // to collect required clinic demographic fields (contact number, DOB, gender, address)
    $_SESSION['google_pending_profile'] = [
        'sub'        => $googleSub,
        'email'      => $email,
        'full_name'  => $fullName ?: ($firstName . ' ' . $lastName),
        'first_name' => $firstName ?: $fullName,
        'last_name'  => $lastName ?: 'Patient',
    ];

    header("Location: google_onboarding.php");
    exit;

} catch (Exception $e) {
    set_flash('error', 'Google Authentication Error: ' . $e->getMessage());
    header("Location: login.php");
    exit;
}
