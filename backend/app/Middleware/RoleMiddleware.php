<?php declare(strict_types=1);

namespace App\Middleware;

use App\Models\AdminUser;
use App\Services\AuthorizationService;
use App\Utils\Logger;
use App\Utils\Request;
use App\Utils\Response;

/**
 * Enforces server-side RBAC permissions on authenticated administrator routes.
 * Denies access by default when capabilities/roles are missing or unrecognized.
 */
final class RoleMiddleware implements MiddlewareInterface
{
    /**
     * @param list<string> $requiredCapabilities
     * @param list<string> $allowedRoles
     */
    public function __construct(
        private readonly AuthorizationService $authorizationService,
        private readonly array $requiredCapabilities = [],
        private readonly array $allowedRoles = [],
        private readonly ?Logger $logger = null,
    ) {
    }

    public function handle(Request $request, callable $next): Response
    {
        $admin = $request->attribute(AuthMiddleware::REQUEST_ADMIN_ATTRIBUTE);
        if (!$admin instanceof AdminUser) {
            return Response::error(
                'UNAUTHENTICATED',
                'Authentication is required to access this resource.',
                401
            );
        }

        if (!$this->authorizationService->canAccess($admin, $this->requiredCapabilities, $this->allowedRoles)) {
            $this->logger?->security('Admin authorization denied', [
                'event' => 'authorization_denied',
                'admin_id' => $admin->id,
                'role' => $admin->role,
                'path' => $request->path(),
            ]);

            return Response::error(
                'FORBIDDEN',
                'You do not have permission to perform this action.',
                403
            );
        }

        return $next($request);
    }
}
