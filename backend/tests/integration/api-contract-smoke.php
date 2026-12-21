<?php declare(strict_types=1);

use App\Config\AppConfig;
use App\Config\DatabaseConfig;
use App\Config\MailConfig;
use App\Config\SecurityConfig;
use App\Middleware\SecurityHeadersMiddleware;
use App\Routes\Router;
use App\Utils\CsrfToken;
use App\Utils\Logger;
use App\Utils\Request;
use App\Utils\SessionManager;

$backendRoot = dirname(__DIR__, 2);
require_once $backendRoot . DIRECTORY_SEPARATOR . 'bootstrap' . DIRECTORY_SEPARATOR . 'autoload.php';

$tmpSessionDir = $backendRoot . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'cache' . DIRECTORY_SEPARATOR . 'smoke-sessions-' . bin2hex(random_bytes(4));
if (@mkdir($tmpSessionDir, 0775, true)) {
    @ini_set('session.save_path', $tmpSessionDir);
}

function smokeAssert(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "[FAIL] {$message}\n");
        exit(1);
    }
}

// 1. Verify Request::queryParameters() preserves query keys
$queryReq = new Request(
    method: 'GET',
    path: '/api/v1/services.php',
    headers: [],
    query: ['active' => '1'],
    rawBody: '',
    remoteAddr: '127.0.0.1',
);
smokeAssert($queryReq->queryParameters() === ['active' => '1'], 'Request::queryParameters() must return full query array.');

// 2. Verify strictly the 3 retained public API entrypoint stubs resolve to backend/public/api/index.php
$expectedFrontController = realpath($backendRoot . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'api' . DIRECTORY_SEPARATOR . 'index.php');
$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($backendRoot . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'api' . DIRECTORY_SEPARATOR . 'v1', FilesystemIterator::SKIP_DOTS)
);
$stubCount = 0;
foreach ($iterator as $file) {
    /** @var SplFileInfo $file */
    if (!$file->isFile() || $file->getExtension() !== 'php') {
        continue;
    }
    $stubCount++;
    $code = file_get_contents($file->getPathname()) ?: '';
    smokeAssert(
        preg_match('/dirname\(__DIR__(?:,\s*(\d+))?\)\s*\.\s*DIRECTORY_SEPARATOR\s*\.\s*\'index\.php\'/', $code, $m) === 1,
        'API stub missing expected front-controller require: ' . $file->getPathname()
    );
    $levels = isset($m[1]) ? (int) $m[1] : 1;
    $resolved = realpath(dirname($file->getPathname(), $levels + 1) . DIRECTORY_SEPARATOR . 'index.php');
    smokeAssert($resolved === $expectedFrontController, 'API stub points to wrong target: ' . $file->getPathname());
}
smokeAssert($stubCount === 3, "Expected exactly 3 public API compatibility stubs, found {$stubCount}.");

// 3. Verify Router + api.php dispatch for CSRF, disabled enquiry gate, Origin guard, and removed admin/media routes
$deadDb = new DatabaseConfig('127.0.0.1', 1, 'dgm_unreachable_test', 'invalid_user', 'secret_pw_never_leak', 'utf8mb4');
$appConfig = new AppConfig('DGM Facility Services', 'local', false, 'Asia/Kolkata', 'http://dgm.local');
$securityConfig = new SecurityConfig(
    sessionCookieName: 'dgm_smoke_' . bin2hex(random_bytes(4)),
    sessionLifetime: 900,
    sessionIdleTimeout: 900,
    csrfTokenBytes: 32,
    csrfHeaderName: 'X-CSRF-Token',
    cookieSecure: false,
    cookieHttpOnly: true,
    cookieSameSite: 'Strict',
    appKey: bin2hex(random_bytes(32)),
    enquirySubmissionsEnabled: false,
);
$logger = new Logger($backendRoot . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'logs');
$sessionManager = new SessionManager($securityConfig);
$csrfToken = new CsrfToken($sessionManager, $securityConfig);
$router = new Router();
$container = [
    'app' => $appConfig,
    'database' => $deadDb,
    'mail' => new MailConfig('', 587, 'tls', '', '', '', 'DGM', 'dgmfacilityservices@gmail.com'),
    'security' => $securityConfig,
];
$registrar = require $backendRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Routes' . DIRECTORY_SEPARATOR . 'api.php';
$registrar($router, $container, $logger, $sessionManager, $csrfToken);
$router->addGlobalMiddleware(new SecurityHeadersMiddleware($appConfig, $logger));

$csrfRes = $router->dispatch(new Request('GET', '/api/v1/csrf-token.php', [], [], '', '127.0.0.1'));
smokeAssert($csrfRes->statusCode() === 200 && is_string($csrfRes->payload()['data']['csrf_token'] ?? null), 'CSRF endpoint must issue a token cleanly.');

$badOriginRes = $router->dispatch(new Request('POST', '/api/v1/enquiries/create.php', ['content-type' => 'application/json', 'origin' => 'http://localhost.attacker.example'], [], '{}', '127.0.0.1'));
smokeAssert($badOriginRes->statusCode() === 403 && ($badOriginRes->payload()['error']['code'] ?? null) === 'ORIGIN_NOT_ALLOWED', 'Lookalike Origin must return 403 ORIGIN_NOT_ALLOWED.');

$enqRes = $router->dispatch(new Request('POST', '/api/v1/enquiries/create.php', ['content-type' => 'application/json', 'origin' => 'http://localhost'], [], '{}', '127.0.0.1'));
smokeAssert($enqRes->statusCode() === 503 && ($enqRes->payload()['error']['code'] ?? null) === 'ENQUIRY_SUBMISSIONS_DISABLED', 'Disabled enquiry endpoint must return HTTP 503 ENQUIRY_SUBMISSIONS_DISABLED.');

$svcFailRes = $router->dispatch(new Request('GET', '/api/v1/services.php', [], [], '', '127.0.0.1'));
smokeAssert($svcFailRes->statusCode() === 500 && !str_contains($svcFailRes->toJson(), 'secret_pw_never_leak'), 'services.php must return safe HTTP 500 without leaking credentials when DB is unreachable.');

foreach ([
    ['GET', '/api/v1/admin/me.php'],
    ['POST', '/api/v1/admin/login.php'],
    ['GET', '/api/v1/admin/enquiries.php'],
    ['GET', '/api/v1/admin/cms/pages.php'],
    ['GET', '/api/v1/media/serve.php'],
] as [$method, $removedPath]) {
    $res = $router->dispatch(new Request($method, $removedPath, [], [], '', '127.0.0.1'));
    smokeAssert($res->statusCode() === 404, "Removed endpoint {$method} {$removedPath} must return 404, got " . $res->statusCode());
}

if ($sessionManager->isActive()) {
    $sessionManager->destroy(false);
}
if (isset($tmpSessionDir) && is_dir($tmpSessionDir)) {
    foreach (glob($tmpSessionDir . DIRECTORY_SEPARATOR . '*') ?: [] as $sessFile) {
        @unlink($sessFile);
    }
    @rmdir($tmpSessionDir);
}

fwrite(STDOUT, json_encode(['success' => true, 'stubs_verified' => $stubCount]) . "\n");
