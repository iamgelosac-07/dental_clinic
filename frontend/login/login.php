<?php
/**
 * Admin Login & Authentication Module
 * Location: dental_clinic/frontend/login/login.php
 */
require_once __DIR__ . '/../../backend/config/session.php';
require_once __DIR__ . '/../../backend/config/database.php';

$baseUrl = get_base_url();

// If already logged in, redirect straight to appropriate dashboard
if (!empty($_SESSION['user_id'])) {
    if (($_SESSION['role'] ?? '') === 'Receptionist') {
        header("Location: " . $baseUrl . "receptionist/dashboard/dashboard.php");
        exit;
    } elseif (($_SESSION['role'] ?? '') === 'Cashier') {
        header("Location: " . $baseUrl . "cashier/dashboard/dashboard.php");
        exit;
    } elseif (($_SESSION['role'] ?? '') === 'Patient') {
        header("Location: " . $baseUrl . "patient/appointments/appointments.php");
        exit;
    } elseif (($_SESSION['role'] ?? '') === 'Admin') {
        header("Location: " . $baseUrl . "admin/dashboard/dashboard.php");
        exit;
    }
}

$errorMessage = '';
$successMessage = '';

if ($flash = get_flash()) {
    if (($flash['type'] ?? '') === 'success') {
        $successMessage = $flash['message'] ?? '';
    } else {
        $errorMessage = $flash['message'] ?? '';
    }
}

