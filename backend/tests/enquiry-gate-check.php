<?php declare(strict_types=1);

/**
 * DGM Facility Services — PHP 8.4 Enquiry Activation Gate & Privacy Safeguard Verification
 *
 * Execute on local Windows XAMPP once downloaded:
 *   C:\xampp\php\php.exe backend\tests\enquiry-gate-check.php
 */

$backendRoot = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'backend';
require_once $backendRoot . DIRECTORY_SEPARATOR . 'bootstrap' . DIRECTORY_SEPARATOR . 'autoload.php';

use App\Config\DatabaseConfig;
use App\Config\EnvLoader;
use App\Config\SecurityConfig;
use App\Controllers\EnquiryController;
use App\Middleware\EnquiryFeatureGateMiddleware;
use App\Repositories\EnquiryRepository;
use App\Services\DeduplicationService;
use App\Services\EnquirySubmissionService;
use App\Utils\Request;
use App\Utils\Response;

$failures = 0;
$assertTrue = static function (bool $condition, string $label) use (&$failures): void {
    if ($condition) {
        fwrite(STDOUT, "[PASS] {$label}\n");
    } else {
        $failures++;
        fwrite(STDERR, "[FAIL] {$label}\n");
    }
};

$clearGateEnv = static function (): void {
    EnvLoader::resetLoadedCache();
    unset($_ENV['ENQUIRY_SUBMISSIONS_ENABLED'], $_ENV['PRIVACY_POLICY_VERSION'], $_SERVER['ENQUIRY_SUBMISSIONS_ENABLED'], $_SERVER['PRIVACY_POLICY_VERSION']);
};

// 1. Missing configuration disables submissions
$clearGateEnv();
$cfgMissing = SecurityConfig::fromEnv();
$assertTrue($cfgMissing->isEnquirySubmissionEnabled() === false, 'Missing ENQUIRY_SUBMISSIONS_ENABLED fails closed (false)');

// 2. False / blank / invalid values disable submissions
foreach (['false', '0', 'no', 'off', '', '   ', 'invalid', 'enabled', '2'] as $badVal) {
    $clearGateEnv();
    $_ENV['ENQUIRY_SUBMISSIONS_ENABLED'] = $badVal;
    $cfg = SecurityConfig::fromEnv();
    $assertTrue($cfg->isEnquirySubmissionEnabled() === false, "ENQUIRY_SUBMISSIONS_ENABLED='{$badVal}' disables submissions");
}

// 3. Explicit true enables the backend gate
$clearGateEnv();
$_ENV['ENQUIRY_SUBMISSIONS_ENABLED'] = 'true';
$cfgTrue = SecurityConfig::fromEnv();
$assertTrue($cfgTrue->isEnquirySubmissionEnabled() === true, "ENQUIRY_SUBMISSIONS_ENABLED='true' enables backend gate");

// 4. Disabled middleware & controller return 503 ENQUIRY_SUBMISSIONS_DISABLED without touching DB or leaking details
$clearGateEnv();
$_ENV['ENQUIRY_SUBMISSIONS_ENABLED'] = 'false';
$disabledCfg = SecurityConfig::fromEnv();

$gateMw = new EnquiryFeatureGateMiddleware($disabledCfg);
$nextCalled = false;
$req = new Request(
    method: 'POST',
    path: '/api/v1/enquiries/create.php',
    headers: ['content-type' => 'application/json'],
    query: [],
    rawBody: '{"email":"customer@example.com","message":"My private enquiry payload"}',
    remoteAddr: '127.0.0.1',
);

$mwResponse = $gateMw->handle($req, static function () use (&$nextCalled): Response {
    $nextCalled = true;
    return Response::success();
});
$mwPayload = $mwResponse->payload();
$mwJson = $mwResponse->toJson();

$assertTrue($nextCalled === false, 'EnquiryFeatureGateMiddleware short-circuits before RateLimit/CSRF/Controller');
$assertTrue($mwResponse->statusCode() === 503, 'Disabled middleware returns HTTP 503');
$assertTrue(($mwPayload['error']['code'] ?? null) === 'ENQUIRY_SUBMISSIONS_DISABLED', 'Disabled middleware returns ENQUIRY_SUBMISSIONS_DISABLED');
$assertTrue(!str_contains($mwJson, 'ENQUIRY_SUBMISSIONS_ENABLED') && !str_contains($mwJson, 'customer@example.com'), 'Middleware 503 exposes no config details or customer data');

// 5. Direct controller and submission service calls fail closed without DB connections (DB config intentionally invalid to prove zero DB call)
$fakeDb = new DatabaseConfig('127.0.0.1', 3306, 'nonexistent_db', 'bad_user', '', 'utf8mb4');
$repo = new EnquiryRepository($fakeDb);
$dedup = new DeduplicationService($repo, $disabledCfg);
$service = new EnquirySubmissionService($repo, $dedup, $disabledCfg);
$controller = new EnquiryController($service, $disabledCfg);

$ctrlRes = $controller->create($req);
$ctrlPayload = $ctrlRes->payload();
$assertTrue($ctrlRes->statusCode() === 503, 'Direct EnquiryController::create returns HTTP 503 when disabled');
$assertTrue(($ctrlPayload['error']['code'] ?? null) === 'ENQUIRY_SUBMISSIONS_DISABLED', 'Direct controller returns ENQUIRY_SUBMISSIONS_DISABLED');

$svcOutcome = $service->submit(['email' => 'customer@example.com', 'message' => 'My private enquiry payload'], '127.0.0.1');
$assertTrue(($svcOutcome['outcome'] ?? null) === 'disabled', 'Direct EnquirySubmissionService::submit fails closed before DB inserts');

$clearGateEnv();

if ($failures > 0) {
    fwrite(STDERR, "\nTotal failures: {$failures}\n");
    exit(1);
}

fwrite(STDOUT, "\nAll PHP 8.4 enquiry gate & privacy checks passed cleanly.\n");
exit(0);
