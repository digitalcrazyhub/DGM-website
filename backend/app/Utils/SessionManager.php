<?php declare(strict_types=1);

namespace App\Utils;

use App\Config\SecurityConfig;

/**
 * Hardened server-side PHP session manager.
 *
 * Enforces:
 * - Cookie policy configuration BEFORE session_start()
 * - HttpOnly cookies enabled
 * - SameSite=Strict cookie policy
 * - Secure flag enabled automatically on HTTPS requests and production environments
 * - Strict mode, cookie-only SIDs, and 30-minute idle timeout enforcement
 * - Safe regeneration support without exposing session IDs
 */
final class SessionManager
{
    private const KEY_LAST_ACTIVITY = '_dgm_last_activity_at';
    private const KEY_CREATED_AT = '_dgm_created_at';

    public function __construct(
        private readonly SecurityConfig $securityConfig,
    ) {
    }

    public function start(bool $isHttps = false): void
    {
        $secureCookie = $this->shouldUseSecureCookie($isHttps);

        if (session_status() === PHP_SESSION_NONE) {
            @ini_set('session.use_strict_mode', '1');
            @ini_set('session.use_only_cookies', '1');
            @ini_set('session.use_trans_sid', '0');
            @ini_set('session.cookie_httponly', '1');
            @ini_set('session.cookie_samesite', 'Strict');
            @ini_set('session.cookie_secure', $secureCookie ? '1' : '0');
            @ini_set('session.gc_maxlifetime', (string) max(1800, $this->securityConfig->sessionIdleTimeout));

            session_name($this->securityConfig->sessionCookieName);
            session_set_cookie_params([
                'lifetime' => 0,
                'path' => '/',
                'domain' => '',
                'secure' => $secureCookie,
                'httponly' => true,
                'samesite' => 'Strict',
            ]);

            session_start([
                'use_strict_mode' => true,
                'use_only_cookies' => true,
                'cookie_httponly' => true,
                'cookie_samesite' => 'Strict',
                'cookie_secure' => $secureCookie,
                'cookie_lifetime' => 0,
                'cookie_path' => '/',
            ]);
        }

        $this->enforceIdleTimeout();
    }

    public function isActive(): bool
    {
        return session_status() === PHP_SESSION_ACTIVE;
    }

    public function regenerate(bool $deleteOldSession = true, bool $isHttps = false): void
    {
        if (!$this->isActive()) {
            $this->start($isHttps);
        }

        if ($this->isActive()) {
            session_regenerate_id($deleteOldSession);
            $_SESSION[self::KEY_LAST_ACTIVITY] = time();
        }
    }

    public function destroy(bool $isHttps = false): void
    {
        if (!$this->isActive()) {
            return;
        }

        $_SESSION = [];

        $secureCookie = $this->shouldUseSecureCookie($isHttps);
        if (!headers_sent()) {
            setcookie($this->securityConfig->sessionCookieName, '', [
                'expires' => time() - 42000,
                'path' => '/',
                'domain' => '',
                'secure' => $secureCookie,
                'httponly' => true,
                'samesite' => 'Strict',
            ]);
        }

        @session_destroy();
    }

    public function get(string $key, mixed $default = null): mixed
    {
        if (!$this->isActive() || !is_array($_SESSION)) {
            return $default;
        }

        return array_key_exists($key, $_SESSION) ? $_SESSION[$key] : $default;
    }

    public function set(string $key, mixed $value): void
    {
        if (!$this->isActive()) {
            return;
        }

        $_SESSION[$key] = $value;
    }

    public function has(string $key): bool
    {
        return $this->isActive() && is_array($_SESSION) && array_key_exists($key, $_SESSION);
    }

    public function remove(string $key): void
    {
        if ($this->isActive() && is_array($_SESSION)) {
            unset($_SESSION[$key]);
        }
    }

    private function shouldUseSecureCookie(bool $isHttps): bool
    {
        return $isHttps || $this->securityConfig->cookieSecure;
    }

    private function enforceIdleTimeout(): void
    {
        if (!$this->isActive() || !is_array($_SESSION)) {
            return;
        }

        $now = time();
        $idleTimeout = max(300, $this->securityConfig->sessionIdleTimeout);
        $lastActivity = $_SESSION[self::KEY_LAST_ACTIVITY] ?? null;

        if (is_int($lastActivity) && ($now - $lastActivity) > $idleTimeout) {
            $_SESSION = [];
            @session_regenerate_id(true);
        }

        $_SESSION[self::KEY_LAST_ACTIVITY] = $now;
        if (!isset($_SESSION[self::KEY_CREATED_AT])) {
            $_SESSION[self::KEY_CREATED_AT] = $now;
        }
    }
}