if (isset($_GET['error']) && $_GET['error'] === 'inactive') {
    $errorMessage = 'Your account has been deactivated. Please contact clinic management.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $loginInput = trim($_POST['login_input'] ?? '');
    $password = $_POST['password'] ?? '';

    if (empty($loginInput) || empty($password)) {
        $errorMessage = 'Please enter your username/email and password.';
    } elseif (strlen($loginInput) > 60) {
        $errorMessage = 'Username or email must be at most 60 characters in length.';
    } elseif (strlen($password) > 30) {
        $errorMessage = 'Password must be at most 30 characters in length.';
    } else {
        try {
            $db = getDB();
            $stmt = $db->prepare("
                SELECT id, full_name, username, email, contact_number, password_hash, role, status
                FROM users
                WHERE username = ? OR email = ?
                LIMIT 1
            ");
            $stmt->execute([$loginInput, $loginInput]);
            $user = $stmt->fetch();

            if ($user && password_verify($password, $user['password_hash'])) {
                if (!in_array($user['role'], ['Admin', 'Receptionist', 'Cashier', 'Patient'])) {
                    $errorMessage = 'Access Restricted: Your user account role is not authorized for portal login.';
                    log_activity('LOGIN_DENIED_ROLE', 'users', $user['id'], "Non-authorized role ({$user['role']}) attempted login.");
                } elseif ($user['status'] !== 'Active') {
                    $errorMessage = 'Account Inactive: Your account has been suspended or deactivated.';
                    log_activity('LOGIN_DENIED_INACTIVE', 'users', $user['id'], "Inactive user attempted login.");
                } else {
                    session_regenerate_id(true);
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['username'] = $user['username'];
                    $_SESSION['full_name'] = $user['full_name'];
                    $_SESSION['email'] = $user['email'];
                    $_SESSION['role'] = $user['role'];
                    $_SESSION['status'] = $user['status'];

                    // If Patient, fetch associated patient profile ID and trigger Terms & Conditions notice on sign-in
                    if ($user['role'] === 'Patient') {
                        $ptStmt = $db->prepare("SELECT id FROM patients WHERE user_id = ? OR email = ? LIMIT 1");
                        $ptStmt->execute([$user['id'], $user['email']]);
                        $pt = $ptStmt->fetch();
                        $_SESSION['patient_id'] = $pt ? (int)$pt['id'] : null;
                        $_SESSION['show_patient_terms_on_login'] = true;
                    }

                    // Handle Remember Me (sets cookie for 30 days)
                    if (!empty($_POST['remember_me'])) {
                        setcookie('remember_user', $user['username'], time() + (86400 * 30), "/");
                    } else {
                        setcookie('remember_user', '', time() - 3600, "/");
                    }

                    log_activity('USER_LOGIN', 'users', $user['id'], "{$user['role']} user '{$user['username']}' logged in successfully.");

                    set_flash('success', "Welcome back, {$user['full_name']}!");
                    if ($user['role'] === 'Receptionist') {
                        header("Location: " . $baseUrl . "receptionist/dashboard/dashboard.php");
                    } elseif ($user['role'] === 'Cashier') {
                        header("Location: " . $baseUrl . "cashier/dashboard/dashboard.php");
                    } elseif ($user['role'] === 'Patient') {
                        header("Location: " . $baseUrl . "patient/appointments/appointments.php");
                    } else {
                        header("Location: " . $baseUrl . "admin/dashboard/dashboard.php");
                    }
                    exit;
                }
            } else {
                $errorMessage = 'Invalid username/email or password.';
                log_activity('LOGIN_FAILED', 'users', null, "Failed login attempt for identifier: {$loginInput}");
            }
        } catch (Exception $e) {
            $errorMessage = 'Authentication system error: ' . $e->getMessage();
        }
    }
}

$clinicName = get_clinic_setting('clinic_name', 'D.O.C Clinic');
$clinicPhoneSetting = get_clinic_setting('clinic_phone', '09171404904');
$clinicEmailSetting = get_clinic_setting('clinic_email', 'DocDentalClinic@gmail.com');
$initialLoginValue = $_POST['login_input'] ?? ($_COOKIE['remember_user'] ?? '');

// Dynamic Contact Number & Email from active Dentist/Admin record, with clinic_settings fallback
$contactPhone = '';
$contactEmail = '';
try {
    $cDb = getDB();
    $contactRow = $cDb->query("
        SELECT contact_number, email
        FROM users
        WHERE role IN ('Dentist', 'Admin') AND status = 'Active'
        ORDER BY FIELD(role, 'Dentist', 'Admin'), id ASC
        LIMIT 1
    ")->fetch(PDO::FETCH_ASSOC);
    if ($contactRow) {
        $contactPhone = trim($contactRow['contact_number'] ?? '');
        $contactEmail = trim($contactRow['email'] ?? '');
    }
} catch (Exception $e) {}
if ($contactPhone === '') {
    $contactPhone = $clinicPhoneSetting !== '' ? $clinicPhoneSetting : '09171404904';
}
if ($contactEmail === '') {
    $contactEmail = $clinicEmailSetting !== '' ? $clinicEmailSetting : 'DocDentalClinic@gmail.com';
}

$autoOpenLoginModal = (!empty($errorMessage) || !empty($successMessage) || isset($_GET['signin']) || isset($_GET['open_login']));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign in - <?= htmlspecialchars($clinicName) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@20..48,100..700,0..1,-50..200&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= $baseUrl ?>shared/shared.css?v=2">
    <!-- Module-Specific Stylesheet -->
    <link rel="stylesheet" href="login.css?v=32">
</head>
<body class="login-portal-body">

<!-- Sticky Frosted-Glass Top Navigation Bar -->
<header class="portal-navbar">
    <div class="portal-navbar-inner">
        <nav class="portal-nav-links" aria-label="Primary Navigation">
            <a href="#home" class="portal-nav-link">Home</a>
            <a href="services.php" class="portal-nav-link">Dental Services</a>
            <a href="clinic_info.php" class="portal-nav-link">Clinic &amp; Dentist Info</a>
            <a href="#" onclick="openPatientTermsModal(); return false;" class="portal-nav-link">Terms &amp; Conditions</a>
        </nav>

        <div class="portal-nav-actions">
            <button type="button" class="portal-btn-primary" id="openLoginModalBtn">
                <span class="material-symbols-outlined">login</span>
                <span>Sign In</span>
            </button>
            <a href="register.php" class="portal-btn-outline">Create Patient Account</a>
        </div>

        <button type="button" class="portal-mobile-toggle" id="mobileNavToggle" aria-label="Toggle navigation menu" aria-expanded="false">
            <span class="material-symbols-outlined" id="mobileNavIcon">menu</span>
        </button>
    </div>

    <!-- Mobile Navigation Drawer -->
    <div class="portal-mobile-drawer" id="mobileNavDrawer">
        <a href="#home" class="portal-mobile-link">Home</a>
        <a href="services.php" class="portal-mobile-link">Dental Services</a>
        <a href="clinic_info.php" class="portal-mobile-link">Clinic &amp; Dentist Info</a>
        <a href="#" onclick="openPatientTermsModal(); return false;" class="portal-mobile-link">Terms &amp; Conditions</a>
        <div class="portal-mobile-actions">
            <button type="button" class="portal-btn-primary" id="mobileOpenLoginBtn">
                <span class="material-symbols-outlined">login</span>
                <span>Sign In</span>
            </button>
            <a href="register.php" class="portal-btn-outline">Create Patient Account</a>
        </div>
    </div>
</header>

<main class="portal-main-content portal-home-main">
    <!-- Hero Section -->
    <section id="home" class="portal-hero-section portal-hero-centered portal-hero-wide">
        <div class="portal-hero-card portal-hero-split-card">
            <div class="portal-hero-top-row">
                <div class="portal-hero-heading-col">
                    <div class="portal-hero-badge">
                        <span class="material-symbols-outlined">verified</span>
                        <span>Trusted Dental Care &amp; Online Scheduling</span>
                    </div>
                    <h1 class="portal-hero-title portal-hero-title-lg">Welcome to <?= htmlspecialchars($clinicName) ?></h1>
                    <p class="portal-hero-subtitle">
                        Comprehensive, gentle dental care for your whole family. Browse our clinic treatments, check our specialist schedule, and sign in to book your next visit.
                    </p>
                </div>

                <div class="portal-hero-logo-col">
                    <div class="portal-hero-logo-box">
                        <img src="<?= $baseUrl ?>assets/images/doc_clinic_logo.png?v=2"
                             alt="<?= htmlspecialchars($clinicName) ?> Logo"
                             class="portal-hero-logo-img">
                    </div>
                </div>
            </div>

            <div class="portal-hero-cta">
                <button type="button" class="portal-btn-primary portal-btn-lg" id="heroBookBtn">
                    <span class="material-symbols-outlined">calendar_add_on</span>
                    <span>Book an Appointment</span>
                </button>
            </div>

            <div class="portal-welcome-conversation">
                <span class="material-symbols-outlined">waving_hand</span>
                <p>
                    <strong>Warmest welcome to our clinic!</strong> We&rsquo;re glad you&rsquo;re here. Whether you&rsquo;re coming in for a routine check-up or a specialized smile treatment, our team is ready to make your visit comfortable and stress-free.
                </p>
            </div>
        </div>
    </section>
</main>

<!-- Centered Login Modal Overlay -->
<div class="login-modal-overlay <?= $autoOpenLoginModal ? 'active' : '' ?>" id="loginModalOverlay" role="dialog" aria-modal="true" aria-labelledby="loginModalTitle">
    <div class="login-card-container login-modal-card">
        <button type="button" class="login-modal-close" id="closeLoginModalBtn" aria-label="Close sign in dialog" title="Close">
            <span class="material-symbols-outlined">close</span>
        </button>

        <div class="login-brand-header">
            <div class="login-logo-circle" style="width:68px;height:76px;background:transparent;border:none;padding:0;overflow:visible;margin:0 auto 6px;display:flex;align-items:center;justify-content:center;">
                <img src="<?= $baseUrl ?>assets/images/doc_clinic_logo.png?v=2" alt="<?= htmlspecialchars($clinicName) ?> Logo" width="66" height="74" style="width:66px;height:74px;max-width:66px;max-height:74px;object-fit:contain;display:block;">
            </div>
            <h2 id="loginModalTitle"><?= htmlspecialchars($clinicName) ?></h2>
            <p>Patient Records &amp; Scheduling System</p>
        </div>

        <?php if (!empty($errorMessage)): ?>
            <div class="login-alert login-alert-danger">
                <span class="material-symbols-outlined">error</span>
                <span><?= htmlspecialchars($errorMessage) ?></span>
            </div>
        <?php endif; ?>

        <?php if (!empty($successMessage)): ?>
            <div class="login-alert login-alert-success">
                <span class="material-symbols-outlined">check_circle</span>
                <span><?= htmlspecialchars($successMessage) ?></span>
            </div>
        <?php endif; ?>

        <form method="POST" action="login.php" id="loginForm" autocomplete="off">
            <?= csrf_field() ?>

            <div class="form-group">
                <label class="form-label" for="loginInput">Username or Email</label>
                <div class="search-input-wrapper" style="min-width:100%;">
                    <span class="material-symbols-outlined">person</span>
                    <input type="text"
                           id="loginInput"
                           name="login_input"
                           class="form-control search-input"
                           placeholder="Enter username or email"
                           maxlength="60"
                           value="<?= htmlspecialchars($initialLoginValue) ?>"
                           required>
                </div>
            </div>

            <div class="form-group" style="margin-bottom:6px;">
                <label class="form-label" for="passwordInput">Password</label>
                <div class="password-input-group">
                    <input type="password"
                           id="passwordInput"
                           name="password"
                           class="form-control"
                           placeholder="Enter password"
                           maxlength="30"
                           value=""
                           autocomplete="off"
                           required>
                    <button type="button" class="toggle-password-btn" id="togglePasswordBtn" title="Show password">
                        <span class="material-symbols-outlined" id="passwordToggleIcon">visibility</span>
                    </button>
                </div>
            </div>

            <div class="login-remember-forgot">
                <label>
                    <input type="checkbox" name="remember_me" value="1" <?= isset($_COOKIE['remember_user']) ? 'checked' : '' ?>>
                    <span>Remember Me</span>
                </label>
                <a href="forgot_password.php">Forgot Password?</a>
            </div>

            <button type="submit" class="login-submit-btn" id="loginSubmitBtn">
                <span class="material-symbols-outlined">lock_open</span>
                <span>Sign in</span>
            </button>

            <!-- Visual Separator -->
            <div class="login-separator">
                <span>OR</span>
            </div>

            <!-- Google OAuth 2.0 Sign In Button -->
            <a href="google_auth.php" class="google-signin-btn" id="googleSignInBtn" title="Sign in with your Google account">
                <svg class="google-icon-svg" viewBox="0 0 24 24">
                    <path fill="#4285F4" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z"/>
                    <path fill="#34A853" d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z"/>
                    <path fill="#FBBC05" d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.06H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.94l2.85-2.22.81-.63z"/>
                    <path fill="#EA4335" d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.06l3.66 2.84c.87-2.6 3.3-4.52 6.16-4.52z"/>
                </svg>
                <span>Continue with Google</span>
            </a>

            <!-- Patient Registration Prompt -->
            <div class="register-prompt-box">
                <span>New patient?</span>
                <a href="register.php">Create Patient Account</a>
            </div>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../shared/terms_conditions_modal.php'; ?>
<?php if (!$autoOpenLoginModal): ?>
<script>
document.addEventListener('DOMContentLoaded', function() {
    if (!sessionStorage.getItem('doc_landing_terms_shown') && typeof openPatientTermsModal === 'function') {
        sessionStorage.setItem('doc_landing_terms_shown', '1');
        openPatientTermsModal();
    }
});
</script>
<?php endif; ?>
<!-- Module-Specific Script -->
<script src="login.js?v=18"></script>
</body>
</html>
