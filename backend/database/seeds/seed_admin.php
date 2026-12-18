<?php declare(strict_types=1);

/**
 * DGM Facility Services — CLI-Only Initial Super Administrator Setup Script.
 *
 * Usage on Windows XAMPP (after running database/migrate.php):
 *   C:\xampp\php\php.exe dgm-website\backend\database\seeds\seed_admin.php
 *
 * Security guarantees:
 * - Strictly rejects web/browser execution with HTTP 403.
 * - No hardcoded passwords or hashes; the organization email is provided as a prompt default.
 * - Rejects CLI credential arguments so secrets never appear in shell history or process lists.
 * - Hides terminal echo during interactive password entry where supported.
 * - Prevents duplicate super_admin creation and never overwrites existing administrators.
 */

use App\Config\DatabaseConfig;
use App\Repositories\AdminUserRepository;
use App\Repositories\ConnectionFactory;
use App\Utils\PasswordHasher;
use App\Utils\Sanitizer;

if (PHP_SAPI !== 'cli') {
    if (!headers_sent()) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
    }
    echo json_encode([
        'success' => false,
        'error' => [
            'code' => 'FORBIDDEN',
            'message' => 'Administrator bootstrap may only be executed via the PHP CLI.',
        ],
    ], JSON_UNESCAPED_UNICODE);
    exit(1);
}

$cliArgs = array_slice($argv ?? [], 1);
if ($cliArgs !== []) {
    fwrite(
        STDERR,
        "[ERROR] Command-line arguments are not accepted. Run this script interactively with no arguments so credentials remain private.\n"
    );
    exit(1);
}

$backendRoot = dirname(__DIR__, 2);
$bootstrapFile = $backendRoot . DIRECTORY_SEPARATOR . 'bootstrap' . DIRECTORY_SEPARATOR . 'app.php';
if (!is_file($bootstrapFile)) {
    fwrite(STDERR, "[ERROR] Backend bootstrap file was not found.\n");
    exit(1);
}

/** @var array<string, mixed> $container */
$container = require $bootstrapFile;
$databaseConfig = $container['database'] ?? null;

if (!$databaseConfig instanceof DatabaseConfig) {
    fwrite(STDERR, "[ERROR] Database configuration failed to initialize.\n");
    exit(1);
}

fwrite(STDOUT, "DGM Facility Services — Initial Super Administrator Setup\n");
fwrite(STDOUT, "-------------------------------------------------------\n\n");

try {
    $pdo = ConnectionFactory::getConnection($databaseConfig);
    $pdo->query('SELECT 1')->fetchColumn();
} catch (Throwable $exception) {
    fwrite(STDERR, '[ERROR] ' . $exception->getMessage() . "\n");
    exit(1);
}

$adminRepository = new AdminUserRepository($databaseConfig);
$passwordHasher = new PasswordHasher();

try {
    if ($adminRepository->hasAnySuperAdmin()) {
        fwrite(
            STDERR,
            "[ABORTED] A super_admin account already exists in admin_users. This CLI tool never resets or duplicates existing administrators.\n"
        );
        exit(1);
    }
} catch (Throwable) {
    fwrite(
        STDERR,
        "[ERROR] Could not query admin_users table. Ensure database migrations 001–008 have been applied first.\n"
    );
    exit(1);
}

$fullName = '';
for ($attempt = 0; $attempt < 3; $attempt++) {
    $candidateName = Sanitizer::cleanSingleLine(promptVisibleLine('Administrator full name (2-120 chars): '));
    $nameLen = mb_strlen($candidateName, 'UTF-8');
    if ($nameLen >= 2 && $nameLen <= 120) {
        $fullName = $candidateName;
        break;
    }
    fwrite(STDERR, "[INVALID] Full name must be between 2 and 120 characters.\n");
}

if ($fullName === '') {
    fwrite(STDERR, "[ABORTED] Maximum invalid full-name attempts exceeded.\n");
    exit(1);
}

$email = '';
for ($attempt = 0; $attempt < 3; $attempt++) {
    $emailInput = promptVisibleLine('Administrator email address [dgmfacilityservices@gmail.com]: ');
    $candidateEmail = Sanitizer::normalizeEmail(
        $emailInput !== '' ? $emailInput : 'dgmfacilityservices@gmail.com'
    );
    if (
        $candidateEmail !== ''
        && mb_strlen($candidateEmail, 'UTF-8') <= 190
        && filter_var($candidateEmail, FILTER_VALIDATE_EMAIL) !== false
    ) {
        if ($adminRepository->findByEmail($candidateEmail) !== null) {
            fwrite(STDERR, "[ABORTED] An administrator with that email already exists.\n");
            exit(1);
        }
        $email = $candidateEmail;
        break;
    }
    fwrite(STDERR, "[INVALID] Enter a valid email address (max 190 characters).\n");
}

