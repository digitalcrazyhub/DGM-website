<?php declare(strict_types=1);

/**
 * DGM Facility Services — PHP 8.4 Backend Foundation Verification Suite
 *
 * Execute on local Windows XAMPP:
 *   C:\xampp\php\php.exe backend\tests\foundation-check.php
 */

$backendRoot = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'backend';
$failures = 0;

$assertTrue = static function (bool $condition, string $label) use (&$failures): void {
    if ($condition) {
        fwrite(STDOUT, "[PASS] {$label}\n");
    } else {
        $failures++;
        fwrite(STDERR, "[FAIL] {$label}\n");
    }
};

// 1. Verify PHP 8.4+ runtime
$assertTrue(PHP_VERSION_ID >= 80400, 'PHP runtime version is 8.4 or newer (' . PHP_VERSION . ')');

// 2. Load bootstrap/autoload.php & verify namespace resolution
require_once $backendRoot . DIRECTORY_SEPARATOR . 'bootstrap' . DIRECTORY_SEPARATOR . 'autoload.php';

$assertTrue(class_exists(\App\Config\EnvLoader::class), 'Autoloader resolves App\\Config\\EnvLoader');
$assertTrue(class_exists(\App\Config\AppConfig::class), 'Autoloader resolves App\\Config\\AppConfig');
$assertTrue(class_exists(\App\Config\DatabaseConfig::class), 'Autoloader resolves App\\Config\\DatabaseConfig');
$assertTrue(class_exists(\App\Config\MailConfig::class), 'Autoloader resolves App\\Config\\MailConfig');
$assertTrue(class_exists(\App\Config\SecurityConfig::class), 'Autoloader resolves App\\Config\\SecurityConfig');
$assertTrue(class_exists(\App\Config\DomainCatalog::class), 'Autoloader resolves App\\Config\\DomainCatalog');

// 3. Test EnvLoader parsing: comments, blank values, quoted strings, no overwrite
\App\Config\EnvLoader::resetLoadedCache();
$parsed = \App\Config\EnvLoader::parseLines(
    "# Comment line\n\nAPP_NAME=\"DGM Facility Services\"\nEMPTY_VAL=\nSINGLE_Q='Hasthinapuram # Chennai'\nAPP_ENV=local # inline comment\n"
);
$assertTrue(($parsed['APP_NAME'] ?? null) === 'DGM Facility Services', 'EnvLoader parses double-quoted values');
$assertTrue(($parsed['EMPTY_VAL'] ?? null) === '', 'EnvLoader handles blank values cleanly');
$assertTrue(($parsed['SINGLE_Q'] ?? null) === 'Hasthinapuram # Chennai', 'EnvLoader preserves # inside single quotes');
$assertTrue(($parsed['APP_ENV'] ?? null) === 'local', 'EnvLoader strips trailing inline comments');

$_ENV['DGM_TEST_LOCKED'] = 'existing_value';
$tmpEnv = __DIR__ . DIRECTORY_SEPARATOR . '.tmp-foundation-env-' . bin2hex(random_bytes(4));
$written = @file_put_contents($tmpEnv, "DGM_TEST_LOCKED=override_attempt\nDGM_TEST_FRESH=fresh_value\n");
if ($written !== false) {
    \App\Config\EnvLoader::load($tmpEnv, true);
    @unlink($tmpEnv);
    $assertTrue(\App\Config\EnvLoader::get('DGM_TEST_LOCKED') === 'existing_value', 'EnvLoader does not overwrite pre-existing env variables');
    $assertTrue(\App\Config\EnvLoader::get('DGM_TEST_FRESH') === 'fresh_value', 'EnvLoader loads fresh keys from .env');
} else {
    $assertTrue(false, 'Unable to write temporary EnvLoader test fixture inside backend/tests');
}
unset($_ENV['DGM_TEST_LOCKED']);
\App\Config\EnvLoader::resetLoadedCache();

// 4. Test missing required .env throws safe RuntimeException without exposing filesystem path
$missingSecretPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'nonexistent_dgm_secret_env_' . bin2hex(random_bytes(4));
$threwSafeError = false;
try {
    \App\Config\EnvLoader::load($missingSecretPath, true);
} catch (RuntimeException $e) {
    $threwSafeError = !str_contains($e->getMessage(), $missingSecretPath);
}
$assertTrue($threwSafeError, 'EnvLoader handles missing required .env without leaking path');

