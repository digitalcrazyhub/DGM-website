<?php declare(strict_types=1);

namespace App\Config;

/**
 * Database configuration placeholder (no PDO connection established in Phase 1).
 */
final readonly class DatabaseConfig
{
    public function __construct(
        public string $host,
        public int $port,
        public string $database,
        public string $username,
        public string $password,
        public string $charset,
    ) {
    }

    public static function fromEnv(): self
    {
        $port = EnvLoader::getInt('DB_PORT', 3306);
        if ($port <= 0 || $port > 65535) {
            $port = 3306;
        }

        return new self(
            host: trim(EnvLoader::getString('DB_HOST', '127.0.0.1')),
            port: $port,
            database: trim(EnvLoader::getString('DB_NAME', '', true)),
            username: trim(EnvLoader::getString('DB_USERNAME', '', true)),
            password: EnvLoader::getString('DB_PASSWORD', '', true),
            charset: trim(EnvLoader::getString('DB_CHARSET', 'utf8mb4')),
        );
    }

    /**
     * Prevent accidental password disclosure in var_dump/print_r.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'host' => $this->host,
            'port' => $this->port,
            'database' => $this->database,
            'username' => $this->username !== '' ? '[SET]' : '[EMPTY]',
            'password' => $this->password !== '' ? '[REDACTED]' : '[EMPTY]',
            'charset' => $this->charset,
        ];
    }
}
