<?php declare(strict_types=1);

namespace App\Middleware;

use App\Config\SecurityConfig;
use App\Repositories\RateLimitRepository;
use App\Utils\Logger;
use App\Utils\Request;
use App\Utils\Response;
use App\Utils\Sanitizer;
use Throwable;

/**
 * Enforces database-backed request rate limits using trusted client IP resolution
 * and optional normalized email composition for login throttling.
 */
final class RateLimitMiddleware implements MiddlewareInterface
{
    public function __construct(
        private readonly RateLimitRepository $rateLimitRepository,
        private readonly SecurityConfig $securityConfig,
        private readonly ?Logger $logger = null,
        private readonly string $bucket = 'enquiry_create',
        private readonly ?int $maxAttempts = null,
        private readonly ?int $windowSeconds = null,
        private readonly bool $includeEmailFromJson = false,
    ) {
    }

    public function handle(Request $request, callable $next): Response
    {
        $clientIp = $request->clientIp();
        $ipPart = ($clientIp !== null && $clientIp !== '') ? $clientIp : 'unidentified-client';
        $identifier = $this->resolveIdentifier($request, $ipPart);

        $limit = $this->maxAttempts ?? $this->securityConfig->enquiryRateLimitMax;
        $window = $this->windowSeconds ?? $this->securityConfig->enquiryRateLimitWindow;

        try {
            $outcome = $this->rateLimitRepository->consume(
                bucket: $this->bucket,
                identifier: $identifier,
                maxAttempts: $limit,
                windowSeconds: $window,
            );
        } catch (Throwable $exception) {
            $this->logger?->error('Rate limit storage error', [
                'exception' => $exception::class,
                'bucket' => $this->bucket,
                'path' => $request->path(),
            ]);

            return Response::error(
                'SERVICE_UNAVAILABLE',
                'The service is temporarily unavailable. Please try again later.',
                500
            );
        }

        if (!$outcome['allowed']) {
            $retryAfter = max(1, (int) $outcome['retry_after']);

            $logMessage = str_starts_with($this->bucket, 'admin_login')
                ? 'Account login lockout triggered'
                : 'Rate limit exceeded';

            $this->logger?->security($logMessage, [
                'bucket' => $this->bucket,
                'path' => $request->path(),
                'retry_after' => $retryAfter,
            ]);

            return Response::json(
                [
                    'success' => false,
                    'error' => [
                        'code' => 'RATE_LIMITED',
                        'message' => 'Too many requests were sent in a short period. Please wait a few minutes before trying again.',
                        'retry_after' => $retryAfter,
                    ],
                ],
                429,
                ['Retry-After' => (string) $retryAfter]
            );
        }

        return $next($request);
    }

    private function resolveIdentifier(Request $request, string $ipPart): string
    {
        if (!$this->includeEmailFromJson) {
            return $ipPart;
        }

        try {
            $payload = $request->jsonBody();
            $normalizedEmail = Sanitizer::normalizeEmail($payload['email'] ?? '');
        } catch (Throwable) {
            $normalizedEmail = '';
        }

        return $ipPart . '|' . ($normalizedEmail !== '' ? $normalizedEmail : 'missing-email');
    }
}
