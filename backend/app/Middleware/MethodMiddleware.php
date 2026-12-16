<?php declare(strict_types=1);

namespace App\Middleware;

use App\Utils\Request;
use App\Utils\Response;

/**
 * Enforces an explicit HTTP method allowlist on a route, returning 405 with Allow header.
 */
final class MethodMiddleware implements MiddlewareInterface
{
    /** @var list<string> */
    private readonly array $allowedMethods;

    /**
     * @param list<string> $allowedMethods
     */
    public function __construct(array $allowedMethods)
    {
        $normalized = [];
        foreach ($allowedMethods as $method) {
            $upper = strtoupper(trim($method));
            if ($upper !== '' && !in_array($upper, $normalized, true)) {
                $normalized[] = $upper;
            }
        }
        $this->allowedMethods = $normalized;
    }

    public function handle(Request $request, callable $next): Response
    {
        if (!in_array($request->method(), $this->allowedMethods, true)) {
            return Response::error(
                code: 'METHOD_NOT_ALLOWED',
                message: 'HTTP method is not allowed for this endpoint.',
                statusCode: 405,
                headers: ['Allow' => implode(', ', $this->allowedMethods)]
            );
        }

        return $next($request);
    }
}
