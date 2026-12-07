<?php
/**
 * Admin Logout Module
 * Location: dental_clinic/frontend/logout/logout.php
 */
require_once __DIR__ . '/../../backend/config/session.php';
require_once __DIR__ . '/../../backend/config/database.php';

if (!empty($_SESSION['user_id'])) {
    $role = $_SESSION['role'] ?? 'User';
    log_activity('USER_LOGOUT', 'users', $_SESSION['user_id'], "{$role} logged out securely.");
}

$_SESSION = [];

if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params["path"],
        $params["domain"],
        $params["secure"],
        $params["httponly"]
    );
}

session_destroy();

header("Location: " . get_base_url() . "login/login.php");
exit;
