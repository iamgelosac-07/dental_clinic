<?php
// Backward compatibility redirect to segregated admin role directory
$queryString = !empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : '';
header("Location: ../admin/logs/logs.php$queryString", true, 301);
exit;

