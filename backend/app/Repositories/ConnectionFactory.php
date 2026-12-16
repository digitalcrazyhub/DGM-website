<?php declare(strict_types=1);

namespace App\Repositories;

use App\Config\DatabaseConfig;
use PDO;
use PDOException;
use RuntimeException;

/**
 * Lazy PDO MySQL Connection Factory.
 *
 * Security & reliability guarantees:
 * - Connects lazily on explicit demand (never during bootstrap/config inclusion).
 * - Forces exception error mode, associative fetches, and native prepared statements.
 * - Enforces utf8mb4 charset and UTC connection time_zone ('+00:00').
 * - Never leaks DB passwords, usernames, hostnames, or DSN details in exceptions.
 */
final class ConnectionFactory
{
    /** @var list<string> */
    private const ALLOWED_CHARSETS = ['utf8mb4'];

    private static ?PDO $sharedConnection = null;
    private static ?string $sharedSignature = null;

    /**
     * Return a shared lazy PDO connection for the given configuration.
     */
    public static function getConnection(DatabaseConfig $config): PDO
    {
        $signature = hash(
            'sha256',
            $config->host . '|' . $config->port . '|' . $config->database . '|' . $config->charset
        );

        if (self::$sharedConnection instanceof PDO && self::$sharedSignature === $signature) {
            return self::$sharedConnection;
        }

        self::$sharedConnection = self::createConnection($config);
        self::$sharedSignature = $signature;

        return self::$sharedConnection;
    }

    /**
     * Create a new hardened PDO instance from DatabaseConfig.
     */
    public static function createConnection(DatabaseConfig $config): PDO
    {
        if (!class_exists(PDO::class)) {
            throw new RuntimeException('Database driver extension (PDO) is unavailable.');
        }

        $host = trim($config->host);
        $database = trim($config->database);
        $username = trim($config->username);
        $charset = strtolower(trim($config->charset));

        if ($host === '' || $database === '' || $username === '') {
            throw new RuntimeException(
                'Database configuration is incomplete. Verify DB_HOST, DB_NAME, and DB_USERNAME in backend/.env.'
            );
        }

        if ($config->port <= 0 || $config->port > 65535) {
            throw new RuntimeException('Database port configuration is invalid.');
        }

        if (!in_array($charset, self::ALLOWED_CHARSETS, true)) {
            throw new RuntimeException('Database charset configuration is invalid; expected utf8mb4.');
        }

        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $host,
            $config->port,
            $database,
            $charset
        );

        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_STRINGIFY_FETCHES => false,
        ];

        try {
            $pdo = new PDO($dsn, $username, $config->password, $options);
            $pdo->exec("SET NAMES 'utf8mb4' COLLATE 'utf8mb4_unicode_ci'");
            $pdo->exec("SET time_zone = '+00:00'");
            return $pdo;
        } catch (PDOException) {
            // Never propagate raw PDOException messages (which can include host, user, or DSN fragments).
            throw new RuntimeException(
                'Unable to connect to the configured MySQL database. Verify MySQL service status and credentials in backend/.env.'
            );
        }
    }

    /**
     * Reset cached shared connection (used strictly for isolated testing).
     */
    public static function reset(): void
    {
        self::$sharedConnection = null;
        self::$sharedSignature = null;
    }
}
