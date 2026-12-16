<?php declare(strict_types=1);

namespace App\Controllers;

use App\Middleware\AuthMiddleware;
use App\Models\AdminUser;
use App\Repositories\RateLimitRepository;
use App\Services\AuthorizationService;
use App\Services\AuthService;
use App\Utils\PasswordHasher;
use App\Utils\Request;
use App\Utils\Response;
use App\Utils\Sanitizer;
use Throwable;

/**
 * Thin HTTP controller for administrator authentication endpoints:
 * - POST /api/v1/admin/login.php
 * - POST /api/v1/admin/logout.php
 * - GET  /api/v1/admin/me.php
 *
 * Strictly delegates business rules to AuthService and AuthorizationService.
 */
final class AuthController
{
    public function __construct(
        private readonly AuthService $authService,
        private readonly AuthorizationService $authorizationService,
        private readonly ?RateLimitRepository $rateLimitRepository = null,
    ) {
    }

    public function login(Request $request): Response
    {
        $payload = $request->jsonBody();

        $errors = [];
        $normalizedEmail = Sanitizer::normalizeEmail($payload['email'] ?? '');
        $rawPassword = $payload['password'] ?? '';

        if (
            $normalizedEmail === ''
            || mb_strlen($normalizedEmail, 'UTF-8') > 190
            || filter_var($normalizedEmail, FILTER_VALIDATE_EMAIL) === false
        ) {
            $errors['email'] = 'Please enter a valid administrator email address.';
        }

        if (
            !is_string($rawPassword)
            || $rawPassword === ''
            || str_contains($rawPassword, "\0")
            || mb_strlen($rawPassword, 'UTF-8') > PasswordHasher::MAX_PASSWORD_LENGTH
        ) {
            $errors['password'] = 'Please enter your password.';
        }

        if ($errors !== []) {
            return Response::error(
                code: 'VALIDATION_ERROR',
                message: 'Please provide valid login credentials.',
                statusCode: 422,
                fields: $errors
            );
        }

        $result = $this->authService->attemptLogin(
            email: $normalizedEmail,
            password: (string) $rawPassword,
            isHttps: $request->isHttps(),
            clientIp: $request->clientIp(),
        );

        if (!$result['authenticated']) {
            return Response::error(
                code: $result['code'] ?? 'INVALID_CREDENTIALS',
                message: $result['message'] ?? 'Invalid email or password.',
                statusCode: 401
            );
        }

        if ($this->rateLimitRepository !== null) {
            try {
                $ipPart = $request->clientIp() ?? 'unidentified-client';
                $this->rateLimitRepository->resetBucket('admin_login', $ipPart . '|' . $normalizedEmail);
            } catch (Throwable) {
                // Non-critical cleanup; successful authentication proceeds cleanly
            }
        }

        return Response::success(
            data: [
                'admin' => $result['admin'] ?? [],
                'capabilities' => $result['capabilities'] ?? [],
                'csrf_token' => $result['csrf_token'] ?? '',
            ],
            message: 'Authenticated successfully.',
            statusCode: 200
        );
    }

    public function logout(Request $request): Response
    {
        $admin = $request->attribute(AuthMiddleware::REQUEST_ADMIN_ATTRIBUTE);
        if (!$admin instanceof AdminUser) {
            return Response::error(
                'UNAUTHENTICATED',
                'Authentication is required to access this resource.',
                401
            );
        }

        $this->authService->logout(
            isHttps: $request->isHttps(),
            adminId: $admin->id,
            clientIp: $request->clientIp(),
        );

        return Response::success(
            data: ['logged_out' => true],
            message: 'Logged out successfully.',
            statusCode: 200
        );
    }

    public function me(Request $request): Response
    {
        $admin = $request->attribute(AuthMiddleware::REQUEST_ADMIN_ATTRIBUTE);
        if (!$admin instanceof AdminUser) {
            return Response::error(
                'UNAUTHENTICATED',
                'Authentication is required to access this resource.',
                401
            );
        }

        return Response::success(
            data: [
                'admin' => $admin->toSafeProfile(),
                'capabilities' => $this->authorizationService->capabilitiesForAdmin($admin),
            ],
            statusCode: 200
        );
    }
}
