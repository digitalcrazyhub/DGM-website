<?php declare(strict_types=1);

namespace App\Utils;

/**
 * Input sanitization helper preserving legitimate punctuation and multilingual customer text.
 *
 * Security rules:
 * - Trims outer whitespace and strips dangerous ASCII control characters / null bytes.
 * - Normalizes single-line fields without corrupting valid message punctuation.
 * - Never substitutes for validation or PDO prepared statements.
 * - Does NOT HTML-encode stored database text; escaping belongs strictly at output/render time.
 */
final class Sanitizer
{
    public static function cleanSingleLine(mixed $value): string
    {
        if (!is_string($value) && !is_numeric($value)) {
            return '';
        }

        $text = (string) $value;
        // Strip null bytes and ASCII control characters (including CR/LF to block header injection)
        $text = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $text) ?? '';
        $text = preg_replace('/\s+/u', ' ', trim($text)) ?? '';

        return $text;
    }

    public static function cleanMultiLine(mixed $value): string
    {
        if (!is_string($value) && !is_numeric($value)) {
            return '';
        }

        $text = str_replace(["\r\n", "\r"], "\n", (string) $value);
        // Preserve LF (\n) and TAB (\t); strip null bytes and all other C0/DEL control chars
        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text) ?? '';
        // Collapse excessive consecutive spaces on lines without stripping newlines
        $lines = array_map(
            static fn (string $line): string => preg_replace('/[ \t]+/u', ' ', trim($line)) ?? '',
            explode("\n", $text)
        );
        $joined = implode("\n", $lines);
        $joined = preg_replace("/\n{3,}/", "\n\n", $joined) ?? $joined;

        return trim($joined);
    }

    public static function cleanSlug(mixed $value): string
    {
        if (!is_string($value)) {
            return '';
        }

        return strtolower(trim(self::cleanSingleLine($value)));
    }

    public static function normalizeEmail(mixed $value): string
    {
        return strtolower(self::cleanSingleLine($value));
    }

    public static function extractPhoneDigits(string $phone): string
    {
        return preg_replace('/\D+/', '', $phone) ?? '';
    }

    public static function hasHeaderInjectionChars(mixed $value): bool
    {
        if (!is_string($value)) {
            return false;
        }

        return str_contains($value, "\r") || str_contains($value, "\n") || str_contains($value, "\0");
    }

    public static function escapeHtml(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
