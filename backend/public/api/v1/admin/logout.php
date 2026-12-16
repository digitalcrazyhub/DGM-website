<?php declare(strict_types=1);

/**
 * Compatibility entry point for POST /api/v1/admin/logout.php.
 * Delegates straight into the centralized API front controller.
 */

require dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'index.php';
