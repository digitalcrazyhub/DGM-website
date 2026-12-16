<?php declare(strict_types=1);

namespace App\Controllers;

use App\Middleware\AuthMiddleware;
use App\Models\AdminUser;
use App\Repositories\ActivityLogRepository;
use App\Repositories\NotificationRepository;
use App\Utils\Request;
use App\Utils\Response;

/**
 * Controller for admin notifications endpoints:
 * - GET /api/v1/admin/notifications.php
 * - PATCH /api/v1/admin/notification-read.php
 */
final class NotificationController
{
    public function __construct(
        private readonly NotificationRepository $notificationRepository,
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
        $unreadOnly = isset($query['unread_only']) && filter_var($query['unread_only'], FILTER_VALIDATE_BOOLEAN);

        $result = $this->notificationRepository->listForAdmin($admin->id, $unreadOnly, $page, $perPage);

        $safeItems = [];
        foreach ($result['items'] as $item) {
            $safeItems[] = $item->toSafeArray();
        }

        return Response::success(
            data: [
                'items' => $safeItems,
                'unread_count' => $result['unread_count'],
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

    public function markRead(Request $request): Response
    {
        $admin = $request->attribute(AuthMiddleware::REQUEST_ADMIN_ATTRIBUTE);
        if (!$admin instanceof AdminUser) {
            return Response::error('UNAUTHENTICATED', 'Authentication is required.', 401);
        }

        $body = $request->jsonBody();
        $id = isset($body['id']) && is_numeric($body['id']) ? (int) $body['id'] : 0;

        if ($id <= 0) {
            return Response::error('VALIDATION_ERROR', 'A valid notification ID is required.', 422);
        }

        $updated = $this->notificationRepository->markAsRead($id, $admin->id);
        if (!$updated) {
            return Response::error('NOT_FOUND', 'Notification not found or already read.', 404);
        }

        try {
            $this->activityLogRepository->log(
                adminUserId: $admin->id,
                actionType: 'notification_marked_read',
                entityType: 'notification',
                entityId: $id,
                details: null,
                ipAddress: $request->clientIp(),
                userAgent: $request->header('User-Agent'),
            );
        } catch (\Throwable) {
        }

        return Response::success(
            data: ['id' => $id, 'is_read' => true],
            message: 'Notification marked as read.',
            statusCode: 200
        );
    }
}
