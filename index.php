<?php
/**
 * Dental Clinic Main Entry Router
 * Location: dental_clinic/index.php
 */
require_once __DIR__ . '/backend/config/session.php';
require_once __DIR__ . '/backend/config/database.php';

// Verify and initialize database connection
$db = getDB();

if (!empty($_SESSION['user_id'])) {
    if (($_SESSION['role'] ?? '') === 'Receptionist') {
        header("Location: frontend/receptionist/dashboard/dashboard.php");
        exit;
    } elseif (($_SESSION['role'] ?? '') === 'Cashier') {
        header("Location: frontend/cashier/dashboard/dashboard.php");
        exit;
    } elseif (($_SESSION['role'] ?? '') === 'Patient') {
        header("Location: frontend/patient/appointments/appointments.php");
        exit;
    } elseif (($_SESSION['role'] ?? '') === 'Admin') {
        header("Location: frontend/admin/dashboard/dashboard.php");
        exit;
    }
}
header("Location: frontend/login/login.php");
exit;
