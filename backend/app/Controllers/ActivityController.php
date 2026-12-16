<?php declare(strict_types=1);

namespace App\Controllers;

use App\Middleware\AuthMiddleware;
use App\Models\AdminUser;
use App\Repositories\ActivityLogRepository;
use App\Utils\Request;
use App\Utils\Response;
use App\Utils\Sanitizer;

/**
 * Controller for admin activity logs endpoint:
 * - GET /api/v1/admin/activity.php
 */
final class ActivityController
{
    public function __construct(
        private readonly ActivityLogRepository $activityLogRepository,
    ) {
    }

    public function index(Request $request): Response
    {
        $admin = $request->attribute(AuthMiddleware::REQUEST_ADMIN_ATTRIBUTE);
        if (!$admin instanceof AdminUser) {
            return Response::error('UNAUTHENTICATED', 'Authentication is required.', 401);
        }

        $query = $request->queryParameters();
        $page = max(1, (int) ($query['page'] ?? 1));
        $perPage = max(1, min(100, (int) ($query['per_page'] ?? 25)));

        $actorId = isset($query['actor_id']) && is_numeric($query['actor_id']) ? (int) $query['actor_id'] : null;
        $actionType = isset($query['action_type']) ? Sanitizer::cleanSingleLine((string) $query['action_type']) : null;
        $dateFrom = isset($query['date_from']) ? Sanitizer::cleanSingleLine((string) $query['date_from']) : null;
        $dateTo = isset($query['date_to']) ? Sanitizer::cleanSingleLine((string) $query['date_to']) : null;

        $result = $this->activityLogRepository->listPaginated(
            page: $page,
            perPage: $perPage,
            actorId: $actorId,
            actionType: $actionType,
            dateFrom: $dateFrom,
            dateTo: $dateTo,
        );

        $safeItems = [];
        foreach ($result['items'] as $item) {
            $safeItems[] = $item->toSafeArray();
        }

        return Response::success(
            data: [
                'items' => $safeItems,
                'pagination' => [
                    'total' => $result['total'],
                    'page' => $result['page'],
                    'per_page' => $result['per_page'],
                    'total_pages' => $result['total_pages'],
                ],
            ],
            statusCode: 200
        );
    }
}