// 5. Verify AppConfig reads environment and defaults debug=false in production
$_ENV['APP_ENV'] = 'production';
unset($_ENV['APP_DEBUG']);
$prodConfig = \App\Config\AppConfig::fromEnv();
$assertTrue($prodConfig->env === 'production' && $prodConfig->debug === false, 'AppConfig defaults APP_DEBUG to false when APP_ENV=production');
$prodSec = \App\Config\SecurityConfig::fromEnv($prodConfig);
$assertTrue($prodSec->cookieSecure === true, 'SecurityConfig defaults cookieSecure=true in production');
unset($_ENV['APP_ENV']);

// 6. Verify DomainCatalog contains strictly the 9 approved services
$services = \App\Config\DomainCatalog::services();
$assertTrue(count($services) === 9, 'DomainCatalog contains exactly 9 approved services');
$assertTrue(\App\Config\DomainCatalog::isApprovedServiceSlug('electrical-services') === true, 'DomainCatalog recognizes Electrical Services');
$assertTrue(\App\Config\DomainCatalog::isApprovedServiceSlug('waterproofing-services') === true, 'DomainCatalog recognizes Waterproofing Services');
$assertTrue(\App\Config\DomainCatalog::isApprovedServiceSlug('maintenance-contract') === false, 'DomainCatalog does not treat Maintenance Contracts as a service');
$assertTrue(\App\Config\DomainCatalog::isApprovedServiceSlug('general-enquiry') === false, 'DomainCatalog does not treat General Enquiry as a service');

// 7. Bootstrap execution check: zero sessions, zero DB, clean config context
$context = require $backendRoot . DIRECTORY_SEPARATOR . 'bootstrap' . DIRECTORY_SEPARATOR . 'app.php';
$assertTrue(is_array($context) && ($context['app'] ?? null) instanceof \App\Config\AppConfig, 'bootstrap/app.php returns initialized AppConfig context');
$assertTrue(session_status() === PHP_SESSION_NONE, 'bootstrap/app.php does NOT initialize PHP sessions in Phase 1');

