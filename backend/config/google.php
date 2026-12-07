<?php
/**
 * Google OAuth 2.0 / OpenID Connect Configuration & Helper Module
 * Location: dental_clinic/backend/config/google.php
 */
require_once __DIR__ . '/session.php';

// 1. Load .env file if present in project root
$envFile = __DIR__ . '/../../.env';
if (file_exists($envFile)) {
    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || strpos($line, '#') === 0) continue;
        if (strpos($line, '=') !== false) {
            list($key, $val) = explode('=', $line, 2);
            $key = trim($key);
            $val = trim($val, " \t\n\r\0\x0B\"'");
            if (!getenv($key)) {
                putenv("{$key}={$val}");
                $_ENV[$key] = $val;
            }
        }
    }
}

// 2. Resolve Google Credentials (Environment variables prioritized)
define('GOOGLE_CLIENT_ID', getenv('GOOGLE_CLIENT_ID') ?: '');
define('GOOGLE_CLIENT_SECRET', getenv('GOOGLE_CLIENT_SECRET') ?: '');

// 3. Resolve Redirect URI
$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$defaultRedirectUri = $protocol . '://' . $host . get_base_url() . 'login/google_callback.php';
define('GOOGLE_REDIRECT_URI', getenv('GOOGLE_REDIRECT_URI') ?: $defaultRedirectUri);

// 4. Google OAuth 2.0 / OpenID Connect Endpoints
define('GOOGLE_AUTH_ENDPOINT', 'https://accounts.google.com/o/oauth2/v2/auth');
define('GOOGLE_TOKEN_ENDPOINT', 'https://oauth2.googleapis.com/token');
define('GOOGLE_USERINFO_ENDPOINT', 'https://www.googleapis.com/oauth2/v3/userinfo');

/**
 * Checks if real Google OAuth credentials have been supplied
 */
function is_google_oauth_configured(): bool {
    $id = trim(GOOGLE_CLIENT_ID);
    $secret = trim(GOOGLE_CLIENT_SECRET);
    if (empty($id) || empty($secret)) {
        return false;
    }
    // Check against placeholder patterns
    if (stripos($id, 'YOUR_GOOGLE') !== false || stripos($secret, 'YOUR_GOOGLE') !== false) {
        return false;
    }
    return true;
}

/**
 * Generates official Google sign-in consent URL
 */
function get_google_auth_url(string $state, string $nonce): string {
    $params = [
        'client_id'             => GOOGLE_CLIENT_ID,
        'redirect_uri'          => GOOGLE_REDIRECT_URI,
        'response_type'         => 'code',
        'scope'                 => 'openid email profile',
        'state'                 => $state,
        'nonce'                 => $nonce,
        'access_type'           => 'online',
        'include_granted_scopes'=> 'true',
        'prompt'                => 'select_account'
    ];
    return GOOGLE_AUTH_ENDPOINT . '?' . http_build_query($params);
}

/**
 * Exchanges authorization code for access and ID tokens via cURL
 */
function exchange_google_code(string $code) {
    $postData = [
        'code'          => $code,
        'client_id'     => GOOGLE_CLIENT_ID,
        'client_secret' => GOOGLE_CLIENT_SECRET,
        'redirect_uri'  => GOOGLE_REDIRECT_URI,
        'grant_type'    => 'authorization_code'
    ];

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, GOOGLE_TOKEN_ENDPOINT);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($postData));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/x-www-form-urlencoded',
        'Accept: application/json'
    ]);

    $response = curl_exec($ch);
    $error = curl_error($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($error) {
        throw new Exception("Google token request cURL failure: " . $error);
    }

    $json = json_decode($response, true);
    if ($httpCode !== 200 || empty($json['access_token'])) {
        $desc = $json['error_description'] ?? ($json['error'] ?? 'Unknown OAuth token exchange error');
        throw new Exception("Google Token Exchange Failed (HTTP {$httpCode}): " . $desc);
    }

    return $json;
}

/**
 * Retrieves verified Google userinfo profile using access token
 */
function fetch_google_userinfo(string $accessToken) {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, GOOGLE_USERINFO_ENDPOINT);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Authorization: Bearer ' . $accessToken,
        'Accept: application/json'
    ]);

    $response = curl_exec($ch);
    $error = curl_error($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($error) {
        throw new Exception("Google userinfo cURL failure: " . $error);
    }

    $json = json_decode($response, true);
    if ($httpCode !== 200 || empty($json['sub'])) {
        throw new Exception("Google Profile Retrieval Failed (HTTP {$httpCode})");
    }

    return $json;
}
