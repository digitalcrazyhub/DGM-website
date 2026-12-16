<?php declare(strict_types=1);

/**
 * Secure CLI-only rotation for the existing active super-admin credentials.
 *
 * Run interactively with the PHP CLI and no arguments. The script never
 * accepts passwords through arguments, environment variables, or files.
 */

use App\Config\DatabaseConfig;
use App\Repositories\ConnectionFactory;
use App\Utils\PasswordHasher;
use App\Utils\Sanitizer;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

if (PHP_SAPI !== 'cli') {
    if (!headers_sent()) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
    }
    echo '{"success":false,"error":{"code":"FORBIDDEN","message":"CLI execution required."}}';
    exit(1);
}

if (array_slice($argv ?? [], 1) !== []) {
    fwrite(STDERR, "[ERROR] Run this script without arguments so credentials are not exposed in shell history.\n");
    exit(1);
}

if (!function_exists('stream_isatty') || !@stream_isatty(STDIN)) {
    fwrite(STDERR, "[ERROR] Run this script from an interactive terminal; hidden password entry is required.\n");
    exit(1);
}

$backendRoot = dirname(__DIR__);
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

$pdo = null;
$password = '';
$passwordHash = '';
$transactionStarted = false;

try {
    $pdo = ConnectionFactory::getConnection($databaseConfig);

    $currentEmail = Sanitizer::normalizeEmail(dgmPromptVisibleLine('Current super-admin email: '));
    $newEmail = Sanitizer::normalizeEmail(dgmPromptVisibleLine('New super-admin email: '));

    foreach ([$currentEmail, $newEmail] as $email) {
        if (
            $email === ''
            || mb_strlen($email, 'UTF-8') > 190
            || filter_var($email, FILTER_VALIDATE_EMAIL) === false
        ) {
            throw new RuntimeException('Both email addresses must be valid and no longer than 190 characters.');
        }
    }

    $passwordHasher = new PasswordHasher();
    fwrite(
        STDOUT,
        sprintf(
            "\nPassword policy: %d-%d characters, with uppercase, lowercase, a digit, and a special symbol.\n",
            PasswordHasher::MIN_PASSWORD_LENGTH,
            PasswordHasher::MAX_PASSWORD_LENGTH
        )
    );

    for ($attempt = 0; $attempt < 3; $attempt++) {
        $candidate = dgmPromptHiddenLine('New password (input hidden): ');
        $policyErrors = $passwordHasher->validateStrength($candidate);
        if ($policyErrors !== []) {
            foreach ($policyErrors as $error) {
                fwrite(STDERR, "[POLICY] {$error}\n");
            }
            $candidate = '';
            continue;
        }

        $confirmation = dgmPromptHiddenLine('Confirm new password (input hidden): ');
        if (!hash_equals($candidate, $confirmation)) {
            fwrite(STDERR, "[INVALID] Passwords did not match.\n");
            $candidate = '';
            $confirmation = '';
            continue;
        }

        $password = $candidate;
        $candidate = '';
        $confirmation = '';
        break;
    }

    if ($password === '') {
        throw new RuntimeException('A valid, confirmed password was not entered.');
    }

    fwrite(
        STDOUT,
        "\nThis operation updates the one active super-admin only.\n"
        . "Current email: {$currentEmail}\n"
        . "New email:     {$newEmail}\n"
    );
    if (strtolower(trim(dgmPromptVisibleLine('Type "yes" to continue: '))) !== 'yes') {
        $password = '';
        fwrite(STDOUT, "[CANCELLED] No account was changed.\n");
        exit(0);
    }

    $passwordHash = $passwordHasher->hash($password);
    $password = '';

    $pdo->beginTransaction();
    $transactionStarted = true;

    $activeAdmins = $pdo->query(
        "SELECT `id`, `email` FROM `admin_users` WHERE `role` = 'super_admin' AND `is_active` = 1 FOR UPDATE"
    )->fetchAll(PDO::FETCH_ASSOC);

    if (count($activeAdmins) !== 1) {
        throw new RuntimeException('Aborted: the database does not contain exactly one active super-admin.');
    }

    $adminId = (int) $activeAdmins[0]['id'];
    $storedEmail = Sanitizer::normalizeEmail((string) $activeAdmins[0]['email']);
    if ($adminId <= 0 || !hash_equals($storedEmail, $currentEmail)) {
        throw new RuntimeException('Aborted: the current email does not identify the sole active super-admin.');
    }

    $duplicate = $pdo->prepare(
        'SELECT 1 FROM `admin_users` WHERE `email` = :email AND `id` <> :id LIMIT 1 FOR UPDATE'
    );
    $duplicate->execute(['email' => $newEmail, 'id' => $adminId]);
    if ($duplicate->fetchColumn() !== false) {
        throw new RuntimeException('Aborted: the new email is already assigned to another administrator.');
    }

    $update = $pdo->prepare(
        "UPDATE `admin_users`
         SET `email` = :email, `password_hash` = :password_hash
         WHERE `id` = :id AND `role` = 'super_admin' AND `is_active` = 1
         LIMIT 1"
    );
    $update->execute([
        'email' => $newEmail,
        'password_hash' => $passwordHash,
        'id' => $adminId,
    ]);

    if ($update->rowCount() !== 1) {
        throw new RuntimeException('Aborted: the administrator credentials were not updated.');
    }

    $pdo->commit();
    $transactionStarted = false;
    fwrite(STDOUT, sprintf("[OK] Credentials updated for the existing super-admin #%d.\n", $adminId));
} catch (InvalidArgumentException $exception) {
    if ($transactionStarted && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, '[INVALID] ' . $exception->getMessage() . "\n");
    exit(1);
} catch (RuntimeException $exception) {
    if ($transactionStarted && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, '[ERROR] ' . $exception->getMessage() . "\n");
    exit(1);
} catch (Throwable) {
    if ($transactionStarted && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, "[ERROR] Rotation failed; no credentials were committed. Verify the database service and schema.\n");
    exit(1);
} finally {
    $password = '';
    $passwordHash = '';
}

