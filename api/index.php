<?php declare(strict_types=1);

/**
 * Public API shim. The backend stays outside the production document root.
 * Supports a project-root XAMPP document root, the generated dist/ webroot,
 * and Hostinger public_html/ with backend/ as its private sibling.
 */
$relativeBackendEntry = DIRECTORY_SEPARATOR . 'backend'
    . DIRECTORY_SEPARATOR . 'public'
    . DIRECTORY_SEPARATOR . 'api'
    . DIRECTORY_SEPARATOR . 'index.php';
$candidateRoots = [dirname(__DIR__), dirname(__DIR__, 2)];
$resolvedEntry = false;
foreach ($candidateRoots as $candidateRoot) {
    $candidate = realpath($candidateRoot . $relativeBackendEntry);
    if ($candidate !== false && is_file($candidate)) {
        $resolvedEntry = $candidate;
        break;
    }
}

if ($resolvedEntry === false || !is_file($resolvedEntry)) {
    http_response_code(503);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('X-Content-Type-Options: nosniff');
    echo '{"success":false,"error":{"code":"SERVICE_UNAVAILABLE","message":"API service configuration is unavailable."}}';
    exit;
}

require $resolvedEntry;
