<?php declare(strict_types=1);

/**
 * DGM Facility Services — Public JSON API Front Controller.
 *
 * Strictly isolates private backend application logic, configuration, logs,
 * and database migrations outside the public web document root.
 */

use App\Config\AppConfig;
use App\Config\SecurityConfig;
use App\Middleware\SecurityHeadersMiddleware;
use App\Routes\Router;
use App\Utils\CsrfToken;
use App\Utils\Logger;
use App\Utils\Request;
use App\Utils\Response;
use App\Utils\SessionManager;

if (defined('DGM_API_ENTRYPOINT_LOADED')) {
    return;
}
define('DGM_API_ENTRYPOINT_LOADED', true);

$candidateBackendRoots = [
    dirname(__DIR__, 2),
    dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'dgm-backend',
];

$backendRoot = null;
foreach ($candidateBackendRoots as $candidate) {
    $resolved = realpath($candidate);
    if ($resolved !== false && is_file($resolved . DIRECTORY_SEPARATOR . 'bootstrap' . DIRECTORY_SEPARATOR . 'app.php')) {
        $backendRoot = $resolved;
        break;
    }
}

if ($backendRoot === null) {
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('X-Robots-Tag: noindex, nofollow');
    }
    echo '{"success":false,"error":{"code":"SERVICE_UNAVAILABLE","message":"API service configuration is unavailable."}}';
    exit(1);
}

/** @var array<string, mixed> $container */
$container = require $backendRoot . DIRECTORY_SEPARATOR . 'bootstrap' . DIRECTORY_SEPARATOR . 'app.php';

$appConfig = $container['app'];
$securityConfig = $container['security'];

if (!$appConfig instanceof AppConfig || !$securityConfig instanceof SecurityConfig) {
    Response::error('INTERNAL_ERROR', 'An internal error occurred.', 500)->send();
    exit(1);
}

$logger = new Logger($backendRoot . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'logs');
$securityHeaders = new SecurityHeadersMiddleware($appConfig, $logger);

try {
    $sessionManager = new SessionManager($securityConfig);
    $csrfToken = new CsrfToken($sessionManager, $securityConfig);
    $request = Request::fromGlobals();

    $router = new Router();
    $router->addGlobalMiddleware($securityHeaders);

    $routeRegistrar = require $backendRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Routes' . DIRECTORY_SEPARATOR . 'api.php';
    if (is_callable($routeRegistrar)) {
        $routeRegistrar($router, $container, $logger, $sessionManager, $csrfToken);
    }

    $response = $router->dispatch($request);
    $response->send();
} catch (Throwable $exception) {
    $logger->error('Unhandled API exception', [
        'exception' => $exception::class,
        'exception_message' => $exception->getMessage(),
        'path' => Request::normalizePath((string) ($_SERVER['REQUEST_URI'] ?? '/')),
    ]);

    $errorResponse = $securityHeaders->applySecurityHeaders(
        Response::error('INTERNAL_ERROR', 'An internal server error occurred.', 500)
    );
    $errorResponse->send();
    exit(1);
}
