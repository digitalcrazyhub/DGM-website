<?php declare(strict_types=1);

namespace App\Middleware;

use App\Config\SecurityConfig;
use App\Utils\CsrfToken;
use App\Utils\Logger;
use App\Utils\Request;
use App\Utils\Response;

/**
 * Verifies session-bound CSRF tokens on state-changing requests via constant-time comparison.
 */
final class CsrfMiddleware implements MiddlewareInterface
{
    /** @var list<string> */
    private const PROTECTED_METHODS = ['POST', 'PUT', 'PATCH', 'DELETE'];

    public function __construct(
        private readonly CsrfToken $csrfToken,
        private readonly SecurityConfig $securityConfig,
        private readonly ?Logger $logger = null,
    ) {
    }

    public function handle(Request $request, callable $next): Response
    {
        if (!in_array($request->method(), self::PROTECTED_METHODS, true)) {
            return $next($request);
        }

        $candidateToken = $request->header($this->securityConfig->csrfHeaderName);
        if (!$this->csrfToken->verify($candidateToken, $request->isHttps())) {
            $this->logger?->security('CSRF token verification failed', [
                'path' => $request->path(),
                'method' => $request->method(),
                'ip' => $request->clientIp(),
            ]);

            return Response::error(
                'CSRF_INVALID',
                'Security verification failed. Please refresh and try again.',
                403
            );
        }

        return $next($request);
    }
}
