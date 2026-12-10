<?php
/**
 * Public Clinic & Dentist Info + Google Map Page
 * Location: dental_clinic/frontend/login/clinic_info.php
 */
require_once __DIR__ . '/../../backend/config/session.php';
require_once __DIR__ . '/../../backend/config/database.php';

$baseUrl = get_base_url();
$clinicName = get_clinic_setting('clinic_name', 'D.O.C Clinic');
$clinicPhoneSetting = get_clinic_setting('clinic_phone', '09171404904');
$clinicEmailSetting = get_clinic_setting('clinic_email', 'DocDentalClinic@gmail.com');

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

$clinicAddress = 'Block 1 Lot 10, Sampaguita St., Maligaya Park, Quezon City';
$mapQuery = urlencode($clinicAddress);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Clinic &amp; Dentist Info - <?= htmlspecialchars($clinicName) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@20..48,100..700,0..1,-50..200&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= $baseUrl ?>shared/shared.css?v=2">
    <link rel="stylesheet" href="login.css?v=30">
</head>
<body class="login-portal-body">

<!-- Sticky Frosted-Glass Top Navigation Bar -->
<header class="portal-navbar">
    <div class="portal-navbar-inner">
        <nav class="portal-nav-links" aria-label="Primary Navigation">
            <a href="login.php#home" class="portal-nav-link">Home</a>
            <a href="services.php" class="portal-nav-link">Dental Services</a>
            <a href="clinic_info.php" class="portal-nav-link active">Clinic &amp; Dentist Info</a>
            <a href="#" onclick="openPatientTermsModal(); return false;" class="portal-nav-link">Terms &amp; Conditions</a>
        </nav>

        <div class="portal-nav-actions">
            <a href="login.php?signin=1" class="portal-btn-primary">
                <span class="material-symbols-outlined">login</span>
                <span>Sign In</span>
            </a>
            <a href="register.php" class="portal-btn-outline">Create Patient Account</a>
        </div>

        <button type="button" class="portal-mobile-toggle" id="mobileNavToggle" aria-label="Toggle navigation menu" aria-expanded="false">
            <span class="material-symbols-outlined" id="mobileNavIcon">menu</span>
        </button>
    </div>

    <div class="portal-mobile-drawer" id="mobileNavDrawer">
        <a href="login.php#home" class="portal-mobile-link">Home</a>
        <a href="services.php" class="portal-mobile-link">Dental Services</a>
        <a href="clinic_info.php" class="portal-mobile-link active" style="color:#6d28d9;">Clinic &amp; Dentist Info</a>
        <a href="#" onclick="openPatientTermsModal(); return false;" class="portal-mobile-link">Terms &amp; Conditions</a>
        <div class="portal-mobile-actions">
            <a href="login.php?signin=1" class="portal-btn-primary">
                <span class="material-symbols-outlined">login</span>
                <span>Sign In</span>
            </a>
            <a href="register.php" class="portal-btn-outline">Create Patient Account</a>
        </div>
    </div>
</header>

<main class="portal-main-content">
    <!-- Clinic & Dentist Info Header + Cards -->
    <section class="portal-services-section" aria-label="Clinic and Dentist Information">
        <div class="portal-services-header" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;">
            <div>
                <h2>Clinic &amp; Dentist Information</h2>
                <p>Visit us in Quezon City or reach out to schedule your dental consultation</p>
            </div>
            <div style="display:flex; gap:10px; flex-wrap:wrap;">
                <a href="login.php" class="portal-btn-outline">Back to Home</a>
                <a href="login.php?signin=1" class="portal-btn-primary">
                    <span class="material-symbols-outlined">calendar_add_on</span>
                    <span>Sign In to Book</span>
                </a>
            </div>
        </div>

        <div class="portal-info-strip">
            <div class="portal-info-item">
                <div class="portal-info-icon">
                    <span class="material-symbols-outlined">location_on</span>
                </div>
                <div>
                    <span class="portal-info-label">Location</span>
                    <strong class="portal-info-value"><?= htmlspecialchars($clinicAddress) ?></strong>
                </div>
            </div>

            <div class="portal-info-item">
                <div class="portal-info-icon">
                    <span class="material-symbols-outlined">medical_information</span>
                </div>
                <div>
                    <span class="portal-info-label">Lead Dentist</span>
                    <strong class="portal-info-value">Dra. Julie B. Surara &mdash; Dentist / Orthodontist (PRC # 55876)</strong>
                </div>
            </div>

            <div class="portal-info-item">
                <div class="portal-info-icon">
                    <span class="material-symbols-outlined">call</span>
                </div>
                <div>
                    <span class="portal-info-label">Contact &amp; Email</span>
                    <strong class="portal-info-value"><?= htmlspecialchars($contactPhone) ?></strong>
                    <strong class="portal-info-value"><?= htmlspecialchars($contactEmail) ?></strong>
                </div>
            </div>
        </div>
    </section>

    <!-- Google Map Location Section -->
    <section class="portal-map-card" aria-label="Clinic Location Map">
        <div class="portal-map-header">
            <div>
                <h3>Clinic Location Map</h3>
                <p><?= htmlspecialchars($clinicAddress) ?> &bull; Open Tue – Sun, 8:30 AM – 5:00 PM</p>
            </div>
            <a href="https://www.google.com/maps/search/?api=1&query=<?= $mapQuery ?>"
               target="_blank"
               rel="noopener noreferrer"
               class="portal-btn-outline">
                <span class="material-symbols-outlined">open_in_new</span>
                <span>Open in Google Maps</span>
            </a>
        </div>

        <div class="portal-map-frame-wrap">
            <iframe
                title="D.O.C Clinic Location Map - <?= htmlspecialchars($clinicAddress) ?>"
                src="https://maps.google.com/maps?q=<?= $mapQuery ?>&t=&z=16&ie=UTF8&iwloc=&output=embed"
                class="portal-map-frame"
                loading="lazy"
                referrerpolicy="no-referrer-when-downgrade"
                allowfullscreen>
            </iframe>
        </div>
    </section>
</main>

<?php require_once __DIR__ . '/../shared/terms_conditions_modal.php'; ?>
<script src="login.js?v=18"></script>
</body>
</html>
