<?php declare(strict_types=1);

namespace App\Utils;

use InvalidArgumentException;
use RuntimeException;

/**
 * Password hashing, verification, strength enforcement, and rehash manager.
 *
 * Security guarantees:
 * - Prefers PASSWORD_ARGON2ID when supported by PHP runtime; falls back cleanly to PASSWORD_BCRYPT.
 * - Enforces strong minimum password policy (12–128 chars with mixed character classes).
 * - Never logs, trims, or leaks plaintext passwords or hashes.
 */
final class PasswordHasher
{
    public const MIN_PASSWORD_LENGTH = 12;
    public const MAX_PASSWORD_LENGTH = 128;

    private static ?string $runtimeDummyHash = null;

    /**
     * Validate password strength prior to persistence.
     *
     * @return list<string> Empty list when compliant; clear policy reasons otherwise.
     */
    public function validateStrength(string $plainPassword): array
    {
        $errors = [];

        if (str_contains($plainPassword, "\0")) {
            $errors[] = 'Password contains unsupported null characters.';
            return $errors;
        }

        $length = mb_strlen($plainPassword, 'UTF-8');
        if ($length < self::MIN_PASSWORD_LENGTH) {
            $errors[] = sprintf('Password must be at least %d characters long.', self::MIN_PASSWORD_LENGTH);
        }

        if ($length > self::MAX_PASSWORD_LENGTH) {
            $errors[] = sprintf('Password must not exceed %d characters.', self::MAX_PASSWORD_LENGTH);
        }

        if (trim($plainPassword) === '') {
            $errors[] = 'Password cannot consist solely of whitespace.';
            return $errors;
        }

        if (preg_match('/[a-z]/', $plainPassword) !== 1) {
            $errors[] = 'Password must include at least one lowercase letter.';
        }

        if (preg_match('/[A-Z]/', $plainPassword) !== 1) {
            $errors[] = 'Password must include at least one uppercase letter.';
        }

        if (preg_match('/\d/', $plainPassword) !== 1) {
            $errors[] = 'Password must include at least one numeric digit.';
        }

        if (preg_match('/[^A-Za-z0-9\s]/', $plainPassword) !== 1) {
            $errors[] = 'Password must include at least one special character.';
        }

        return $errors;
    }

    public function hash(string $plainPassword): string
    {
        $errors = $this->validateStrength($plainPassword);
        if ($errors !== []) {
            throw new InvalidArgumentException($errors[0]);
        }

        [$algo, $options] = $this->preferredAlgorithm();
        $hashed = password_hash($plainPassword, $algo, $options);
        if (!is_string($hashed) || $hashed === '') {
            throw new RuntimeException('Unable to compute password hash.');
        }

        return $hashed;
    }

    public function verify(string $plainPassword, string $storedHash): bool
    {
        if (
            $plainPassword === ''
            || str_contains($plainPassword, "\0")
            || mb_strlen($plainPassword, 'UTF-8') > self::MAX_PASSWORD_LENGTH
            || $storedHash === ''
        ) {
            return false;
        }

        return password_verify($plainPassword, $storedHash);
    }

    /**
     * Execute constant-cost verification when an email lookup returns no account
     * to mitigate login timing side channels without literal dummy hashes.
     */
    public function verifyTimingPlaceholder(string $plainPassword): void
    {
        if (self::$runtimeDummyHash === null) {
            [$algo, $options] = $this->preferredAlgorithm();
            self::$runtimeDummyHash = password_hash(bin2hex(random_bytes(16)), $algo, $options);
        }

        password_verify($plainPassword, self::$runtimeDummyHash);
    }

    public function needsRehash(string $storedHash): bool
    {
        if ($storedHash === '') {
            return false;
        }

        [$algo, $options] = $this->preferredAlgorithm();
        return password_needs_rehash($storedHash, $algo, $options);
    }

    /**
     * @return array{0: string|int, 1: array<string, int>}
     */
    private function preferredAlgorithm(): array
    {
        if (defined('PASSWORD_ARGON2ID')) {
            return [
                PASSWORD_ARGON2ID,
                [
                    'memory_cost' => 65536,
                    'time_cost' => 4,
                    'threads' => 1,
                ],
            ];
        }

        return [
            PASSWORD_BCRYPT,
            [
                'cost' => 12,
            ],
        ];
    }
}