function dgmPromptVisibleLine(string $prompt): string
{
    fwrite(STDOUT, $prompt);
    $line = fgets(STDIN);
    return $line !== false ? trim($line, "\r\n") : '';
}

function dgmPromptHiddenLine(string $prompt): string
{
    if (PHP_OS_FAMILY === 'Windows') {
        $descriptorSpec = [
            0 => STDIN,
            1 => ['pipe', 'w'],
            2 => STDERR,
        ];
        $psCommand = '$secure = Read-Host -AsSecureString; '
            . '$pointer = [System.Runtime.InteropServices.Marshal]::SecureStringToBSTR($secure); '
            . 'try { [System.Runtime.InteropServices.Marshal]::PtrToStringBSTR($pointer) } '
            . 'finally { [System.Runtime.InteropServices.Marshal]::ZeroFreeBSTR($pointer) }';
        fwrite(STDOUT, $prompt);
        $process = @proc_open(
            ['powershell.exe', '-NoProfile', '-Command', $psCommand],
            $descriptorSpec,
            $pipes
        );
        if (!is_resource($process)) {
            throw new RuntimeException('Unable to start secure password input.');
        }

        $value = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $status = proc_close($process);
        fwrite(STDOUT, "\n");
        if ($status !== 0 || !is_string($value)) {
            throw new RuntimeException('Secure password input failed.');
        }
        return rtrim($value, "\r\n");
    }

    $sttyState = shell_exec('stty -g 2>/dev/null');
    if (!is_string($sttyState) || trim($sttyState) === '') {
        throw new RuntimeException('Unable to disable terminal echo for password input.');
    }

    fwrite(STDOUT, $prompt);
    exec('stty -echo');
    try {
        $line = fgets(STDIN);
    } finally {
        exec('stty ' . escapeshellarg(trim($sttyState)));
        fwrite(STDOUT, "\n");
    }

    return $line !== false ? rtrim($line, "\r\n") : '';
}

