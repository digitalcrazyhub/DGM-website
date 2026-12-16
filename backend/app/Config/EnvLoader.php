<?php declare(strict_types=1);

namespace App\Config;

use RuntimeException;

/**
 * Safe, dependency-free .env file loader and accessor.
 *
 * Security & correctness guarantees:
 * - Parses key/value lines strictly as data without dynamic PHP execution.
 * - Ignores blank lines and # comments.
 * - Supports blank values, single-quoted, and double-quoted strings.
 * - Never overwrites pre-existing process environment variables.
 * - Never prints or exposes secret values in exceptions or debug output.
 */
final class EnvLoader
{
    /** @var array<string, string> */
    private static array $loadedValues = [];

    /**
     * Load key/value pairs from a .env file into runtime storage and $_ENV.
     *
     * @return array{loaded: bool, keys: list<string>}
     */
    public static function load(string $envFilePath, bool $required = false): array
    {
        if (!is_file($envFilePath)) {
            if ($required) {
                throw new RuntimeException('Required environment configuration file is missing or unreadable.');
            }

            return ['loaded' => false, 'keys' => []];
        }

        $rawContents = @file_get_contents($envFilePath);
        if ($rawContents === false) {
            if ($required) {
                throw new RuntimeException('Unable to read environment configuration.');
            }

            return ['loaded' => false, 'keys' => []];
        }

        $parsed = self::parseLines($rawContents);
        $appliedKeys = [];

        foreach ($parsed as $key => $value) {
            if (self::hasPreexistingEnv($key)) {
                continue;
            }

            self::$loadedValues[$key] = $value;
            $_ENV[$key] = $value;
            $appliedKeys[] = $key;
        }

        return ['loaded' => true, 'keys' => $appliedKeys];
    }

    /**
     * Parse raw .env content safely without external libraries or dynamic code evaluation.
     *
     * @return array<string, string>
     */
    public static function parseLines(string $contents): array
    {
        $result = [];
        $lines = preg_split('/\R/u', $contents) ?: [];

        foreach ($lines as $rawLine) {
            $line = trim($rawLine);

            // Strip optional UTF-8 BOM on first line
            if (str_starts_with($line, "\xEF\xBB\xBF")) {
                $line = substr($line, 3);
            }

            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            if (str_starts_with($line, 'export ')) {
                $line = trim(substr($line, 7));
            }

            $equalsPos = strpos($line, '=');
            if ($equalsPos === false) {
                continue;
            }

            $key = trim(substr($line, 0, $equalsPos));
            if ($key === '' || preg_match('/^[A-Z_][A-Z0-9_]*$/', $key) !== 1) {
                continue;
            }

            $rawValue = ltrim(substr($line, $equalsPos + 1));
            $result[$key] = self::parseValue($rawValue);
        }

        return $result;
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        if (array_key_exists($key, $_ENV) && is_scalar($_ENV[$key])) {
            return (string) $_ENV[$key];
        }

        if (array_key_exists($key, $_SERVER) && is_scalar($_SERVER[$key])) {
            return (string) $_SERVER[$key];
        }

        $processValue = getenv($key);
        if ($processValue !== false) {
            return $processValue;
        }

        if (array_key_exists($key, self::$loadedValues)) {
            return self::$loadedValues[$key];
        }

        return $default;
    }

    public static function getString(string $key, string $default = '', bool $allowBlank = false): string
    {
        $value = self::get($key);
        if ($value === null) {
            return $default;
        }

        if (!$allowBlank && trim($value) === '') {
            return $default;
        }

        return $value;
    }

    public static function getBool(string $key, bool $default = false): bool
    {
        $raw = self::get($key);
        if ($raw === null || trim($raw) === '') {
            return $default;
        }

        return match (strtolower(trim($raw))) {
            '1', 'true', 'yes', 'on' => true,
            '0', 'false', 'no', 'off' => false,
            default => $default,
        };
    }

    public static function getInt(string $key, int $default = 0): int
    {
        $raw = self::get($key);
        if ($raw === null) {
            return $default;
        }

        $trimmed = trim($raw);
        if ($trimmed === '' || preg_match('/^-?\d+$/', $trimmed) !== 1) {
            return $default;
        }

        return (int) $trimmed;
    }

    /**
     * Clear loader cache (intended strictly for isolated unit verification).
     */
    public static function resetLoadedCache(): void
    {
        foreach (array_keys(self::$loadedValues) as $key) {
            unset($_ENV[$key]);
        }
        self::$loadedValues = [];
    }

    private static function hasPreexistingEnv(string $key): bool
    {
        if (array_key_exists($key, $_ENV) || array_key_exists($key, $_SERVER)) {
            return true;
        }

        return getenv($key) !== false;
    }

    private static function parseValue(string $rawValue): string
    {
        if ($rawValue === '') {
            return '';
        }

        $firstChar = $rawValue[0];
        if ($firstChar === '"' || $firstChar === "'") {
            return self::parseQuotedValue($rawValue, $firstChar);
        }

        // Strip unquoted inline comment preceded by whitespace (e.g. local # dev mode)
        $commentPos = preg_match('/\s+#/', $rawValue, $matches, PREG_OFFSET_CAPTURE);
        if ($commentPos === 1) {
            $rawValue = substr($rawValue, 0, $matches[0][1]);
        }

        return trim($rawValue);
    }

    private static function parseQuotedValue(string $rawValue, string $quote): string
    {
        $length = strlen($rawValue);
        $buffer = '';

        for ($i = 1; $i < $length; $i++) {
            $char = $rawValue[$i];

            if ($quote === '"' && $char === '\\' && ($i + 1) < $length) {
                $next = $rawValue[$i + 1];
                $buffer .= match ($next) {
                    'n' => "\n",
                    'r' => "\r",
                    't' => "\t",
                    '"' => '"',
                    '\\' => '\\',
                    default => $next,
                };
                $i++;
                continue;
            }

            if ($char === $quote) {
                return $buffer;
            }

            $buffer .= $char;
        }

        return trim($rawValue, " \t\n\r\0\x0B\"'");
    }
}
