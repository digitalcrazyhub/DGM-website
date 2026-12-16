<?php declare(strict_types=1);

namespace App\Config;

use App\Utils\Sanitizer;

/**
 * Authenticated SMTP mail configuration with fail-closed defaults.
 *
 * Security guarantees:
 * - MAIL_ENABLED defaults strictly to false; missing, blank, or invalid tokens stay disabled.
 * - Requires authenticated encrypted SMTP ('tls' STARTTLS or 'ssl' SMTPS); disallows unencrypted relay.
 * - Validates host, port, timeout, email addresses, and header-injection safety prior to transport.
 * - Redacts SMTP username and password in __debugInfo().
 */
final readonly class MailConfig
{
    /** @var list<string> */
    private const ALLOWED_ENCRYPTIONS = ['tls', 'ssl'];

    private const MIN_TIMEOUT_SECONDS = 3;
    private const MAX_TIMEOUT_SECONDS = 60;

    public function __construct(
        public string $host,
        public int $port,
        public string $encryption,
        public string $username,
        public string $password,
        public string $fromAddress,
        public string $fromName,
        public string $toAddress,
        public string $toName = 'DGM Facility Services',
        public int $timeoutSeconds = 10,
        public bool $enabled = false,
    ) {
    }

    public static function fromEnv(): self
    {
        $enabled = self::parseStrictFlag(EnvLoader::get('MAIL_ENABLED'));

        $rawPort = EnvLoader::get('MAIL_PORT');
        $port = 587;
        if ($rawPort !== null && trim($rawPort) !== '') {
            $trimmedPort = trim($rawPort);
            $port = preg_match('/^\d+$/', $trimmedPort) === 1 ? (int) $trimmedPort : 0;
        }

        $rawEnc = EnvLoader::get('MAIL_ENCRYPTION');
        $encryption = ($rawEnc === null || trim($rawEnc) === '')
            ? 'tls'
            : strtolower(trim($rawEnc));

        $rawTimeout = EnvLoader::get('MAIL_TIMEOUT');
        $timeout = 10;
        if ($rawTimeout !== null && trim($rawTimeout) !== '') {
            $trimmedTimeout = trim($rawTimeout);
            if (preg_match('/^-?\d+$/', $trimmedTimeout) === 1) {
                $timeout = (int) $trimmedTimeout;
            } else {
                $timeout = 0;
            }
        }

        return new self(
            host: trim(EnvLoader::getString('MAIL_HOST', '', true)),
            port: $port,
            encryption: $encryption,
            username: trim(EnvLoader::getString('MAIL_USERNAME', '', true)),
            password: EnvLoader::getString('MAIL_PASSWORD', '', true),
            fromAddress: trim(EnvLoader::getString('MAIL_FROM_ADDRESS', '', true)),
            fromName: trim(EnvLoader::getString('MAIL_FROM_NAME', 'DGM Facility Services')),
            toAddress: trim(EnvLoader::getString('MAIL_TO_ADDRESS', 'dgmfacilityservices@gmail.com')),
            toName: trim(EnvLoader::getString('MAIL_TO_NAME', 'DGM Facility Services')),
            timeoutSeconds: $timeout,
            enabled: $enabled,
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

    /**
     * Validate completeness and safety of SMTP transport parameters.
     * Returns null when valid, or a non-secret failure description otherwise.
     */
    public function configurationError(): ?string
    {
        if (
            $this->host === ''
            || Sanitizer::hasHeaderInjectionChars($this->host)
            || preg_match('/\s/', $this->host) === 1
        ) {
            return 'SMTP configuration incomplete: MAIL_HOST is missing or invalid.';
        }

        if ($this->port < 1 || $this->port > 65535) {
            return 'SMTP configuration invalid: MAIL_PORT must be between 1 and 65535.';
        }

        if (!in_array($this->encryption, self::ALLOWED_ENCRYPTIONS, true)) {
            return 'SMTP configuration invalid: MAIL_ENCRYPTION must be tls or ssl.';
        }

        if ($this->username === '' || trim($this->password) === '') {
            return 'SMTP configuration incomplete: authenticated credentials are missing.';
        }

        if (
            Sanitizer::hasHeaderInjectionChars($this->fromAddress)
            || filter_var($this->fromAddress, FILTER_VALIDATE_EMAIL) === false
        ) {
            return 'SMTP configuration invalid: MAIL_FROM_ADDRESS is missing or malformed.';
        }

        if (
            Sanitizer::hasHeaderInjectionChars($this->toAddress)
            || filter_var($this->toAddress, FILTER_VALIDATE_EMAIL) === false
        ) {
            return 'SMTP configuration invalid: MAIL_TO_ADDRESS is missing or malformed.';
        }

        if (
            $this->fromName === ''
            || Sanitizer::hasHeaderInjectionChars($this->fromName)
            || $this->toName === ''
            || Sanitizer::hasHeaderInjectionChars($this->toName)
        ) {
            return 'SMTP configuration invalid: sender or recipient display name contains unsafe characters.';
        }

        if (
            $this->timeoutSeconds < self::MIN_TIMEOUT_SECONDS
            || $this->timeoutSeconds > self::MAX_TIMEOUT_SECONDS
        ) {
            return 'SMTP configuration invalid: MAIL_TIMEOUT must be between 3 and 60 seconds.';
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
     * Prevent accidental SMTP credential leakage in debug output.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'enabled' => $this->enabled,
            'host' => $this->host,
            'port' => $this->port,
            'encryption' => $this->encryption,
            'username' => $this->username !== '' ? '[SET]' : '[EMPTY]',
            'password' => $this->password !== '' ? '[REDACTED]' : '[EMPTY]',
            'fromAddress' => $this->fromAddress,
            'fromName' => $this->fromName,
            'toAddress' => $this->toAddress,
            'toName' => $this->toName,
            'timeoutSeconds' => $this->timeoutSeconds,
        ];
    }
}
