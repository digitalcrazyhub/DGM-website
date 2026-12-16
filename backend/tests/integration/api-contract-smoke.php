<?php declare(strict_types=1);

use App\Config\AppConfig;
use App\Config\DatabaseConfig;
use App\Config\SecurityConfig;
use App\Controllers\CmsDesignSettingsController;
use App\Controllers\CmsMediaController;
use App\Controllers\CmsPageController;
use App\Repositories\ActivityLogRepository;
use App\Repositories\CmsMediaRepository;
use App\Repositories\CmsPageRepository;
use App\Repositories\CmsSectionRepository;
use App\Repositories\CmsSettingsRepository;
use App\Repositories\ConnectionFactory;
use App\Routes\Router;
use App\Services\CmsDesignSettingsService;
use App\Services\CmsMediaReferenceService;
use App\Services\CmsPageService;
use App\Services\CmsRevisionService;
use App\Services\CmsUploadService;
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

// 1. Verify Request::queryParameters() preserves all query keys for admin listing controllers
$queryReq = new Request(
    method: 'GET',
    path: '/api/v1/admin/enquiries.php',
    headers: [],
    query: ['status' => 'new', 'page' => '2'],
    rawBody: '',
    remoteAddr: '127.0.0.1',
);
smokeAssert(
    $queryReq->queryParameters() === ['status' => 'new', 'page' => '2'],
    'Request::queryParameters() must return full query array.'
);

// 2. Verify CmsDesignSettingsController::updateSettings maps InvalidArgumentException to 422 VALIDATION_ERROR
$deadDb = new DatabaseConfig('127.0.0.1', 1, 'dgm_unreachable_test', 'invalid_user', 'secret_pw_never_leak', 'utf8mb4');
$settingsRepo = new CmsSettingsRepository($deadDb);
$designService = new CmsDesignSettingsService($settingsRepo);
$designCtrl = new CmsDesignSettingsController($settingsRepo, $designService);

$badSettingReq = new Request(
    method: 'PATCH',
    path: '/api/v1/admin/cms/settings.php',
    headers: ['content-type' => 'application/json'],
    query: [],
    rawBody: '{"settings":{"unapproved_arbitrary_key":"value"}}',
    remoteAddr: '127.0.0.1',
);
$badSettingRes = $designCtrl->updateSettings($badSettingReq);
smokeAssert($badSettingRes->statusCode() === 422, 'updateSettings must return HTTP 422 on disallowed setting key.');
smokeAssert(($badSettingRes->payload()['error']['code'] ?? null) === 'VALIDATION_ERROR', 'updateSettings must return VALIDATION_ERROR.');

// 3. Verify database failure inside CmsPageController::getPage and CmsMediaController does not leak raw PDO errors
$pageRepo = new CmsPageRepository($deadDb);
$sectionRepo = new CmsSectionRepository($deadDb);
$revRepo = new \App\Repositories\CmsRevisionRepository($deadDb);
$activityRepo = new ActivityLogRepository($deadDb);
$revService = new CmsRevisionService($pageRepo, $sectionRepo, $revRepo, $deadDb);
$pageService = new CmsPageService($pageRepo, $sectionRepo, $revService, $activityRepo, $deadDb);
$pageCtrl = new CmsPageController($pageRepo, $sectionRepo, $pageService);

$getPageReq = new Request('GET', '/api/v1/admin/cms/page.php', [], ['id' => '1'], '', '127.0.0.1');
$getPageRes = $pageCtrl->getPage($getPageReq);
smokeAssert($getPageRes->statusCode() === 500, 'getPage must return HTTP 500 when MySQL is unavailable.');
smokeAssert(
    ($getPageRes->payload()['error']['message'] ?? '') === 'An internal server error occurred.'
        && !str_contains($getPageRes->toJson(), 'secret_pw_never_leak'),
    'getPage must never leak raw PDO/config errors.'
);

$mediaRepo = new CmsMediaRepository($deadDb);
$refService = new CmsMediaReferenceService($sectionRepo, $pageRepo, $settingsRepo, $revRepo);
$uploadsDir = $backendRoot . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'uploads';
$uploadService = new CmsUploadService($uploadsDir);
$mediaCtrl = new CmsMediaController($mediaRepo, $uploadService, $refService, $uploadsDir, $activityRepo);

$mediaDetailReq = new Request('GET', '/api/v1/admin/cms/media-detail.php', [], ['id' => '1'], '', '127.0.0.1');
$mediaDetailRes = $mediaCtrl->getMediaDetail($mediaDetailReq);
smokeAssert($mediaDetailRes->statusCode() === 500, 'getMediaDetail must return HTTP 500 cleanly on DB error.');
smokeAssert(!str_contains($mediaDetailRes->toJson(), 'secret_pw_never_leak'), 'getMediaDetail must hide DB credentials.');

$badTokenReq = new Request(
    method: 'PATCH',
    path: '/api/v1/admin/cms/design-tokens.php',
    headers: ['content-type' => 'application/json'],
    query: [],
    rawBody: '{"tokens":{"primary_color":"#NOTHEX"}}',
    remoteAddr: '127.0.0.1',
);
$badTokenRes = $designCtrl->updateDesignTokens($badTokenReq);
smokeAssert($badTokenRes->statusCode() === 422, 'updateDesignTokens must return HTTP 422 on invalid hex color.');

