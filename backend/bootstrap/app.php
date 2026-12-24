<?php declare(strict_types=1);

use App\Config\AppConfig;
use App\Config\DatabaseConfig;
use App\Config\DomainCatalog;
use App\Config\EnvLoader;
use App\Config\MailConfig;
use App\Config\RecaptchaConfig;
use App\Config\SecurityConfig;

/**
 * Backend Application Bootstrap (Phase 1 Foundation).
 *
 * Responsibilities:
 * 1. Register PSR-4 autoloader.
 * 2. Load .env configuration safely.
 * 3. Initialize typed configuration objects.
 * 4. Apply configured timezone.
 * 5. Configure safe environment-aware error handling.
 *
 * Phase 1 boundaries:
 * - Zero database connections (no PDO).
 * - Zero session initialization.
 * - Zero API route execution.
 * - Zero SMTP activity.
 */

require_once __DIR__ . DIRECTORY_SEPARATOR . 'autoload.php';

$backendRoot = dirname(__DIR__);
$envPath = $backendRoot . DIRECTORY_SEPARATOR . '.env';

EnvLoader::load($envPath, false);

$appConfig = AppConfig::fromEnv();
$databaseConfig = DatabaseConfig::fromEnv();
$mailConfig = MailConfig::fromEnv();
$recaptchaConfig = RecaptchaConfig::fromEnv();
$securityConfig = SecurityConfig::fromEnv($appConfig);

date_default_timezone_set($appConfig->timezone);

$logDir = $backendRoot . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'logs';
$errorLogPath = $logDir . DIRECTORY_SEPARATOR . 'php-errors.log';

error_reporting(E_ALL);
if (is_dir($logDir) && is_writable($logDir)) {
    ini_set('log_errors', '1');
    ini_set('error_log', $errorLogPath);
}

if ($appConfig->isProduction() || !$appConfig->debug) {
    ini_set('display_errors', '0');
    ini_set('display_startup_errors', '0');
} else {
    ini_set('display_errors', PHP_SAPI === 'cli' ? '1' : '0');
    ini_set('display_startup_errors', PHP_SAPI === 'cli' ? '1' : '0');
}

set_error_handler(static function (
    int $severity,
    string $message,
    string $file,
    int $line
): bool {
    if (!(error_reporting() & $severity)) {
        return false;
    }

    throw new ErrorException($message, 0, $severity, $file, $line);
});

set_exception_handler(static function (Throwable $exception) use ($appConfig, $errorLogPath, $logDir): void {
    $correlationId = bin2hex(random_bytes(8));
    $logEntry = sprintf(
        "[%s] [%s] Uncaught %s: %s in %s:%d\n",
        gmdate('c'),
        $correlationId,
        $exception::class,
        $exception->getMessage(),
        basename($exception->getFile()),
        $exception->getLine()
    );

    if (is_dir($logDir) && is_writable($logDir)) {
        @error_log($logEntry, 3, $errorLogPath);
    }

    if (PHP_SAPI === 'cli') {
        $output = ($appConfig->debug && !$appConfig->isProduction())
            ? sprintf("[%s] %s: %s\n", $correlationId, $exception::class, $exception->getMessage())
            : sprintf("An internal application error occurred. Reference: %s\n", $correlationId);
        fwrite(STDERR, $output);
        exit(1);
    }

    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
    }

    // Never expose internal paths, SQL details, or stack traces in web/production output
    $payload = [
        'success' => false,
        'error' => [
            'code' => 'INTERNAL_ERROR',
            'message' => 'An internal error occurred.',
            'reference' => $correlationId,
        ],
    ];

    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
    exit(1);
});

return [
    'root' => $backendRoot,
    'app' => $appConfig,
    'database' => $databaseConfig,
    'mail' => $mailConfig,
    'recaptcha' => $recaptchaConfig,
    'security' => $securityConfig,
    'catalog' => DomainCatalog::class,
];
