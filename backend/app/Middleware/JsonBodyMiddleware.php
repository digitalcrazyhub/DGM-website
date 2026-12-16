<?php declare(strict_types=1);

namespace App\Middleware;

use App\Utils\Request;
use App\Utils\Response;
use InvalidArgumentException;

/**
 * Validates Content-Type, maximum body byte limit, and JSON object syntax
 * for payload-bearing API requests before reaching controllers.
 */
final class JsonBodyMiddleware implements MiddlewareInterface
{
    /** @var list<string> */
    private readonly array $methodsRequiringJson;

    /**
     * @param list<string> $methodsRequiringJson
     */
    public function __construct(array $methodsRequiringJson = ['POST', 'PUT', 'PATCH'])
    {
        $this->methodsRequiringJson = array_map(
            static fn (string $m): string => strtoupper(trim($m)),
            $methodsRequiringJson
        );
    }

    public function handle(Request $request, callable $next): Response
    {
        if (!in_array($request->method(), $this->methodsRequiringJson, true)) {
            return $next($request);
        }

        if ($request->bodyExceedsLimit()) {
            return Response::error(
                'PAYLOAD_TOO_LARGE',
                'Request payload exceeds the maximum allowed size.',
                413
            );
        }

        if (!$request->isJsonContentType()) {
            return Response::error(
                'UNSUPPORTED_MEDIA_TYPE',
                'Content-Type must be application/json.',
                415
            );
        }

        try {
            $request->jsonBody();
        } catch (InvalidArgumentException $e) {
            return match ($e->getMessage()) {
                'PAYLOAD_TOO_LARGE' => Response::error(
                    'PAYLOAD_TOO_LARGE',
                    'Request payload exceeds the maximum allowed size.',
                    413
                ),
                'EMPTY_BODY' => Response::error(
                    'EMPTY_BODY',
                    'JSON request body is required.',
                    400
                ),
                default => Response::error(
                    'INVALID_JSON',
                    'Malformed JSON request body.',
                    400
                ),
            };
        }

        return $next($request);
    }
}
