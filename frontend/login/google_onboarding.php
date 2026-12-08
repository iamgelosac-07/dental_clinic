<?php
/**
 * First-Time Google Sign-In Patient Profile Onboarding
 * Location: dental_clinic/frontend/login/google_onboarding.php
 */
require_once __DIR__ . '/../../backend/config/session.php';
require_once __DIR__ . '/../../backend/config/database.php';

$baseUrl = get_base_url();

if (empty($_SESSION['google_pending_profile'])) {
    header("Location: login.php");
    exit;
}

$googleProfile = $_SESSION['google_pending_profile'];
$db = getDB();
$errorMessage = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $firstName     = mb_substr(trim($_POST['first_name'] ?? ''), 0, 20);
    $middleName    = mb_substr(trim($_POST['middle_name'] ?? ''), 0, 20);
    $lastName      = mb_substr(trim($_POST['last_name'] ?? ''), 0, 20);
    $contactNumber = preg_replace('/\D+/', '', trim($_POST['contact_number'] ?? ''));
    $dob           = $_POST['date_of_birth'] ?? '';
    $gender        = $_POST['gender'] ?? '';
    $address       = mb_substr(trim($_POST['address'] ?? ''), 0, 75);
    $agreeTerms    = isset($_POST['agree_terms']);

    $fullName = trim($firstName . ($middleName !== '' ? ' ' . $middleName : '') . ' ' . $lastName);

    if (empty($firstName) || empty($lastName) || empty($contactNumber) || empty($dob) || !in_array($gender, ['Male', 'Female', 'Other'], true) || empty($address)) {
        $errorMessage = 'Please complete all required clinic profile fields (including First Name, Last Name, and Sex / Gender).';
    } elseif (strlen($contactNumber) !== 11) {
        $errorMessage = 'Contact / Mobile Number must be exactly 11 digits (numbers only).';
    } elseif (!$agreeTerms) {
        $errorMessage = 'You must agree to the clinic Privacy Notice and Terms of Service.';
    } else {
        $db->beginTransaction();
        try {
            $year = date('Y');
            $ptCount = (int)$db->query("SELECT COUNT(*) FROM patients")->fetchColumn() + 1;
            $patientCode = sprintf("PT-%s-%04d", $year, $ptCount);

            // Generate clean unique username based on Google email
            $baseUsername = strtolower(preg_replace('/[^a-zA-Z0-9_\.]/', '', explode('@', $googleProfile['email'])[0]));
            if (strlen($baseUsername) < 3) $baseUsername = 'patient.' . rand(1000, 9999);
            $username = $baseUsername;
            $chkUser = $db->prepare("SELECT id FROM users WHERE username = ?");
            $chkUser->execute([$username]);
            if ($chkUser->fetch()) {
                $username = $baseUsername . '.' . rand(100, 999);
            }

            // 1. Create user account with Patient role
            $stmtUser = $db->prepare("
                INSERT INTO users (
                    full_name, username, email, contact_number, password_hash, 
                    google_id, auth_provider, email_verified_at, role, status
                ) VALUES (?, ?, ?, ?, NULL, ?, 'google', NOW(), 'Patient', 'Active')
            ");
            $stmtUser->execute([
                $fullName,
                $username,
                $googleProfile['email'],
                $contactNumber,
                $googleProfile['sub']
            ]);
            $newUserId = (int)$db->lastInsertId();

            // 2. Create patient clinical record linked to user_id
            $stmtPt = $db->prepare("
                INSERT INTO patients (
                    patient_code, user_id, first_name, middle_name, last_name, 
                    date_of_birth, gender, contact_number, email, address, is_archived, created_by
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?)
            ");
            $stmtPt->execute([
                $patientCode,
                $newUserId,
                $firstName,
                $middleName !== '' ? $middleName : null,
                $lastName,
                $dob,
                $gender,
                $contactNumber,
                $googleProfile['email'],
                $address,
                $newUserId
            ]);
            $newPatientId = (int)$db->lastInsertId();

            // 3. Create default medical history record
            $stmtMh = $db->prepare("
                INSERT INTO medical_histories (patient_id, allergies, existing_conditions)
                VALUES (?, 'None reported', 'None reported')
            ");
            $stmtMh->execute([$newPatientId]);

            $db->commit();

            log_activity('GOOGLE_REGISTER', 'users', $newUserId, "New patient registered via Google OAuth: {$googleProfile['email']} ({$patientCode})");

            unset($_SESSION['google_pending_profile']);

            // Establish secure session
            session_regenerate_id(true);
            $_SESSION['user_id']    = $newUserId;
            $_SESSION['username']   = $username;
            $_SESSION['full_name']  = $fullName;
            $_SESSION['email']      = $googleProfile['email'];
            $_SESSION['role']       = 'Patient';
            $_SESSION['patient_id'] = $newPatientId;
            $_SESSION['status']     = 'Active';
            $_SESSION['show_patient_terms_on_login'] = true;

            set_flash('success', "Welcome to the Clinic Portal, {$fullName}! Your patient account ({$patientCode}) has been successfully created.");
            header("Location: ../patient/appointments/appointments.php");
            exit;

        } catch (Exception $e) {
            $db->rollBack();
            $errorMessage = 'Onboarding registration error: ' . $e->getMessage();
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
    <title>Complete Patient Profile - <?= htmlspecialchars($clinicName) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@20..48,100..700,0..1,-50..200&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= $baseUrl ?>shared/shared.css">
    <link rel="stylesheet" href="login.css?v=19">
    <style>
        .onboarding-name-grid {
            display: grid;
            grid-template-columns: 1fr 1fr 1fr;
            gap: 10px;
        }
        .onboarding-meta-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px;
        }
        @media (max-width: 560px) {
            .onboarding-name-grid,
            .onboarding-meta-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body class="login-page-body" style="overflow-y: auto;">

<div class="login-card-container" style="max-width: 540px;">
    <div class="login-brand-header" style="margin-bottom: 20px;">
        <div class="login-logo-circle" style="width:104px;height:120px;background:transparent;border:none;padding:0;overflow:visible;margin:0 auto 12px;display:flex;align-items:center;justify-content:center;">
            <img src="<?= $baseUrl ?>assets/images/doc_clinic_logo.png?v=2" alt="<?= htmlspecialchars($clinicName) ?> Logo" width="100" height="116" style="width:100px;height:116px;max-width:100px;max-height:116px;object-fit:contain;display:block;">
        </div>
        <h2>Complete Your Patient Profile</h2>
        <p>Google Verified: <strong><?= htmlspecialchars($googleProfile['email']) ?></strong></p>
    </div>

    <?php if (!empty($errorMessage)): ?>
        <div class="login-alert login-alert-danger">
            <span class="material-symbols-outlined">error</span>
            <span><?= htmlspecialchars($errorMessage) ?></span>
        </div>
    <?php endif; ?>

    <form method="POST" action="google_onboarding.php">
        <?= csrf_field() ?>

        <div style="background:#f0fdf4; border:1px solid #bbf7d0; border-radius:10px; padding:12px 14px; margin-bottom:18px; font-size:13px; color:#166534; display:flex; align-items:center; gap:10px;">
            <span class="material-symbols-outlined" style="color:#16a34a;">check_circle</span>
            <div>Authenticated as <strong><?= htmlspecialchars($googleProfile['full_name']) ?></strong>. Please provide your contact details for appointments.</div>
        </div>

        <div class="onboarding-name-grid">
            <div class="form-group">
                <label class="form-label">First Name *</label>
                <input type="text" name="first_name" class="form-control" maxlength="20" placeholder="First Name" required value="<?= htmlspecialchars(mb_substr($_POST['first_name'] ?? ($googleProfile['first_name'] ?? ''), 0, 20)) ?>">
            </div>

            <div class="form-group">
                <label class="form-label">Middle Name</label>
                <input type="text" name="middle_name" class="form-control" maxlength="20" placeholder="Optional" value="<?= htmlspecialchars(mb_substr($_POST['middle_name'] ?? '', 0, 20)) ?>">
            </div>

            <div class="form-group">
                <label class="form-label">Last Name *</label>
                <input type="text" name="last_name" class="form-control" maxlength="20" placeholder="Last Name" required value="<?= htmlspecialchars(mb_substr($_POST['last_name'] ?? ($googleProfile['last_name'] ?? ''), 0, 20)) ?>">
            </div>
        </div>

        <div class="form-group">
            <label class="form-label">Contact / Mobile Number *</label>
            <input type="tel" name="contact_number" class="form-control" inputmode="numeric" pattern="[0-9]{11}" maxlength="11" oninput="this.value=this.value.replace(/\D/g,'').slice(0,11)" placeholder="09171234567 (11 digits)" required value="<?= htmlspecialchars($_POST['contact_number'] ?? '') ?>">
        </div>

        <div class="onboarding-meta-grid">
            <div class="form-group">
                <label class="form-label">Date of Birth *</label>
                <input type="date" name="date_of_birth" class="form-control" required value="<?= htmlspecialchars($_POST['date_of_birth'] ?? '') ?>">
            </div>

            <div class="form-group">
                <label class="form-label">Sex / Gender *</label>
                <select name="gender" class="form-control" required>
                    <option value="">-- Select Sex / Gender --</option>
                    <option value="Male" <?= (($_POST['gender'] ?? '') === 'Male') ? 'selected' : '' ?>>Male</option>
                    <option value="Female" <?= (($_POST['gender'] ?? '') === 'Female') ? 'selected' : '' ?>>Female</option>
                    <option value="Other" <?= (($_POST['gender'] ?? '') === 'Other') ? 'selected' : '' ?>>Other</option>
                </select>
            </div>
        </div>

        <div class="form-group">
            <label class="form-label">Residential Address *</label>
            <textarea name="address" class="form-control" rows="2" maxlength="75" placeholder="Street, Barangay, City, Province (Max 75 chars)" required><?= htmlspecialchars(mb_substr($_POST['address'] ?? '', 0, 75)) ?></textarea>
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

        <button type="submit" class="login-submit-btn" style="margin-top:16px;">
            <span class="material-symbols-outlined">how_to_reg</span>
            <span>Complete Registration &amp; Sign In</span>
        </button>

        <div style="text-align:center; margin-top:16px;">
            <a href="login.php" style="font-size:13px; color:#64748b; text-decoration:none;">Cancel and return to Sign in</a>
        </div>
    </form>
</div>

<?php require_once __DIR__ . '/../shared/terms_conditions_modal.php'; ?>
</body>
</html>
