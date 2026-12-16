<?php declare(strict_types=1);

namespace App\Controllers;

use App\Middleware\AuthMiddleware;
use App\Models\AdminUser;
use App\Repositories\ActivityLogRepository;
use App\Repositories\AdminEnquiryRepository;
use App\Utils\Request;
use App\Utils\Response;

/**
 * Controller for admin dashboard summary endpoint:
 * - GET /api/v1/admin/dashboard.php
 */
final class DashboardController
{
    public function __construct(
        private readonly AdminEnquiryRepository $adminEnquiryRepository,
        private readonly ActivityLogRepository $activityLogRepository,
    ) {
    }

    public function summary(Request $request): Response
    {
        $admin = $request->attribute(AuthMiddleware::REQUEST_ADMIN_ATTRIBUTE);
        if (!$admin instanceof AdminUser) {
            return Response::error('UNAUTHENTICATED', 'Authentication is required.', 401);
        }

        $summary = $this->adminEnquiryRepository->getDashboardSummary();

        try {
            $this->activityLogRepository->log(
                adminUserId: $admin->id,
                actionType: 'dashboard_viewed',
                entityType: 'dashboard',
                entityId: null,
                details: null,
                ipAddress: $request->clientIp(),
                userAgent: $request->header('User-Agent'),
            );
        } catch (\Throwable) {
            // Audit logging failure never breaks primary dashboard request
        }

        return Response::success(
            data: $summary,
            message: 'Dashboard summary retrieved successfully.',
            statusCode: 200
        );
    }
}