// 8. DEF-010: Production & local-development Origin validation, port config, and spoof/malformed rejection
$prevEnv = [
    'APP_ENV' => $_ENV['APP_ENV'] ?? null,
    'APP_URL' => $_ENV['APP_URL'] ?? null,
    'APP_LOCAL_ORIGINS' => $_ENV['APP_LOCAL_ORIGINS'] ?? null,
    'APP_DEBUG' => $_ENV['APP_DEBUG'] ?? null,
];
try {
    $_ENV['APP_ENV'] = 'production';
    $_ENV['APP_URL'] = 'https://dgmfacilityservices.com';
    $_ENV['APP_LOCAL_ORIGINS'] = 'http://localhost:8080,http://127.0.0.1:8000';
    $prodFromEnv = \App\Config\AppConfig::fromEnv();
    $assertTrue($prodFromEnv->localAllowedOrigins === [], 'AppConfig ignores APP_LOCAL_ORIGINS when APP_ENV=production');

    $prodMw = new \App\Middleware\SecurityHeadersMiddleware(
        new \App\Config\AppConfig('DGM', 'production', false, 'Asia/Kolkata', 'https://dgmfacilityservices.com', ['http://localhost:8080'])
    );
    $passNext = static fn (\App\Utils\Request $r): \App\Utils\Response => \App\Utils\Response::success(['ok' => true]);

    $prodPost = static fn (?string $origin): \App\Utils\Response => $prodMw->handle(
        new \App\Utils\Request('POST', '/api/v1/enquiries/create.php', $origin !== null ? ['origin' => $origin] : [], [], '{}', '127.0.0.1'),
        $passNext
    );

    $assertTrue($prodPost('https://dgmfacilityservices.com')->statusCode() === 200, 'Production accepts exact configured HTTPS APP_URL origin');
    $assertTrue($prodPost('https://dgmfacilityservices.com:443')->statusCode() === 200, 'Production accepts default port 443 matching HTTPS APP_URL');
    $assertTrue($prodPost('http://dgmfacilityservices.com')->statusCode() === 403, 'Production rejects HTTP origin when HTTPS APP_URL configured');
    $assertTrue($prodPost('https://www.dgmfacilityservices.com')->statusCode() === 403, 'Production rejects unconfigured subdomain origin');
    $assertTrue($prodPost('https://evil.example')->statusCode() === 403, 'Production rejects external origin');
    $assertTrue($prodPost('http://localhost')->statusCode() === 403, 'Production rejects localhost even with fallback allowances');
    $assertTrue($prodPost('http://127.0.0.1')->statusCode() === 403, 'Production rejects 127.0.0.1');
    $assertTrue($prodPost('http://dgm.local')->statusCode() === 403, 'Production rejects dgm.local');
    $assertTrue($prodPost('http://localhost:8080')->statusCode() === 403, 'Production ignores injected localAllowedOrigins custom port');
    $assertTrue($prodPost(null)->statusCode() === 200, 'Missing Origin header passes origin check to downstream CSRF/Auth middleware');

    $stagingMw = new \App\Middleware\SecurityHeadersMiddleware(
        new \App\Config\AppConfig('DGM', 'staging', false, 'Asia/Kolkata', 'https://staging.dgmfacilityservices.com', ['http://localhost:8080'])
    );
    $assertTrue(
        $stagingMw->handle(new \App\Utils\Request('POST', '/api/v1/admin/login.php', ['origin' => 'http://localhost'], [], '{}', '127.0.0.1'), $passNext)->statusCode() === 403,
        'Staging rejects localhost origin'
    );

    $_ENV['APP_ENV'] = 'local';
    $_ENV['APP_URL'] = 'http://dgm.local';
    $_ENV['APP_LOCAL_ORIGINS'] = 'http://localhost:8080, https://127.0.0.1:8443, https://attacker.example';
    $localFromEnv = \App\Config\AppConfig::fromEnv();
    $localMw = new \App\Middleware\SecurityHeadersMiddleware($localFromEnv);
    $localPost = static fn (?string $origin): \App\Utils\Response => $localMw->handle(
        new \App\Utils\Request('POST', '/api/v1/admin/login.php', $origin !== null ? ['origin' => $origin] : [], [], '{}', '127.0.0.1'),
        $passNext
    );

    $assertTrue($localPost('http://dgm.local')->statusCode() === 200, 'Local mode accepts http://dgm.local');
    $assertTrue($localPost('http://localhost')->statusCode() === 200, 'Local mode accepts http://localhost');
    $assertTrue($localPost('https://localhost')->statusCode() === 200, 'Local mode accepts https://localhost');
    $assertTrue($localPost('http://127.0.0.1')->statusCode() === 200, 'Local mode accepts http://127.0.0.1');
    $assertTrue($localPost('https://127.0.0.1')->statusCode() === 200, 'Local mode accepts https://127.0.0.1');
    $assertTrue($localPost('http://[::1]')->statusCode() === 200, 'Local mode accepts IPv6 loopback http://[::1]');
    $assertTrue($localPost('http://localhost:8080')->statusCode() === 200, 'Local mode accepts configured local custom port 8080');
    $assertTrue($localPost('https://127.0.0.1:8443')->statusCode() === 200, 'Local mode accepts configured local HTTPS custom port 8443');
    $assertTrue($localPost('http://localhost:9999')->statusCode() === 403, 'Local mode rejects unconfigured local port 9999');
    $assertTrue($localPost('https://attacker.example')->statusCode() === 403, 'Local mode ignores non-loopback origin injected into APP_LOCAL_ORIGINS');
    $assertTrue($localPost('http://localhost.attacker.example')->statusCode() === 403, 'Local mode rejects localhost.attacker.example lookalike');
    $assertTrue($localPost('http://sub.localhost')->statusCode() === 403, 'Local mode rejects subdomain lookalike sub.localhost');
    $assertTrue($localPost('http://dgm.local.evil.example')->statusCode() === 403, 'Local mode rejects dgm.local suffix lookalike');
    $assertTrue($localPost('http://127.0.0.1.nip.io')->statusCode() === 403, 'Local mode rejects 127.0.0.1 lookalike domain');
    $assertTrue($localPost('http://localhost/admin')->statusCode() === 403, 'Rejects Origin containing path');
    $assertTrue($localPost('http://localhost/')->statusCode() === 403, 'Rejects Origin containing trailing slash path');
    $assertTrue($localPost('http://user:pass@localhost')->statusCode() === 403, 'Rejects Origin containing credentials');
    $assertTrue($localPost('http://localhost?foo=bar')->statusCode() === 403, 'Rejects Origin containing query string');
    $assertTrue($localPost('http://localhost?')->statusCode() === 403, 'Rejects Origin containing trailing question mark');
    $assertTrue($localPost('http://localhost#frag')->statusCode() === 403, 'Rejects Origin containing fragment');
    $assertTrue($localPost('http://localhost#')->statusCode() === 403, 'Rejects Origin containing trailing hash');
    $assertTrue($localPost('null')->statusCode() === 403, 'Rejects literal null Origin header');
    $assertTrue($localPost('')->statusCode() === 403, 'Rejects explicit blank Origin header');
    $assertTrue($localPost('ftp://localhost')->statusCode() === 403, 'Rejects non-HTTP(S) Origin scheme');
    $assertTrue($localPost('http://localhost:0')->statusCode() === 403, 'Rejects invalid port 0');
    $assertTrue($localPost('http://localhost:70000')->statusCode() === 403, 'Rejects out-of-range port 70000');
    $assertTrue($localPost('http://localhost:abc')->statusCode() === 403, 'Rejects non-numeric port');
    $acaoHeader = 'Access-Control-' . 'Allow-Origin';
    $assertTrue($localPost('http://localhost:9999')->header($acaoHeader) === null, 'Never emits permissive CORS origin header');

    $tmpSessDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dgm_fc_sess_' . bin2hex(random_bytes(4));
    @mkdir($tmpSessDir, 0700, true);
    $prevSavePath = @ini_get('session.save_path');
    @ini_set('session.save_path', $tmpSessDir);

    $csrfSecCfg = \App\Config\SecurityConfig::fromEnv($localFromEnv);
    $csrfSession = new \App\Utils\SessionManager($csrfSecCfg);
    $csrfTokenMgr = new \App\Utils\CsrfToken($csrfSession, $csrfSecCfg);
    $csrfMw = new \App\Middleware\CsrfMiddleware($csrfTokenMgr, $csrfSecCfg);
    try {
        $withOriginNoCsrf = $localMw->handle(
            new \App\Utils\Request('POST', '/api/v1/admin/cms/page-update.php', ['origin' => 'http://localhost'], [], '{}', '127.0.0.1'),
            static fn (\App\Utils\Request $r): \App\Utils\Response => $csrfMw->handle($r, $passNext)
        );
        $assertTrue(
            $withOriginNoCsrf->statusCode() === 403 && ($withOriginNoCsrf->payload()['error']['code'] ?? null) === 'CSRF_INVALID',
            'Valid local Origin still requires valid CSRF token (403 CSRF_INVALID)'
        );
        $missingOriginNoCsrf = $localMw->handle(
            new \App\Utils\Request('POST', '/api/v1/admin/cms/page-update.php', [], [], '{}', '127.0.0.1'),
            static fn (\App\Utils\Request $r): \App\Utils\Response => $csrfMw->handle($r, $passNext)
        );
        $assertTrue(
            $missingOriginNoCsrf->statusCode() === 403 && ($missingOriginNoCsrf->payload()['error']['code'] ?? null) === 'CSRF_INVALID',
            'Missing Origin still requires valid CSRF token (403 CSRF_INVALID)'
        );
        $validCsrfToken = $csrfTokenMgr->getOrCreate(false);
        $withOriginValidCsrf = $localMw->handle(
            new \App\Utils\Request('POST', '/api/v1/admin/cms/page-update.php', ['origin' => 'http://localhost', 'x-csrf-token' => $validCsrfToken], [], '{}', '127.0.0.1'),
            static fn (\App\Utils\Request $r): \App\Utils\Response => $csrfMw->handle($r, $passNext)
        );
        $assertTrue(
            $withOriginValidCsrf->statusCode() === 200,
            'Valid local Origin + valid CSRF token succeeds cleanly (200)'
        );
    } finally {
        if ($csrfSession->isActive()) {
            $csrfSession->destroy(false);
        }
        if (is_string($prevSavePath)) {
            @ini_set('session.save_path', $prevSavePath);
        }
        foreach (@glob($tmpSessDir . DIRECTORY_SEPARATOR . '*') ?: [] as $sessFile) {
            @unlink($sessFile);
        }
        @rmdir($tmpSessDir);
    }
} finally {
    foreach ($prevEnv as $k => $v) {
        if ($v === null) {
            unset($_ENV[$k]);
        } else {
            $_ENV[$k] = $v;
        }
    }
}

if ($failures > 0) {
    fwrite(STDERR, "\nTotal failures: {$failures}\n");
    exit(1);
}

fwrite(STDOUT, "\nAll PHP 8.4 foundation checks passed cleanly.\n");
exit(0);
