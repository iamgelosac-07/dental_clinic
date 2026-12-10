<?php
/**
 * Public Dental Services Showcase Page
 * Location: dental_clinic/frontend/login/services.php
 */
require_once __DIR__ . '/../../backend/config/session.php';
require_once __DIR__ . '/../../backend/config/database.php';

$baseUrl = get_base_url();
$clinicName = get_clinic_setting('clinic_name', 'D.O.C Clinic');

// Fetch Dental Services matching Patient Role's "Dental Service / Reason for Visit *"
$dbServiceNames = [];
try {
    $svcDb = getDB();
    $dbServiceNames = $svcDb->query("SELECT service_name FROM services WHERE is_active = 1 ORDER BY service_name ASC")->fetchAll(PDO::FETCH_COLUMN);
} catch (Exception $e) {
    $dbServiceNames = [];
}

if (empty($dbServiceNames)) {
    $dbServiceNames = [
        'Complete Root Canal Therapy (Molar)',
        'Composite Tooth Filling (Light-Cured)',
        'Comprehensive Oral Examination & X-Ray',
        'In-Clinic Laser Teeth Whitening',
        'Orthodontic Bracket Adjustment',
        'Orthodontic Consultation & Evaluation',
        'Porcelain Dental Crown & Bridge Prep',
        'Root Canal Therapy Evaluation',
        'Routine Dental Cleaning & Scaling',
        'Simple Tooth Extraction',
        'Surgical Wisdom Tooth Removal',
    ];
}

$extraConsultNames = [
    'General Consultation & Check-up',
    'Emergency Tooth Pain Consultation',
    'Orthodontic Consultation',
];

$allServiceNames = $dbServiceNames;
$existingLower = array_map(function ($n) {
    return strtolower(trim($n));
}, $allServiceNames);

foreach ($extraConsultNames as $extraName) {
    if (!in_array(strtolower($extraName), $existingLower, true)) {
        $allServiceNames[] = $extraName;
    }
}

$serviceDescriptions = [
    'Complete Root Canal Therapy (Molar)'   => 'Endodontic treatment to relieve pain and preserve natural molar teeth.',
    'Composite Tooth Filling (Light-Cured)' => 'Tooth-colored composite restoration for cavities and chipped teeth.',
    'Comprehensive Oral Examination & X-Ray'=> 'Full oral health check-up with diagnostic dental imaging.',
    'In-Clinic Laser Teeth Whitening'       => 'Professional chairside brightening for a cleaner, brighter smile.',
    'Orthodontic Bracket Adjustment'        => 'Scheduled braces tightening and orthodontic progress check.',
    'Orthodontic Consultation & Evaluation' => 'Detailed bite and alignment assessment for braces or aligners.',
    'Porcelain Dental Crown & Bridge Prep'  => 'Custom-fitted tooth crowns and fixed bridge restorations.',
    'Root Canal Therapy Evaluation'         => 'Diagnostic assessment for infected or sensitive tooth pulp.',
    'Routine Dental Cleaning & Scaling'     => 'Gentle plaque and tartar removal with polishing.',
    'Simple Tooth Extraction'               => 'Safe, comfortable removal of non-restorable or loose teeth.',
    'Surgical Wisdom Tooth Removal'         => 'Minor oral surgery for impacted or problematic third molars.',
    'General Consultation & Check-up'       => 'Routine dental check-up and personalized treatment advice.',
    'Emergency Tooth Pain Consultation'     => 'Prompt evaluation and relief for acute dental pain.',
    'Orthodontic Consultation'              => 'Initial consultation for braces, aligners, and jaw alignment.',
];

$patientServices = array_map(function ($name) use ($serviceDescriptions) {
    return [
        'service_name' => $name,
        'description'  => $serviceDescriptions[$name] ?? 'Clinical dental treatment provided by our licensed specialists.',
    ];
}, $allServiceNames);

function getPublicServiceIcon($name) {
    $n = strtolower($name);
    if (strpos($n, 'cleaning') !== false || strpos($n, 'scaling') !== false) return 'clean_hands';
    if (strpos($n, 'extraction') !== false || strpos($n, 'wisdom') !== false) return 'medical_services';
    if (strpos($n, 'filling') !== false || strpos($n, 'crown') !== false) return 'healing';
    if (strpos($n, 'orthodontic') !== false || strpos($n, 'bracket') !== false) return 'sentiment_satisfied';
    if (strpos($n, 'whitening') !== false) return 'auto_awesome';
    if (strpos($n, 'root canal') !== false) return 'dentistry';
    if (strpos($n, 'emergency') !== false) return 'emergency';
    return 'stethoscope';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dental Services - <?= htmlspecialchars($clinicName) ?></title>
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
            <a href="services.php" class="portal-nav-link active">Dental Services</a>
            <a href="clinic_info.php" class="portal-nav-link">Clinic &amp; Dentist Info</a>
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
        <a href="services.php" class="portal-mobile-link active" style="color:#6d28d9;">Dental Services</a>
        <a href="clinic_info.php" class="portal-mobile-link">Clinic &amp; Dentist Info</a>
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
    <section class="portal-services-section" aria-label="All Dental Services">
        <div class="portal-services-header" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;">
            <div>
                <h2>Dental Services</h2>
                <p>All <?= count($patientServices) ?> treatments available when booking an appointment</p>
            </div>
            <div style="display:flex; gap:10px; flex-wrap:wrap;">
                <a href="login.php" class="portal-btn-outline">Back to Home</a>
                <a href="login.php?signin=1" class="portal-btn-primary">
                    <span class="material-symbols-outlined">calendar_add_on</span>
                    <span>Sign In to Book</span>
                </a>
            </div>
        </div>

        <div class="portal-services-grid">
            <?php foreach ($patientServices as $svc): ?>
                <div class="portal-service-card">
                    <div class="portal-service-icon">
                        <span class="material-symbols-outlined"><?= htmlspecialchars(getPublicServiceIcon($svc['service_name'])) ?></span>
                    </div>
                    <div class="portal-service-info">
                        <div class="portal-service-title"><?= htmlspecialchars($svc['service_name']) ?></div>
                        <?php if (!empty($svc['description'])): ?>
                            <div class="portal-service-desc"><?= htmlspecialchars($svc['description']) ?></div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
</main>

<?php require_once __DIR__ . '/../shared/terms_conditions_modal.php'; ?>
<script src="login.js?v=18"></script>
</body>
</html>
