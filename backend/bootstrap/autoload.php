<?php declare(strict_types=1);

/**
 * Lightweight PSR-4-style autoloader for DGM Facility Services backend.
 *
 * Maps App\* classes directly to backend/app/* with zero Composer dependency.
 */

if (defined('DGM_BACKEND_AUTOLOAD_REGISTERED')) {
    return;
}

define('DGM_BACKEND_AUTOLOAD_REGISTERED', true);

$composerAutoload = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';
if (is_file($composerAutoload)) {
    require_once $composerAutoload;
}

spl_autoload_register(static function (string $className): void {
    $namespacePrefix = 'App\\';
    if (!str_starts_with($className, $namespacePrefix)) {
        return;
    }

    // Reject malformed identifiers, traversal attempts, or null bytes cleanly
    if (
        str_contains($className, '..')
        || str_contains($className, "\0")
        || preg_match('/^App\\\\[A-Za-z_][A-Za-z0-9_\\\\]*$/', $className) !== 1
    ) {
        return;
    }

    $baseDir = realpath(dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app');
    if ($baseDir === false) {
        return;
    }

    $relativeClass = substr($className, strlen($namespacePrefix));
    $candidatePath = $baseDir
        . DIRECTORY_SEPARATOR
        . str_replace('\\', DIRECTORY_SEPARATOR, $relativeClass)
        . '.php';

    $resolvedFile = realpath($candidatePath);
    if ($resolvedFile === false) {
        return;
    }

    $normalizedBase = rtrim($baseDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    if (!str_starts_with($resolvedFile, $normalizedBase) || !is_file($resolvedFile)) {
        return;
    }

    require_once $resolvedFile;
});
