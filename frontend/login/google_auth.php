<?php
/**
 * Google OAuth 2.0 Initiation Gateway
 * Location: dental_clinic/frontend/login/google_auth.php
 */
require_once __DIR__ . '/../../backend/config/session.php';
require_once __DIR__ . '/../../backend/config/database.php';
require_once __DIR__ . '/../../backend/config/google.php';

$baseUrl = get_base_url();

// Check if valid Google Cloud credentials are configured
if (!is_google_oauth_configured()) {
    $clinicName = get_clinic_setting('clinic_name', 'D.O.C Clinic');
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Google Authentication Setup - <?= htmlspecialchars($clinicName) ?></title>
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@20..48,100..700,0..1,-50..200&display=swap" rel="stylesheet">
        <link rel="stylesheet" href="<?= $baseUrl ?>shared/shared.css">
        <link rel="stylesheet" href="login.css">
    </head>
    <body class="login-page-body">
    <div class="login-card-container" style="max-width: 600px; padding: 36px;">
        <div style="display:flex; align-items:center; gap:14px; margin-bottom:20px; padding-bottom:16px; border-bottom:1px solid #e2e8f0;">
            <div style="width:48px; height:48px; border-radius:12px; background:#fef3c7; color:#d97706; display:flex; align-items:center; justify-content:center;">
                <span class="material-symbols-outlined" style="font-size:28px;">settings_suggest</span>
            </div>
            <div>
                <h2 style="font-size:18px; font-weight:800; color:#0f172a; margin:0;">Google OAuth Configuration Required</h2>
                <p style="font-size:12px; color:#64748b; margin:2px 0 0;">Google Sign-In is installed and ready to connect to your Google Cloud Console project.</p>
            </div>
        </div>

        <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:12px; padding:18px; margin-bottom:20px; font-size:13px; color:#334155; line-height:1.6;">
            <p style="margin:0 0 10px; font-weight:700; color:#0f172a;">Quick 3-Step Setup Instructions:</p>
            <ol style="margin:0 0 0 20px; padding:0;">
                <li style="margin-bottom:8px;">
                    <strong>Create OAuth Credentials:</strong> Go to the <a href="https://console.cloud.google.com/apis/credentials" target="_blank" style="color:#0284c7; font-weight:600;">Google Cloud Console</a>, configure the <em>OAuth consent screen</em>, and create a <em>Web application</em> credential.
                </li>
                <li style="margin-bottom:8px;">
                    <strong>Set Authorized Redirect URI:</strong> Copy and paste this exact callback URL into your Google credentials:
                    <div style="margin-top:6px; background:#0f172a; color:#38bdf8; padding:8px 12px; border-radius:6px; font-family:monospace; font-size:12px; word-break:break-all;">
                        <?= htmlspecialchars(GOOGLE_REDIRECT_URI) ?>
                    </div>
                </li>
                <li>
                    <strong>Add Credentials to Environment or .env:</strong> Create a <code>.env</code> file in your clinic root directory (or use server environment variables):
                    <div style="margin-top:6px; background:#0f172a; color:#a7f3d0; padding:10px 12px; border-radius:6px; font-family:monospace; font-size:12px; line-height:1.5;">
                        GOOGLE_CLIENT_ID=your-client-id.apps.googleusercontent.com<br>
                        GOOGLE_CLIENT_SECRET=your-client-secret<br>
                        GOOGLE_REDIRECT_URI=<?= htmlspecialchars(GOOGLE_REDIRECT_URI) ?>
                    </div>
                </li>
            </ol>
        </div>

        <div style="background:#eff6ff; border:1px solid #bfdbfe; border-radius:10px; padding:12px 16px; margin-bottom:20px; font-size:12px; color:#1e40af; display:flex; align-items:center; justify-content:space-between; gap:12px;">
            <div>
                <strong>Testing the Patient Portal without Google credentials?</strong><br>
                <span>Use the seeded Demo Patient account (<code>patient.demo</code> / <code>admin123</code>) or self-register via <a href="register.php" style="color:#1d4ed8; font-weight:600; text-decoration:underline;">Patient Registration</a>.</span>
            </div>
            <a href="login.php?demo=patient" class="btn btn-primary btn-sm" style="white-space:nowrap; padding:6px 12px; font-size:12px; text-decoration:none;">
                Use Demo Patient
            </a>
        </div>

        <div style="display:flex; justify-content:space-between; align-items:center;">
            <a href="login.php" class="btn btn-secondary btn-sm" style="display:inline-flex; align-items:center; gap:6px;">
                <span class="material-symbols-outlined" style="font-size:16px;">arrow_back</span>
                Back to Sign In
            </a>
            <span style="font-size:12px; color:#64748b;">Once added, Google Sign-in activates instantly.</span>
        </div>
    </div>
    </body>
    </html>
    <?php
    exit;
}

// Generate state and nonce parameters to prevent CSRF and replay attacks
$state = bin2hex(random_bytes(16));
$nonce = bin2hex(random_bytes(16));

$_SESSION['oauth_state'] = $state;
$_SESSION['oauth_nonce'] = $nonce;
session_write_close();

// Redirect user to Google sign-in consent screen
$authUrl = get_google_auth_url($state, $nonce);
header("Location: " . $authUrl);
exit;
