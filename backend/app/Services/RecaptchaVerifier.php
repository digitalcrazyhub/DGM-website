<?php declare(strict_types=1);

namespace App\Services;

use App\Config\RecaptchaConfig;
use App\Utils\Logger;
use Throwable;

/**
 * Server-side Google reCAPTCHA v3 token verifier.
 *
 * Strictly uses HTTPS peer-verified POST requests and never logs secret keys or raw tokens.
 */
final class RecaptchaVerifier
{
    public const CODE_DISABLED = 'disabled';
    public const CODE_VERIFIED = 'verified';
    public const CODE_MISSING_TOKEN = 'missing_token';
    public const CODE_VERIFICATION_FAILED = 'verification_failed';
    public const CODE_LOW_SCORE = 'low_score';
    public const CODE_CONFIGURATION_ERROR = 'configuration_error';
    public const CODE_UNAVAILABLE = 'unavailable';

    /**
     * @param null|callable(string, array<string, string>, int): ?string $httpPost Optional transport override for tests
     */
    public function __construct(
        private readonly RecaptchaConfig $config,
        private readonly ?Logger $logger = null,
        private readonly mixed $httpPost = null,
    ) {
    }

    /**
     * @return array{
     *   ok: bool,
     *   code: 'disabled'|'verified'|'missing_token'|'verification_failed'|'low_score'|'configuration_error'|'unavailable',
     *   score: ?float,
     *   message: string
     * }
     */
    public function verify(mixed $rawToken, ?string $remoteIp = null): array
    {
        if (!$this->config->isEnabled()) {
            return [
                'ok' => true,
                'code' => self::CODE_DISABLED,
                'score' => null,
                'message' => 'reCAPTCHA verification disabled.',
            ];
        }

        $configError = $this->config->configurationError();
        if ($configError !== null) {
            $this->logger?->error('reCAPTCHA configuration incomplete', [
                'reason' => $configError,
            ], 'security');

            return [
                'ok' => false,
                'code' => self::CODE_CONFIGURATION_ERROR,
                'score' => null,
                'message' => 'Security verification is temporarily unavailable. Please try again later or email dgmfacilityservices@gmail.com.',
            ];
        }

        $token = is_string($rawToken) ? trim($rawToken) : '';
        if ($token === '' || strlen($token) > 4096) {
            return [
                'ok' => false,
                'code' => self::CODE_MISSING_TOKEN,
                'score' => null,
                'message' => 'Please complete the reCAPTCHA verification and try submitting again.',
            ];
        }

        $postFields = [
            'secret' => $this->config->secretKey,
            'response' => $token,
        ];
        if ($remoteIp !== null && filter_var($remoteIp, FILTER_VALIDATE_IP) !== false) {
            $postFields['remoteip'] = $remoteIp;
        }

        try {
            $rawResponse = $this->postVerification($this->config->verifyUrl, $postFields, $this->config->timeoutSeconds);
        } catch (Throwable $exception) {
            $this->logger?->error('reCAPTCHA verification request failed', [
                'exception' => $exception::class,
            ], 'security');

            return [
                'ok' => false,
                'code' => self::CODE_UNAVAILABLE,
                'score' => null,
                'message' => 'Unable to verify reCAPTCHA right now. Please try again shortly or email dgmfacilityservices@gmail.com.',
            ];
        }

        if (!is_string($rawResponse) || trim($rawResponse) === '') {
            return [
                'ok' => false,
                'code' => self::CODE_UNAVAILABLE,
                'score' => null,
                'message' => 'Unable to verify reCAPTCHA right now. Please try again shortly or email dgmfacilityservices@gmail.com.',
            ];
        }

        $decoded = json_decode($rawResponse, true);
        if (!is_array($decoded) || ($decoded['success'] ?? false) !== true) {
            $this->logger?->security('reCAPTCHA verification rejected token', [
                'error_codes' => is_array($decoded['error-codes'] ?? null) ? $decoded['error-codes'] : [],
            ]);

            return [
                'ok' => false,
                'code' => self::CODE_VERIFICATION_FAILED,
                'score' => null,
                'message' => 'reCAPTCHA verification failed. Please refresh the page and submit your enquiry again.',
            ];
        }

        // Verify action name if present in Google's response
        if (isset($decoded['action']) && is_string($decoded['action']) && $decoded['action'] !== $this->config->expectedAction) {
            $this->logger?->security('reCAPTCHA action mismatch', [
                'expected' => $this->config->expectedAction,
                'actual' => $decoded['action'],
            ]);

            return [
                'ok' => false,
                'code' => self::CODE_VERIFICATION_FAILED,
                'score' => isset($decoded['score']) && is_numeric($decoded['score']) ? (float) $decoded['score'] : null,
                'message' => 'reCAPTCHA verification failed. Please refresh the page and submit your enquiry again.',
            ];
        }

        $score = isset($decoded['score']) && is_numeric($decoded['score']) ? (float) $decoded['score'] : null;
        if ($score === null || $score < $this->config->minScore) {
            $this->logger?->security('reCAPTCHA score below threshold', [
                'score' => $score,
                'min_score' => $this->config->minScore,
            ]);

            return [
                'ok' => false,
                'code' => self::CODE_LOW_SCORE,
                'score' => $score,
                'message' => 'Automated submission protection blocked this request. Please try again or email dgmfacilityservices@gmail.com directly.',
            ];
        }

        return [
            'ok' => true,
            'code' => self::CODE_VERIFIED,
            'score' => $score,
            'message' => 'reCAPTCHA verified.',
        ];
    }

    /**
     * @param array<string, string> $postFields
     */
    private function postVerification(string $url, array $postFields, int $timeoutSeconds): ?string
    {
        if ($this->httpPost !== null) {
            $fn = $this->httpPost;
            return $fn($url, $postFields, $timeoutSeconds);
        }

        $encoded = http_build_query($postFields, '', '&', PHP_QUERY_RFC3986);

        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            if ($ch === false) {
                return null;
            }
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $encoded,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
                CURLOPT_TIMEOUT => $timeoutSeconds,
                CURLOPT_CONNECTTIMEOUT => min(3, $timeoutSeconds),
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
            ]);
            $response = curl_exec($ch);
            curl_close($ch);
            return is_string($response) ? $response : null;
        }

        $context = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => "Content-Type: application/x-www-form-urlencoded\r\n",
                'content' => $encoded,
                'timeout' => $timeoutSeconds,
                'ignore_errors' => true,
            ],
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
            ],
        ]);

        $response = @file_get_contents($url, false, $context);
        return is_string($response) ? $response : null;
    }
}
