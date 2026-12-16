<?php declare(strict_types=1);

namespace App\Utils;

use Throwable;

/**
 * Private structured file logger for backend/storage/logs/.
 *
 * Security & privacy guarantees:
 * - Confines writes strictly to allowlisted log channels inside storage/logs/.
 * - Redacts passwords, session IDs, CSRF tokens, cookies, credentials, and raw bodies.
 * - Sanitizes control characters to block log forging.
 * - Fails safely without disrupting API responses when logs are unwritable.
 */
final class Logger
{
    /** @var array<string, string> */
    private const CHANNELS = [
        'app' => 'app.log',
        'security' => 'security.log',
        'mail' => 'mail.log',
    ];

    /** @var list<string> */
    private const REDACTED_KEY_FRAGMENTS = [
        'password',
        'passwd',
        'secret',
        'token',
        'csrf',
        'cookie',
        'authorization',
        'session',
        'sid',
        'dsn',
        'credential',
        'api_key',
        'raw_body',
        'body',
        'payload',
    ];

    private readonly string $logDirectory;

    public function __construct(string $logDirectory)
    {
        $this->logDirectory = rtrim($logDirectory, "/\\");
    }

    /**
     * @param array<string, mixed> $context
     */
    public function info(string $message, array $context = [], string $channel = 'app'): bool
    {
        return $this->write($channel, 'INFO', $message, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function warning(string $message, array $context = [], string $channel = 'app'): bool
    {
        return $this->write($channel, 'WARNING', $message, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function error(string $message, array $context = [], string $channel = 'app'): bool
    {
        return $this->write($channel, 'ERROR', $message, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function security(string $message, array $context = []): bool
    {
        return $this->write('security', 'SECURITY', $message, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function write(string $channel, string $level, string $message, array $context = []): bool
    {
        try {
            $targetFile = $this->resolveChannelPath($channel);
            if ($targetFile === null) {
                return false;
            }

            $safeLevel = preg_replace('/[^A-Z0-9_-]/', '', strtoupper($level)) ?: 'INFO';
            $safeMessage = $this->sanitizeScalarText($message, 500);
            $safeContext = $this->redactArray($context);

            $encodedContext = $safeContext !== []
                ? ' | ' . json_encode($safeContext, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                : '';

            $line = sprintf("[%s] [%s] %s%s\n", gmdate('c'), $safeLevel, $safeMessage, $encodedContext);
            return @file_put_contents($targetFile, $line, FILE_APPEND | LOCK_EX) !== false;
        } catch (Throwable) {
            return false;
        }
    }

    private function resolveChannelPath(string $channel): ?string
    {
        if (!array_key_exists($channel, self::CHANNELS)) {
            $channel = 'app';
        }

        if ($this->logDirectory === '' || !is_dir($this->logDirectory) || !is_writable($this->logDirectory)) {
            return null;
        }

        $resolvedDir = realpath($this->logDirectory);
        if ($resolvedDir === false) {
            return null;
        }

        return $resolvedDir . DIRECTORY_SEPARATOR . self::CHANNELS[$channel];
    }

    /**
     * @param array<array-key, mixed> $data
     * @return array<array-key, mixed>
     */
    private function redactArray(array $data, int $depth = 0): array
    {
        if ($depth > 4) {
            return ['_truncated' => true];
        }

        $sanitized = [];
        foreach ($data as $key => $value) {
            $keyStr = is_string($key) ? $key : (string) $key;
            if ($this->isSensitiveKey($keyStr)) {
                $sanitized[$key] = '[REDACTED]';
                continue;
            }

            if (is_array($value)) {
                $sanitized[$key] = $this->redactArray($value, $depth + 1);
            } elseif (is_string($value)) {
                $sanitized[$key] = $this->sanitizeScalarText($value, 300);
            } elseif (is_int($value) || is_float($value) || is_bool($value) || $value === null) {
                $sanitized[$key] = $value;
            } else {
                $sanitized[$key] = '[OBJECT]';
            }
        }

        return $sanitized;
    }

    private function isSensitiveKey(string $key): bool
    {
        $lower = strtolower($key);
        foreach (self::REDACTED_KEY_FRAGMENTS as $fragment) {
            if (str_contains($lower, $fragment)) {
                return true;
            }
        }
        return false;
    }

    private function sanitizeScalarText(string $text, int $maxLength): string
    {
        $clean = str_replace(["\r", "\n", "\0", "\t"], ' ', $text);
        $clean = preg_replace('/\s+/', ' ', trim($clean)) ?: '';
        return substr($clean, 0, $maxLength);
    }
}
