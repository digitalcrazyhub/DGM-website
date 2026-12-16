<?php declare(strict_types=1);

namespace App\Services;

use App\Config\SecurityConfig;
use App\Models\AdminUser;
use App\Repositories\AdminUserRepository;
use App\Utils\CsrfToken;
use App\Utils\Logger;
use App\Utils\PasswordHasher;
use App\Utils\Sanitizer;
use App\Utils\SessionManager;
use Throwable;

/**
 * Coordinates administrator authentication, session regeneration, CSRF rotation,
 * account status revalidation, idle-timeout enforcement, and secure logout.
 *
 * Security guarantees:
 * - Zero persistent login or remember-me functionality.
 * - Identical generic failure outcome for unknown email, inactive account, or wrong password.
 * - Never exposes password hashes or PHP session IDs.
 */
final class AuthService
{
    private const SESSION_AUTH_KEY = '_dgm_admin_auth';

    public function __construct(
        private readonly AdminUserRepository $adminUsers,
        private readonly PasswordHasher $passwordHasher,
        private readonly SessionManager $sessionManager,
        private readonly CsrfToken $csrfToken,
        private readonly AuthorizationService $authorizationService,
        private readonly SecurityConfig $securityConfig,
        private readonly ?Logger $logger = null,
    ) {
    }

    /**
     * Authenticate an administrator using email and password.
     *
     * @return array{
     *   authenticated: bool,
     *   code?: string,
     *   message?: string,
     *   admin?: array<string, mixed>,
     *   capabilities?: list<string>,
     *   csrf_token?: string
     * }
     */
    public function attemptLogin(
        string $email,
        string $password,
        bool $isHttps = false,
        ?string $clientIp = null,
    ): array {
        $normalizedEmail = Sanitizer::normalizeEmail($email);

        if (
            $normalizedEmail === ''
            || $password === ''
            || filter_var($normalizedEmail, FILTER_VALIDATE_EMAIL) === false
        ) {
            $this->logFailedLogin($normalizedEmail, 'malformed_input', $clientIp);
            return $this->genericFailure();
        }

        $admin = $this->adminUsers->findByEmail($normalizedEmail);
        if ($admin === null) {
            $this->passwordHasher->verifyTimingPlaceholder($password);
            $this->logFailedLogin($normalizedEmail, 'invalid_credentials', $clientIp);
            return $this->genericFailure();
        }

        $passwordValid = $this->passwordHasher->verify($password, $admin->passwordHash());
        if (!$passwordValid || !$admin->isActiveAdmin()) {
            $reason = !$passwordValid ? 'invalid_credentials' : 'inactive_account';
            $this->logFailedLogin($normalizedEmail, $reason, $clientIp);
            return $this->genericFailure();
        }

        if ($this->passwordHasher->needsRehash($admin->passwordHash())) {
            try {
                $rehashed = $this->passwordHasher->hash($password);
                $this->adminUsers->updatePasswordHash($admin->id, $rehashed);
            } catch (Throwable) {
                // Non-fatal; verified login continues safely
            }
        }

        $nowUtc = gmdate('Y-m-d H:i:s');
        $this->adminUsers->updateLastLogin($admin->id, $nowUtc);
        $updatedAdmin = $this->adminUsers->findById($admin->id) ?? $admin;

        // Mitigate session fixation and rotate CSRF token immediately after login
        $this->sessionManager->start($isHttps);
        $this->sessionManager->regenerate(true, $isHttps);
        $rotatedCsrfToken = $this->csrfToken->rotate($isHttps);

        $now = time();
        $this->sessionManager->set(self::SESSION_AUTH_KEY, [
            'admin_id' => $updatedAdmin->id,
            'role' => $updatedAdmin->role,
            'authenticated_at' => $now,
            'last_activity_at' => $now,
            'credential_fingerprint' => $this->credentialFingerprint($updatedAdmin),
        ]);

        $this->logger?->security('Admin login succeeded', [
            'event' => 'login_success',
            'admin_id' => $updatedAdmin->id,
            'role' => $updatedAdmin->role,
            'ip' => $clientIp,
        ]);

        return [
            'authenticated' => true,
            'admin' => $updatedAdmin->toSafeProfile(),
            'capabilities' => $this->authorizationService->capabilitiesForAdmin($updatedAdmin),
            'csrf_token' => $rotatedCsrfToken,
        ];
    }

