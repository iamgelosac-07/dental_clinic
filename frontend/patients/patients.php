<?php
// Backward compatibility redirect to segregated admin role directory
$queryString = !empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : '';
header("Location: ../admin/patients/patients.php$queryString", true, 301);
exit;

