<?php declare(strict_types=1);

/**
 * DGM Facility Services — CLI-Only MySQL Database Migration Runner.
 *
 * Usage:
 *   php backend/database/migrate.php
 *   php backend/database/migrate.php --status
 *
 * Important MySQL / MariaDB DDL Limitation:
 * - Statements such as CREATE TABLE trigger implicit commits in MySQL/MariaDB and
 *   cannot be rolled back via SQL transactions. This runner intentionally avoids
 *   wrapping DDL migrations in misleading transactions (which would also raise
 *   PDOException in PHP 8.x when calling commit/rollBack after an implicit commit).
 * - Instead, migrations run strictly in ascending numerical order, fail immediately
 *   on error, never auto-drop tables or delete data, and verify SHA-256 checksums in
 *   `schema_migrations` so reruns remain safe and idempotent.
 */

use App\Config\DatabaseConfig;
use App\Repositories\ConnectionFactory;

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
            'message' => 'Database migrations may only be executed via the PHP CLI.',
        ],
    ], JSON_UNESCAPED_UNICODE);
    exit(1);
}

$statusOnly = false;
$cliArgs = array_slice($argv ?? [], 1);
foreach ($cliArgs as $arg) {
    if ($arg === '--status') {
        $statusOnly = true;
        continue;
    }
    fwrite(STDERR, sprintf("[ERROR] Unsupported argument '%s'. Supported: --status\n", $arg));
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

$migrationsDir = __DIR__ . DIRECTORY_SEPARATOR . 'migrations';
if (!is_dir($migrationsDir)) {
    fwrite(STDERR, "[ERROR] Migrations directory is missing.\n");
    exit(1);
}

try {
    $migrationFiles = discoverMigrations($migrationsDir);
} catch (RuntimeException $e) {
    fwrite(STDERR, '[ERROR] ' . $e->getMessage() . "\n");
    exit(1);
}

if ($migrationFiles === []) {
    fwrite(STDERR, "[ERROR] No numbered SQL migration files were found.\n");
    exit(1);
}

fwrite(STDOUT, "DGM Facility Services — MySQL Migration Runner\n");
fwrite(STDOUT, "Note: MySQL DDL statements commit implicitly; reruns rely on schema_migrations and idempotent SQL.\n\n");

try {
    $pdo = ConnectionFactory::getConnection($databaseConfig);
    $pdo->query('SELECT 1')->fetchColumn();
} catch (Throwable $e) {
    fwrite(STDERR, '[ERROR] ' . $e->getMessage() . "\n");
    exit(1);
}

fwrite(STDOUT, "[OK] Connected to MySQL database via PDO (charset=utf8mb4, time_zone=+00:00).\n");

try {
    $appliedMap = fetchAppliedMigrations($pdo);
} catch (Throwable $e) {
    fwrite(STDERR, "[ERROR] Unable to inspect schema_migrations tracking state.\n");
    exit(1);
}

if ($statusOnly) {
    foreach ($migrationFiles as $filename => $path) {
        $sql = readMigrationSql($path);
        $checksum = computeSqlChecksum($sql);
        if (array_key_exists($filename, $appliedMap)) {
            $state = hash_equals($appliedMap[$filename], $checksum) ? 'APPLIED' : 'CHECKSUM_MISMATCH';
        } else {
            $state = 'PENDING';
        }
        fwrite(STDOUT, sprintf("  [%-17s] %s\n", $state, $filename));
    }
    exit(0);
}

$appliedCount = 0;
$skippedCount = 0;

foreach ($migrationFiles as $filename => $path) {
    try {
        $sql = readMigrationSql($path);
    } catch (RuntimeException $e) {
        fwrite(STDERR, '[ERROR] ' . $e->getMessage() . "\n");
        exit(1);
    }

    $checksum = computeSqlChecksum($sql);

    if (array_key_exists($filename, $appliedMap)) {
        if (!hash_equals($appliedMap[$filename], $checksum)) {
            fwrite(
                STDERR,
                sprintf(
                    "[ERROR] Checksum mismatch for already-applied migration '%s'. Refusing to modify existing schema automatically.\n",
                    $filename
                )
            );
            exit(1);
        }

        fwrite(STDOUT, sprintf("[SKIP]    %s (already applied)\n", $filename));
        $skippedCount++;
        continue;
    }

    $statements = splitSqlStatements($sql);
    if ($statements === []) {
        fwrite(STDERR, sprintf("[ERROR] Migration '%s' contains no executable SQL statements.\n", $filename));
        exit(1);
    }

    try {
        foreach ($statements as $index => $statement) {
            $pdo->exec($statement);
        }

        $recordStmt = $pdo->prepare(
            'INSERT INTO `schema_migrations` (`migration`, `checksum`) VALUES (:migration, :checksum)'
        );
        $recordStmt->execute([
            ':migration' => $filename,
            ':checksum' => $checksum,
        ]);

        fwrite(STDOUT, sprintf("[APPLIED] %s (%d statement%s)\n", $filename, count($statements), count($statements) === 1 ? '' : 's'));
        $appliedCount++;
    } catch (Throwable $e) {
        fwrite(
            STDERR,
            sprintf(
                "[FAILED]  %s aborted without dropping existing tables: %s\n",
                $filename,
                sanitizeSqlError($e)
            )
        );
        exit(1);
    }
}

fwrite(
    STDOUT,
    sprintf("\n[DONE] Migrations complete. Applied: %d, Skipped: %d, Total discovered: %d.\n", $appliedCount, $skippedCount, count($migrationFiles))
);
exit(0);

/**
 * Discover and validate numbered SQL migration files strictly in numeric order.
 *
 * @return array<string, string> Map of filename => absolute file path sorted numerically
 */
function discoverMigrations(string $migrationsDir): array
{
    $entries = @scandir($migrationsDir);
    if ($entries === false) {
        throw new RuntimeException('Unable to scan migrations directory.');
    }

    $indexed = [];
    foreach ($entries as $entry) {
        if ($entry === '.' || $entry === '..' || !str_ends_with($entry, '.sql')) {
            continue;
        }

        if (preg_match('/^(\d{3})_[a-z0-9_]+\.sql$/', $entry, $matches) !== 1) {
            throw new RuntimeException(sprintf("Invalid migration filename '%s'. Expected NNN_name.sql format.", $entry));
        }

        $prefix = (int) $matches[1];
        if (array_key_exists($prefix, $indexed)) {
            throw new RuntimeException(sprintf('Duplicate migration sequence number %03d detected.', $prefix));
        }

        $fullPath = $migrationsDir . DIRECTORY_SEPARATOR . $entry;
        if (!is_file($fullPath)) {
            throw new RuntimeException(sprintf("Migration file '%s' is not readable.", $entry));
        }

        $indexed[$prefix] = ['name' => $entry, 'path' => $fullPath];
    }

    ksort($indexed, SORT_NUMERIC);

    $ordered = [];
    foreach ($indexed as $item) {
        $ordered[$item['name']] = $item['path'];
    }

    return $ordered;
}

/**
 * Query applied migrations if schema_migrations exists; return [] on fresh database.
 *
 * @return array<string, string> Map of migration filename => SHA-256 checksum
 */
function fetchAppliedMigrations(PDO $pdo): array
{
    $existsStmt = $pdo->query(
        "SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'schema_migrations' LIMIT 1"
    );
    $tableExists = $existsStmt !== false && $existsStmt->fetchColumn() !== false;

    if (!$tableExists) {
        return [];
    }

    $rows = $pdo->query('SELECT `migration`, `checksum` FROM `schema_migrations` ORDER BY `migration` ASC')->fetchAll();
    $applied = [];
    foreach ($rows as $row) {
        if (isset($row['migration'], $row['checksum'])) {
            $applied[(string) $row['migration']] = (string) $row['checksum'];
        }
    }

    return $applied;
}

function readMigrationSql(string $path): string
{
    $contents = @file_get_contents($path);
    if ($contents === false) {
        throw new RuntimeException(sprintf("Unable to read migration '%s'.", basename($path)));
    }

    return $contents;
}

/**
 * Normalize CRLF/LF before hashing so checksums remain identical across Windows XAMPP and Linux Hostinger.
 */
function computeSqlChecksum(string $sql): string
{
    $normalized = str_replace(["\r\n", "\r"], "\n", $sql);
    return hash('sha256', trim($normalized));
}

/**
 * Split multi-statement SQL cleanly while honoring string literals, backticks, and SQL comments.
 *
 * @return list<string>
 */
function splitSqlStatements(string $sql): array
{
    $sql = str_replace(["\r\n", "\r"], "\n", $sql);
    $length = strlen($sql);
    $statements = [];
    $buffer = '';

    $inSingle = false;
    $inDouble = false;
    $inBacktick = false;
    $inLineComment = false;
    $inBlockComment = false;

    for ($i = 0; $i < $length; $i++) {
        $char = $sql[$i];
        $next = ($i + 1 < $length) ? $sql[$i + 1] : '';

        if ($inLineComment) {
            if ($char === "\n") {
                $inLineComment = false;
                $buffer .= $char;
            }
            continue;
        }

        if ($inBlockComment) {
            if ($char === '*' && $next === '/') {
                $inBlockComment = false;
                $i++;
            }
            continue;
        }

        if (!$inSingle && !$inDouble && !$inBacktick) {
            if ($char === '-' && $next === '-' && ($i + 2 >= $length || ctype_space($sql[$i + 2]))) {
                $inLineComment = true;
                $i++;
                continue;
            }
            if ($char === '#') {
                $inLineComment = true;
                continue;
            }
            if ($char === '/' && $next === '*') {
                $inBlockComment = true;
                $i++;
                continue;
            }
        }

        if ($char === '\'' && !$inDouble && !$inBacktick) {
            $escaped = ($i > 0 && $sql[$i - 1] === '\\');
            if (!$escaped) {
                $inSingle = !$inSingle;
            }
        } elseif ($char === '"' && !$inSingle && !$inBacktick) {
            $escaped = ($i > 0 && $sql[$i - 1] === '\\');
            if (!$escaped) {
                $inDouble = !$inDouble;
            }
        } elseif ($char === '`' && !$inSingle && !$inDouble) {
            $inBacktick = !$inBacktick;
        }

        if ($char === ';' && !$inSingle && !$inDouble && !$inBacktick) {
            $trimmed = trim($buffer);
            if ($trimmed !== '') {
                $statements[] = $trimmed;
            }
            $buffer = '';
            continue;
        }

        $buffer .= $char;
    }

    $trailing = trim($buffer);
    if ($trailing !== '') {
        $statements[] = $trailing;
    }

    return $statements;
}

function sanitizeSqlError(Throwable $e): string
{
    $message = $e->getMessage();
    if ($e instanceof PDOException && is_array($e->errorInfo) && isset($e->errorInfo[0], $e->errorInfo[1])) {
        return sprintf('SQLSTATE[%s] Code %s', (string) $e->errorInfo[0], (string) $e->errorInfo[1]);
    }

    return trim(preg_replace('/\s+/', ' ', $message) ?: 'Database statement failed.');
}
