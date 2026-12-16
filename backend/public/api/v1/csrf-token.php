<?php declare(strict_types=1);

/**
 * Compatibility entry point for GET /api/v1/csrf-token.php.
 * Delegates straight into the centralized API front controller.
 */

require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'index.php';
