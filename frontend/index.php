<?php
/**
 * Frontend Entry Router
 * Location: dental_clinic/frontend/index.php
 */
require_once __DIR__ . '/../backend/config/session.php';

if (!empty($_SESSION['user_id'])) {
    if (($_SESSION['role'] ?? '') === 'Receptionist') {
        header("Location: receptionist/dashboard/dashboard.php");
        exit;
    } elseif (($_SESSION['role'] ?? '') === 'Cashier') {
        header("Location: cashier/dashboard/dashboard.php");
        exit;
    } elseif (($_SESSION['role'] ?? '') === 'Patient') {
        header("Location: patient/appointments/appointments.php");
        exit;
    } elseif (($_SESSION['role'] ?? '') === 'Admin') {
        header("Location: admin/dashboard/dashboard.php");
        exit;
    }
}
header("Location: login/login.php");
exit;
