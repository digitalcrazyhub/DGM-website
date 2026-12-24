<?php declare(strict_types=1);

namespace App\Config;

/**
 * Google reCAPTCHA v3 configuration with fail-closed defaults.
 *
 * Security guarantees:
 * - RECAPTCHA_ENABLED defaults strictly to false.
 * - Secret key is masked in __debugInfo() and never exposed to frontend APIs.
 * - Minimum score is clamped to [0.0, 1.0].
 */
final readonly class RecaptchaConfig
{
    public const VERIFY_URL = 'https://www.google.com/recaptcha/api/siteverify';

    private const MIN_TIMEOUT_SECONDS = 3;
    private const MAX_TIMEOUT_SECONDS = 15;

    public function __construct(
        public bool $enabled = false,
        public string $siteKey = '',
        public string $secretKey = '',
        public float $minScore = 0.5,
        public string $expectedAction = 'contact_enquiry',
        public int $timeoutSeconds = 5,
        public string $verifyUrl = self::VERIFY_URL,
    ) {
    }

    public static function fromEnv(): self
    {
        $enabled = self::parseStrictFlag(EnvLoader::get('RECAPTCHA_ENABLED'));
        $siteKey = trim(EnvLoader::getString('RECAPTCHA_SITE_KEY', '', true));
        $secretKey = trim(EnvLoader::getString('RECAPTCHA_SECRET_KEY', '', true));

        $rawScore = EnvLoader::get('RECAPTCHA_MIN_SCORE');
        $minScore = 0.5;
        if ($rawScore !== null && trim($rawScore) !== '' && is_numeric(trim($rawScore))) {
            $parsed = (float) trim($rawScore);
            $minScore = max(0.0, min(1.0, $parsed));
        }

        $rawAction = trim(EnvLoader::getString('RECAPTCHA_ACTION', 'contact_enquiry'));
        $expectedAction = preg_match('/^[A-Za-z0-9_\/]{1,64}$/', $rawAction) === 1
            ? $rawAction
            : 'contact_enquiry';

        $rawTimeout = EnvLoader::get('RECAPTCHA_TIMEOUT');
        $timeout = 5;
        if ($rawTimeout !== null && trim($rawTimeout) !== '' && preg_match('/^\d+$/', trim($rawTimeout)) === 1) {
            $timeout = max(self::MIN_TIMEOUT_SECONDS, min(self::MAX_TIMEOUT_SECONDS, (int) trim($rawTimeout)));
        }

        return new self(
            enabled: $enabled,
            siteKey: $siteKey,
            secretKey: $secretKey,
            minScore: $minScore,
            expectedAction: $expectedAction,
            timeoutSeconds: $timeout,
        );
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function isConfiguredAndEnabled(): bool
    {
        return $this->enabled && $this->configurationError() === null;
    }

    public function configurationError(): ?string
    {
        if ($this->siteKey === '') {
            return 'reCAPTCHA configuration incomplete: RECAPTCHA_SITE_KEY is missing.';
        }

        if ($this->secretKey === '') {
            return 'reCAPTCHA configuration incomplete: RECAPTCHA_SECRET_KEY is missing.';
        }

        if ($this->minScore < 0.0 || $this->minScore > 1.0) {
            return 'reCAPTCHA configuration invalid: RECAPTCHA_MIN_SCORE must be between 0.0 and 1.0.';
        }

        if ($this->expectedAction === '') {
            return 'reCAPTCHA configuration invalid: RECAPTCHA_ACTION is missing.';
        }

        return null;
    }

    private static function parseStrictFlag(?string $raw): bool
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
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'enabled' => $this->enabled,
            'siteKey' => $this->siteKey !== '' ? '[SET]' : '[EMPTY]',
            'secretKey' => $this->secretKey !== '' ? '[REDACTED]' : '[EMPTY]',
            'minScore' => $this->minScore,
            'expectedAction' => $this->expectedAction,
            'timeoutSeconds' => $this->timeoutSeconds,
        ];
    }
}
