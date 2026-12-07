<?php
/**
 * Vercel Serverless Front Controller
 * Routes all PHP requests through a single Vercel Function with strict path & error hardening.
 */

ini_set('display_errors', '0');
ini_set('log_errors', '1');

$projectRoot = realpath(__DIR__ . '/..');
$requestUri  = $_SERVER['REQUEST_URI'] ?? '/';
$path        = parse_url($requestUri, PHP_URL_PATH) ?: '/';
$path        = str_replace("\0", '', $path);
$path        = '/' . ltrim($path, '/');

// Block direct web access to internal, sensitive, or non-public files
if (
    strpos($path, '..') !== false
    || preg_match('#^/(backend|api|scratch)(/|$)#i', $path)
    || preg_match('#\.(sql|md|env|log|ini)$#i', $path)
    || preg_match('#^/\.#', $path)
) {
    http_response_code(403);
    exit('403 Forbidden');
}

// Map "/" and "/frontend/" to their index.php entrypoints
if ($path === '/' || $path === '/index.php') {
    $targetFile = $projectRoot . '/index.php';
    $scriptName = '/index.php';
} elseif ($path === '/frontend' || $path === '/frontend/') {
    $targetFile = $projectRoot . '/frontend/index.php';
    $scriptName = '/frontend/index.php';
} elseif (preg_match('#^/frontend/.+\.php$#i', $path)) {
    $candidate = realpath($projectRoot . $path);
    $frontendRoot = realpath($projectRoot . '/frontend');
    if (
        $candidate === false
        || $frontendRoot === false
        || strpos($candidate, $frontendRoot . DIRECTORY_SEPARATOR) !== 0
        || !is_file($candidate)
    ) {
        http_response_code(404);
        exit('404 Not Found');
    }
    $targetFile = $candidate;
    $scriptName = $path;
} else {
    http_response_code(404);
    exit('404 Not Found');
}

// Normalize server variables so get_base_url() and relative paths work identically to Apache/MAMP
$_SERVER['SCRIPT_NAME']     = $scriptName;
$_SERVER['PHP_SELF']        = $scriptName;
$_SERVER['SCRIPT_FILENAME'] = $targetFile;

chdir(dirname($targetFile));
require $targetFile;

