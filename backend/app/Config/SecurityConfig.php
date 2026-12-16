<?php declare(strict_types=1);

namespace App\Config;

/**
 * Security, session, rate-limiting, and keyed-hash configuration.
 */
final readonly class SecurityConfig
{
    /** @var list<string> */
    private const ALLOWED_SAMESITE = ['Strict', 'Lax', 'None'];

    public function __construct(
        public string $sessionCookieName,
        public int $sessionLifetime,
        public int $sessionIdleTimeout,
        public int $csrfTokenBytes,
        public string $csrfHeaderName,
        public bool $cookieSecure,
        public bool $cookieHttpOnly,
        public string $cookieSameSite,
        public string $appKey = '',
        public int $enquiryRateLimitMax = 5,
        public int $enquiryRateLimitWindow = 900,
        public int $enquiryDuplicateWindow = 600,
        public bool $enquirySubmissionsEnabled = false,
        public string $privacyPolicyVersion = '',
        public int $loginRateLimitMax = 5,
        public int $loginRateLimitWindow = 900,
    ) {
    }

    public static function fromEnv(?AppConfig $appConfig = null): self
    {
        $isProduction = $appConfig?->isProduction() ?? false;

        $cookieName = trim(EnvLoader::getString('SESSION_COOKIE_NAME', 'dgm_sid'));
        if ($cookieName === '') {
            $cookieName = 'dgm_sid';
        }

        $lifetime = max(300, EnvLoader::getInt('SESSION_LIFETIME', 1800));
        $idleTimeout = max(300, EnvLoader::getInt('SESSION_IDLE_TIMEOUT', 1800));

        $rawSameSite = ucfirst(strtolower(trim(EnvLoader::getString('SESSION_SAMESITE', 'Strict'))));
        $sameSite = in_array($rawSameSite, self::ALLOWED_SAMESITE, true) ? $rawSameSite : 'Strict';

        $appKey = trim(EnvLoader::getString('APP_KEY', '', true));
        $rateMax = max(1, EnvLoader::getInt('RATE_LIMIT_ENQUIRY_MAX', 5));
        $rateWindow = max(60, EnvLoader::getInt('RATE_LIMIT_ENQUIRY_WINDOW', 900));
        $loginRateMax = max(1, EnvLoader::getInt('RATE_LIMIT_LOGIN_MAX', 5));
        $loginRateWindow = max(60, EnvLoader::getInt('RATE_LIMIT_LOGIN_WINDOW', 900));
        $duplicateWindow = max(60, EnvLoader::getInt('ENQUIRY_DUPLICATE_WINDOW', 600));

        // Fail closed: missing, blank, false, or unrecognized strings strictly keep submissions disabled
        $enquirySubmissionsEnabled = self::parseStrictActivationFlag(
            EnvLoader::get('ENQUIRY_SUBMISSIONS_ENABLED')
        );

        $rawPolicyVersion = trim(EnvLoader::getString('PRIVACY_POLICY_VERSION', '', true));
        $privacyPolicyVersion = ($rawPolicyVersion !== '' && preg_match('/^[A-Za-z0-9._-]{1,32}$/', $rawPolicyVersion) === 1)
            ? $rawPolicyVersion
            : '';

        return new self(
            sessionCookieName: $cookieName,
            sessionLifetime: $lifetime,
            sessionIdleTimeout: $idleTimeout,
            csrfTokenBytes: 32,
            csrfHeaderName: 'X-CSRF-Token',
            cookieSecure: EnvLoader::getBool('SESSION_SECURE', $isProduction),
            cookieHttpOnly: EnvLoader::getBool('SESSION_HTTPONLY', true),
            cookieSameSite: $sameSite,
            appKey: $appKey,
            enquiryRateLimitMax: $rateMax,
            enquiryRateLimitWindow: $rateWindow,
            enquiryDuplicateWindow: $duplicateWindow,
            enquirySubmissionsEnabled: $enquirySubmissionsEnabled,
            privacyPolicyVersion: $privacyPolicyVersion,
            loginRateLimitMax: $loginRateMax,
            loginRateLimitWindow: $loginRateWindow,
        );
    }

    public function isEnquirySubmissionEnabled(): bool
    {
        return $this->enquirySubmissionsEnabled;
    }

    private static function parseStrictActivationFlag(?string $raw): bool
    {
        if ($raw === null) {
            return false;
        }

        return match (strtolower(trim($raw))) {
            'true', '1', 'yes', 'on' => true,
            default => false,
        };
    }

    /**
     * Prevent accidental disclosure of APP_KEY in var_dump/print_r.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'sessionCookieName' => $this->sessionCookieName,
            'sessionLifetime' => $this->sessionLifetime,
            'sessionIdleTimeout' => $this->sessionIdleTimeout,
            'csrfHeaderName' => $this->csrfHeaderName,
            'cookieSecure' => $this->cookieSecure,
            'cookieHttpOnly' => $this->cookieHttpOnly,
            'cookieSameSite' => $this->cookieSameSite,
            'appKey' => $this->appKey !== '' ? '[REDACTED]' : '[EMPTY]',
            'enquiryRateLimitMax' => $this->enquiryRateLimitMax,
            'enquiryRateLimitWindow' => $this->enquiryRateLimitWindow,
            'loginRateLimitMax' => $this->loginRateLimitMax,
            'loginRateLimitWindow' => $this->loginRateLimitWindow,
            'enquiryDuplicateWindow' => $this->enquiryDuplicateWindow,
            'enquirySubmissionsEnabled' => $this->enquirySubmissionsEnabled,
            'privacyPolicyVersion' => $this->privacyPolicyVersion !== '' ? $this->privacyPolicyVersion : '[UNSET]',
        ];
    }
}