$seoCtrl = new \App\Controllers\CmsSeoController($pageRepo, $activityRepo, $settingsRepo, $mediaRepo, $deadDb);
$seoBadReq = new Request(
    method: 'PATCH',
    path: '/api/v1/admin/cms/seo-update.php',
    headers: ['content-type' => 'application/json'],
    query: [],
    rawBody: '{"page_id":1,"seo_title":"Test"}',
    remoteAddr: '127.0.0.1',
);
$seoRes = $seoCtrl->updateSeo($seoBadReq);
smokeAssert(in_array($seoRes->statusCode(), [404, 500], true), 'updateSeo must handle unreachable DB cleanly without undefined method errors.');
smokeAssert(!str_contains($seoRes->toJson(), 'secret_pw_never_leak'), 'updateSeo must never leak DB credentials.');

ConnectionFactory::reset();

// 4. Verify all public API entrypoint stubs under backend/public/api/v1 resolve to backend/public/api/index.php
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
smokeAssert($stubCount >= 54, "Expected at least 54 public API compatibility stubs, found {$stubCount}.");

// 5. Verify Router + api.php dispatch for CSRF, disabled enquiry gate, and auth-protected CMS/admin endpoints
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
    'mail' => new \App\Config\MailConfig('', 587, 'tls', '', '', '', 'DGM', 'dgmfacilityservices@gmail.com'),
    'security' => $securityConfig,
];
$registrar = require $backendRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Routes' . DIRECTORY_SEPARATOR . 'api.php';
$registrar($router, $container, $logger, $sessionManager, $csrfToken);

$csrfRes = $router->dispatch(new Request('GET', '/api/v1/csrf-token.php', [], [], '', '127.0.0.1'));
smokeAssert($csrfRes->statusCode() === 200 && is_string($csrfRes->payload()['data']['csrf_token'] ?? null), 'CSRF endpoint must issue a token cleanly.');

// Verify SecurityHeadersMiddleware global dispatch enforces local origins while preserving Auth/CSRF guards
$router->addGlobalMiddleware(new \App\Middleware\SecurityHeadersMiddleware($appConfig, $logger));
$localAuthRes = $router->dispatch(new Request('POST', '/api/v1/admin/cms/footer-column-create.php', ['content-type' => 'application/json', 'origin' => 'http://localhost'], [], '{"title":"Test"}', '127.0.0.1'));
smokeAssert($localAuthRes->statusCode() === 401, 'Allowed local origin must still be blocked by AuthMiddleware (401), got ' . $localAuthRes->statusCode());
$badOriginRes = $router->dispatch(new Request('POST', '/api/v1/admin/cms/footer-column-create.php', ['content-type' => 'application/json', 'origin' => 'http://localhost.attacker.example'], [], '{"title":"Test"}', '127.0.0.1'));
smokeAssert($badOriginRes->statusCode() === 403 && ($badOriginRes->payload()['error']['code'] ?? null) === 'ORIGIN_NOT_ALLOWED', 'Lookalike Origin must return 403 ORIGIN_NOT_ALLOWED.');

$enqRes = $router->dispatch(new Request('POST', '/api/v1/enquiries/create.php', ['content-type' => 'application/json'], [], '{}', '127.0.0.1'));
smokeAssert($enqRes->statusCode() === 503 && ($enqRes->payload()['error']['code'] ?? null) === 'ENQUIRY_SUBMISSIONS_DISABLED', 'Disabled enquiry endpoint must return HTTP 503 ENQUIRY_SUBMISSIONS_DISABLED.');

foreach ([
    ['GET', '/api/v1/admin/me.php'],
    ['GET', '/api/v1/admin/dashboard.php'],
    ['GET', '/api/v1/admin/enquiries.php'],
    ['GET', '/api/v1/admin/assignees.php'],
    ['GET', '/api/v1/admin/notifications.php'],
    ['GET', '/api/v1/admin/activity.php'],
    ['GET', '/api/v1/admin/cms/pages.php'],
    ['GET', '/api/v1/admin/cms/component-registry.php'],
    ['GET', '/api/v1/admin/cms/sections.php'],
    ['GET', '/api/v1/admin/cms/page-revisions.php'],
    ['GET', '/api/v1/admin/cms/page-preview.php'],
    ['POST', '/api/v1/admin/cms/page-duplicate.php'],
    ['POST', '/api/v1/admin/cms/page-restore.php'],
    ['POST', '/api/v1/admin/cms/section-reorder.php'],
    ['GET', '/api/v1/admin/cms/media.php'],
    ['GET', '/api/v1/admin/cms/seo.php'],
    ['GET', '/api/v1/admin/cms/navigation.php'],
    ['GET', '/api/v1/admin/cms/footer.php'],
] as [$method, $protectedPath]) {
    $res = $router->dispatch(new Request($method, $protectedPath, [], [], '', '127.0.0.1'));
    smokeAssert($res->statusCode() === 401, "Protected endpoint {$method} {$protectedPath} must enforce AuthMiddleware (401), got " . $res->statusCode());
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