    /**
     * Resolve and revalidate the active authenticated administrator from the current PHP session.
     * Enforces configured 30-minute idle timeout and live active DB status.
     */
    public function getAuthenticatedAdmin(bool $isHttps = false): ?AdminUser
    {
        $this->sessionManager->start($isHttps);

        $authState = $this->sessionManager->get(self::SESSION_AUTH_KEY);
        if (!is_array($authState)) {
            return null;
        }

        $adminId = $authState['admin_id'] ?? null;
        $lastActivity = $authState['last_activity_at'] ?? null;
        $authenticatedAt = $authState['authenticated_at'] ?? null;
        if (
            !is_int($adminId)
            || $adminId <= 0
            || !is_int($lastActivity)
            || !is_int($authenticatedAt)
            || $authenticatedAt <= 0
        ) {
            $this->sessionManager->destroy($isHttps);
            return null;
        }

        $now = time();
        $absoluteTimeout = max(300, $this->securityConfig->sessionLifetime);
        if (($now - $authenticatedAt) > $absoluteTimeout) {
            $this->sessionManager->destroy($isHttps);
            return null;
        }

        $idleTimeout = max(300, $this->securityConfig->sessionIdleTimeout);
        if (($now - $lastActivity) > $idleTimeout) {
            $this->sessionManager->destroy($isHttps);
            return null;
        }

        $admin = $this->adminUsers->findById($adminId);
        if ($admin === null || !$admin->isActiveAdmin()) {
            $this->sessionManager->destroy($isHttps);
            return null;
        }

        $credentialFingerprint = $authState['credential_fingerprint'] ?? null;
        if (
            !is_string($credentialFingerprint)
            || !hash_equals($this->credentialFingerprint($admin), $credentialFingerprint)
        ) {
            $this->sessionManager->destroy($isHttps);
            return null;
        }

        $this->sessionManager->set(self::SESSION_AUTH_KEY, [
            'admin_id' => $admin->id,
            'role' => $admin->role,
            'authenticated_at' => $authenticatedAt,
            'last_activity_at' => $now,
            'credential_fingerprint' => $credentialFingerprint,
        ]);

        return $admin;
    }

    public function logout(bool $isHttps = false, ?int $adminId = null, ?string $clientIp = null): void
    {
        $resolvedAdminId = $adminId;
        if ($resolvedAdminId === null && $this->sessionManager->isActive()) {
            $state = $this->sessionManager->get(self::SESSION_AUTH_KEY);
            if (is_array($state) && is_int($state['admin_id'] ?? null)) {
                $resolvedAdminId = $state['admin_id'];
            }
        }

        $this->sessionManager->destroy($isHttps);

        $this->logger?->security('Admin logout succeeded', [
            'event' => 'logout',
            'admin_id' => $resolvedAdminId,
            'ip' => $clientIp,
        ]);
    }

    /**
     * @return array{authenticated: false, code: string, message: string}
     */
    private function genericFailure(): array
    {
        return [
            'authenticated' => false,
            'code' => 'INVALID_CREDENTIALS',
            'message' => 'Invalid email or password.',
        ];
    }

    private function logFailedLogin(string $normalizedEmail, string $reason, ?string $clientIp): void
    {
        $this->logger?->security('Admin login failed', [
            'event' => 'login_failure',
            'email_masked' => self::maskEmail($normalizedEmail),
            'reason' => $reason,
            'ip' => $clientIp,
        ]);
    }

    private function credentialFingerprint(AdminUser $admin): string
    {
        return hash('sha256', implode("\0", [
            (string) $admin->id,
            $admin->email,
            $admin->role,
            $admin->passwordHash(),
        ]));
    }

    private static function maskEmail(string $email): string
    {
        if ($email === '' || !str_contains($email, '@')) {
            return '[invalid]';
        }

        [$local, $domain] = explode('@', $email, 2);
        $prefix = substr($local, 0, min(2, strlen($local)));
        return $prefix . '***@' . $domain;
    }
}