if ($email === '') {
    fwrite(STDERR, "[ABORTED] Maximum invalid email attempts exceeded.\n");
    exit(1);
}

fwrite(
    STDOUT,
    sprintf(
        "\nPassword Policy: %d-%d characters, including uppercase, lowercase, a digit, and a special symbol.\n",
        PasswordHasher::MIN_PASSWORD_LENGTH,
        PasswordHasher::MAX_PASSWORD_LENGTH
    )
);

$password = '';
for ($attempt = 0; $attempt < 3; $attempt++) {
    $first = promptHiddenLine('Enter password (input hidden): ');
    $policyErrors = $passwordHasher->validateStrength($first);
    if ($policyErrors !== []) {
        foreach ($policyErrors as $err) {
            fwrite(STDERR, "[POLICY] {$err}\n");
        }
        continue;
    }

    $confirm = promptHiddenLine('Confirm password (input hidden): ');
    if (!hash_equals($first, $confirm)) {
        fwrite(STDERR, "[INVALID] Passwords did not match. Please try again.\n");
        continue;
    }

    $password = $first;
    $first = '';
    $confirm = '';
    break;
}

if ($password === '') {
    fwrite(STDERR, "[ABORTED] Failed to capture a valid confirmed password.\n");
    exit(1);
}

fwrite(STDOUT, sprintf("\nReady to create initial super_admin account:\n  Full Name : %s\n  Email     : %s\n  Role      : super_admin\n\n", $fullName, $email));
$confirmation = strtolower(trim(promptVisibleLine('Type "yes" to confirm creation: ')));
if ($confirmation !== 'yes') {
    $password = '';
    fwrite(STDOUT, "[CANCELLED] No administrator account was created.\n");
    exit(0);
}

try {
    $passwordHash = $passwordHasher->hash($password);
    $password = '';

    $created = $adminRepository->create(
        fullName: $fullName,
        email: $email,
        passwordHash: $passwordHash,
        role: 'super_admin',
        isActive: true,
    );
    $passwordHash = '';

    fwrite(
        STDOUT,
        sprintf("[OK] Created initial super_admin #%d (%s) successfully.\n", $created->id, $created->email)
    );
    exit(0);
} catch (Throwable $exception) {
    $password = '';
    fwrite(STDERR, '[ERROR] ' . $exception->getMessage() . "\n");
    exit(1);
}

function promptVisibleLine(string $prompt): string
{
    fwrite(STDOUT, $prompt);
    $line = fgets(STDIN);
    if ($line === false) {
        return '';
    }

    return trim($line, "\r\n");
}

function promptHiddenLine(string $prompt): string
{
    $isTty = function_exists('stream_isatty') && @stream_isatty(STDIN);

    if ($isTty && PHP_OS_FAMILY === 'Windows') {
        $descriptorSpec = [
            0 => STDIN,
            1 => ['pipe', 'w'],
            2 => STDERR,
        ];
        fwrite(STDOUT, $prompt);
        $psCommand = '$s = Read-Host -AsSecureString; '
            . '$b = [System.Runtime.InteropServices.Marshal]::SecureStringToBSTR($s); '
            . 'try { [System.Runtime.InteropServices.Marshal]::PtrToStringAuto($b) } '
            . 'finally { [System.Runtime.InteropServices.Marshal]::ZeroFreeBSTR($b) }';
        $process = @proc_open(
            ['powershell.exe', '-NoProfile', '-Command', $psCommand],
            $descriptorSpec,
            $pipes
        );
        if (is_resource($process)) {
            $value = stream_get_contents($pipes[1]);
            fclose($pipes[1]);
            proc_close($process);
            fwrite(STDOUT, "\n");
            return is_string($value) ? rtrim($value, "\r\n") : '';
        }
    }

    if ($isTty && PHP_OS_FAMILY !== 'Windows') {
        fwrite(STDOUT, $prompt);
        @exec('stty -echo');
        $line = fgets(STDIN);
        @exec('stty echo');
        fwrite(STDOUT, "\n");
        return $line !== false ? rtrim($line, "\r\n") : '';
    }

    fwrite(STDOUT, $prompt);
    $line = fgets(STDIN);
    return $line !== false ? rtrim($line, "\r\n") : '';
}
