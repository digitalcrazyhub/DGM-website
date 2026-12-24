<?php declare(strict_types=1);

/**
 * DGM Facility Services — PHP 8.4 reCAPTCHA v3 Configuration & Verification Runtime Check
 *
 * Execute locally (isolated unit checks, no external HTTP requests):
 *   C:\xampp\php\php.exe backend\tests\recaptcha-check.php
 */

$backendRoot = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'backend';
require_once $backendRoot . DIRECTORY_SEPARATOR . 'bootstrap' . DIRECTORY_SEPARATOR . 'autoload.php';

use App\Config\EnvLoader;
use App\Config\RecaptchaConfig;
use App\Services\RecaptchaVerifier;

$failures = 0;
$assertTrue = static function (bool $condition, string $label) use (&$failures): void {
    if ($condition) {
        fwrite(STDOUT, "[PASS] {$label}\n");
    } else {
        $failures++;
        fwrite(STDERR, "[FAIL] {$label}\n");
    }
};

$resetEnv = static function (): void {
    EnvLoader::resetLoadedCache();
    foreach ([
        'RECAPTCHA_ENABLED',
        'RECAPTCHA_SITE_KEY',
        'RECAPTCHA_SECRET_KEY',
        'RECAPTCHA_MIN_SCORE',
        'RECAPTCHA_ACTION',
        'RECAPTCHA_TIMEOUT',
    ] as $key) {
        unset($_ENV[$key], $_SERVER[$key]);
    }
};

// 1. Fail-closed defaults
$resetEnv();
$defaultCfg = RecaptchaConfig::fromEnv();
$assertTrue($defaultCfg->isEnabled() === false, 'Missing RECAPTCHA_ENABLED fails closed (false)');
$assertTrue($defaultCfg->isConfiguredAndEnabled() === false, 'Default RecaptchaConfig is not enabled');

foreach (['false', '0', 'no', 'off', '', 'invalid'] as $badFlag) {
    $resetEnv();
    $_ENV['RECAPTCHA_ENABLED'] = $badFlag;
    $cfg = RecaptchaConfig::fromEnv();
    $assertTrue($cfg->isEnabled() === false, "RECAPTCHA_ENABLED='{$badFlag}' keeps reCAPTCHA disabled");
}

// 2. Incomplete keys fail closed
$resetEnv();
$_ENV['RECAPTCHA_ENABLED'] = 'true';
$_ENV['RECAPTCHA_SITE_KEY'] = 'test-site-key';
$incompleteCfg = RecaptchaConfig::fromEnv();
$assertTrue($incompleteCfg->isConfiguredAndEnabled() === false, 'Missing RECAPTCHA_SECRET_KEY fails closed');

// 3. Complete config & secret redaction
$_ENV['RECAPTCHA_SECRET_KEY'] = 'super-secret-recaptcha-key';
$_ENV['RECAPTCHA_MIN_SCORE'] = '0.6';
$_ENV['RECAPTCHA_ACTION'] = 'contact_enquiry';
$validCfg = RecaptchaConfig::fromEnv();
$assertTrue($validCfg->isConfiguredAndEnabled() === true, 'Complete reCAPTCHA config enables cleanly');
$debugText = print_r($validCfg, true);
$assertTrue(
    !str_contains($debugText, 'super-secret-recaptcha-key'),
    'RecaptchaConfig::__debugInfo() masks secret key'
);

// 4. Disabled verifier passes cleanly
$disabledVerifier = new RecaptchaVerifier($defaultCfg);
$resDisabled = $disabledVerifier->verify('');
$assertTrue($resDisabled['ok'] === true && $resDisabled['code'] === RecaptchaVerifier::CODE_DISABLED, 'Disabled verifier returns disabled/ok');

// 5. Incomplete verifier returns configuration_error
$incompleteVerifier = new RecaptchaVerifier($incompleteCfg);
$resIncomplete = $incompleteVerifier->verify('some-token');
$assertTrue($resIncomplete['ok'] === false && $resIncomplete['code'] === RecaptchaVerifier::CODE_CONFIGURATION_ERROR, 'Incomplete verifier returns configuration_error');

// 6. Missing token returns missing_token
$missingVerifier = new RecaptchaVerifier($validCfg);
$resMissing = $missingVerifier->verify('   ');
$assertTrue($resMissing['ok'] === false && $resMissing['code'] === RecaptchaVerifier::CODE_MISSING_TOKEN, 'Blank token returns missing_token');

// 7. Google rejection returns verification_failed
$rejectVerifier = new RecaptchaVerifier(
    $validCfg,
    null,
    static fn (): string => json_encode(['success' => false, 'error-codes' => ['invalid-input-response']]) ?: ''
);
$resReject = $rejectVerifier->verify('bad-token');
$assertTrue($resReject['ok'] === false && $resReject['code'] === RecaptchaVerifier::CODE_VERIFICATION_FAILED, 'Rejected token returns verification_failed');

// 8. Action mismatch returns verification_failed
$actionMismatchVerifier = new RecaptchaVerifier(
    $validCfg,
    null,
    static fn (): string => json_encode(['success' => true, 'action' => 'login', 'score' => 0.9]) ?: ''
);
$resAction = $actionMismatchVerifier->verify('wrong-action-token');
$assertTrue($resAction['ok'] === false && $resAction['code'] === RecaptchaVerifier::CODE_VERIFICATION_FAILED, 'Action mismatch returns verification_failed');

// 9. Low score returns low_score
$lowScoreVerifier = new RecaptchaVerifier(
    $validCfg,
    null,
    static fn (): string => json_encode(['success' => true, 'action' => 'contact_enquiry', 'score' => 0.2]) ?: ''
);
$resLow = $lowScoreVerifier->verify('bot-token');
$assertTrue($resLow['ok'] === false && $resLow['code'] === RecaptchaVerifier::CODE_LOW_SCORE, 'Score below threshold returns low_score');

// 10. Valid high-score token returns verified
$okVerifier = new RecaptchaVerifier(
    $validCfg,
    null,
    static fn (): string => json_encode(['success' => true, 'action' => 'contact_enquiry', 'score' => 0.9]) ?: ''
);
$resOk = $okVerifier->verify('good-token');
$assertTrue($resOk['ok'] === true && $resOk['code'] === RecaptchaVerifier::CODE_VERIFIED && $resOk['score'] === 0.9, 'High-score matching token returns verified');

// 11. Empty/unavailable response returns unavailable
$unavailableVerifier = new RecaptchaVerifier(
    $validCfg,
    null,
    static fn (): ?string => null
);
$resUnavail = $unavailableVerifier->verify('good-token');
$assertTrue($resUnavail['ok'] === false && $resUnavail['code'] === RecaptchaVerifier::CODE_UNAVAILABLE, 'Null transport response returns unavailable');

$resetEnv();

if ($failures > 0) {
    fwrite(STDERR, "\nTotal failures: {$failures}\n");
    exit(1);
}

fwrite(STDOUT, "\nAll PHP 8.4 reCAPTCHA v3 configuration & verification checks passed cleanly.\n");
exit(0);
