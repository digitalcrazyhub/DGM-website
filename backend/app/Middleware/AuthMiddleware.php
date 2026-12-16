<?php declare(strict_types=1);

namespace App\Middleware;

use App\Services\AuthService;
use App\Utils\Logger;
use App\Utils\Request;
use App\Utils\Response;
use Throwable;

/**
 * Verifies an active authenticated administrator session on protected routes.
 * Revalidates live account status and active flag against AdminUserRepository.
 */
final class AuthMiddleware implements MiddlewareInterface
{
    public const REQUEST_ADMIN_ATTRIBUTE = 'auth_admin';
    public const REQUEST_ADMIN_ID_ATTRIBUTE = 'admin_id';

    public function __construct(
        private readonly AuthService $authService,
        private readonly ?Logger $logger = null,
    ) {
    }

    public function handle(Request $request, callable $next): Response
    {
        try {
            $admin = $this->authService->getAuthenticatedAdmin($request->isHttps());
        } catch (Throwable $exception) {
            $this->logger?->error('Authentication session verification failed', [
                'exception' => $exception::class,
                'path' => $request->path(),
            ]);

            return Response::error(
                'INTERNAL_ERROR',
                'Authentication service is temporarily unavailable.',
                500
            );
        }

        if ($admin === null) {
            return Response::error(
                'UNAUTHENTICATED',
                'Authentication is required to access this resource.',
                401
            );
        }

        $authenticatedRequest = $request
            ->withAttribute(self::REQUEST_ADMIN_ATTRIBUTE, $admin)
            ->withAttribute(self::REQUEST_ADMIN_ID_ATTRIBUTE, $admin->id);

        return $next($authenticatedRequest);
    }
}
