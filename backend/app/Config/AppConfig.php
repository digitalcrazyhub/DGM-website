<?php declare(strict_types=1);

namespace App\Config;

use DateTimeZone;

/**
 * Core application configuration resolved from environment variables.
 * Production debug mode defaults strictly to false.
 */
final readonly class AppConfig
{
    /** @var list<string> */
    private const ALLOWED_ENVS = ['local', 'staging', 'production'];

    /**
     * @param list<string> $localAllowedOrigins Explicit extra local origins honored strictly when APP_ENV === 'local'.
     */
    public function __construct(
        public string $name,
        public string $env,
        public bool $debug,
        public string $timezone,
        public string $url,
        public array $localAllowedOrigins = [],
    ) {
    }

    public static function fromEnv(): self
    {
        $rawEnv = strtolower(trim(EnvLoader::getString('APP_ENV', 'local')));
        $env = in_array($rawEnv, self::ALLOWED_ENVS, true) ? $rawEnv : 'local';

        // Production debug mode MUST default to false unless explicitly enabled
        $defaultDebug = $env !== 'production';
        $debug = EnvLoader::getBool('APP_DEBUG', $defaultDebug);

        $rawTimezone = trim(EnvLoader::getString('APP_TIMEZONE', 'Asia/Kolkata'));
        $timezone = in_array($rawTimezone, DateTimeZone::listIdentifiers(), true)
            ? $rawTimezone
            : 'Asia/Kolkata';

        $url = rtrim(trim(EnvLoader::getString('APP_URL', 'http://dgm.local')), '/');
        if ($url === '') {
            $url = 'http://dgm.local';
        }

        $localAllowedOrigins = [];
        if ($env === 'local') {
            $rawLocalOrigins = trim(EnvLoader::getString('APP_LOCAL_ORIGINS', ''));
            if ($rawLocalOrigins !== '') {
                foreach (explode(',', $rawLocalOrigins) as $candidate) {
                    $clean = rtrim(trim($candidate), '/');
                    if ($clean !== '') {
                        $localAllowedOrigins[] = $clean;
                    }
                }
            }
        }

        return new self(
            name: trim(EnvLoader::getString('APP_NAME', 'DGM Facility Services')),
            env: $env,
            debug: $debug,
            timezone: $timezone,
            url: $url,
            localAllowedOrigins: $localAllowedOrigins,
        );
    }

    public function isProduction(): bool
    {
        return $this->env === 'production';
    }

    public function isLocal(): bool
    {
        return $this->env === 'local';
    }
}
