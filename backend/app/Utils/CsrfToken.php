<?php declare(strict_types=1);

namespace App\Utils;

use App\Config\SecurityConfig;

/**
 * Cryptographic session-bound CSRF token manager.
 *
 * Uses random_bytes() for token generation, stores tokens exclusively in the
 * server-side session, and verifies client tokens in constant time via hash_equals().
 */
final class CsrfToken
{
    private const SESSION_KEY = '_dgm_csrf_token';

    public function __construct(
        private readonly SessionManager $session,
        private readonly SecurityConfig $securityConfig,
    ) {
    }

    public function getOrCreate(bool $isHttps = false): string
    {
        $this->session->start($isHttps);

        $existing = $this->session->get(self::SESSION_KEY);
        if (is_string($existing) && $this->isWellFormedToken($existing)) {
            return $existing;
        }

        return $this->generate($isHttps);
    }

    public function generate(bool $isHttps = false): string
    {
        $this->session->start($isHttps);

        $byteCount = max(32, $this->securityConfig->csrfTokenBytes);
        $token = bin2hex(random_bytes($byteCount));
        $this->session->set(self::SESSION_KEY, $token);

        return $token;
    }

    public function rotate(bool $isHttps = false): string
    {
        return $this->generate($isHttps);
    }

    public function verify(?string $candidateToken, bool $isHttps = false): bool
    {
        $this->session->start($isHttps);

        $stored = $this->session->get(self::SESSION_KEY);
        if (!is_string($stored) || !$this->isWellFormedToken($stored)) {
            return false;
        }

        if (!is_string($candidateToken) || !$this->isWellFormedToken($candidateToken)) {
            return false;
        }

        return hash_equals($stored, $candidateToken);
    }

    public function headerName(): string
    {
        return $this->securityConfig->csrfHeaderName;
    }

    private function isWellFormedToken(string $token): bool
    {
        $expectedHexLength = max(32, $this->securityConfig->csrfTokenBytes) * 2;
        return strlen($token) === $expectedHexLength && ctype_xdigit($token);
    }
}
