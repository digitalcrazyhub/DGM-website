<?php declare(strict_types=1);

namespace App\Controllers;

use App\Middleware\AuthMiddleware;
use App\Models\AdminUser;
use App\Repositories\ActivityLogRepository;
use App\Repositories\AdminEnquiryRepository;
use App\Repositories\AdminUserRepository;
use App\Repositories\NotificationRepository;
use App\Repositories\EnquiryRepository;
use App\Services\SmtpMailerService;
use App\Utils\Request;
use App\Utils\Response;
use App\Utils\Sanitizer;

/**
 * Controller for admin enquiry management endpoints:
 * - GET /api/v1/admin/enquiries.php
 * - GET /api/v1/admin/enquiry.php
 * - PATCH /api/v1/admin/enquiry-status.php
 * - POST /api/v1/admin/enquiry-note.php
 * - PATCH /api/v1/admin/enquiry-assignment.php
 */
final class AdminEnquiryController
{
    private const ALLOWED_STATUSES = ['new', 'contacted', 'follow_up', 'quoted', 'converted', 'closed'];

    public function __construct(
        private readonly AdminEnquiryRepository $adminEnquiryRepository,
        private readonly AdminUserRepository $adminUserRepository,
        private readonly ActivityLogRepository $activityLogRepository,
        private readonly NotificationRepository $notificationRepository,
        private readonly ?EnquiryRepository $enquiryRepository = null,
        private readonly ?SmtpMailerService $mailerService = null,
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

        $filters = [
            'page' => $page,
            'per_page' => $perPage,
            'q' => isset($query['q']) ? Sanitizer::cleanSingleLine((string) $query['q']) : null,
            'status' => isset($query['status']) ? Sanitizer::cleanSingleLine((string) $query['status']) : null,
            'enquiry_type' => isset($query['enquiry_type']) ? Sanitizer::cleanSingleLine((string) $query['enquiry_type']) : null,
            'service_slug' => isset($query['service_slug']) ? Sanitizer::cleanSingleLine((string) $query['service_slug']) : null,
            'property_type' => isset($query['property_type']) ? Sanitizer::cleanSingleLine((string) $query['property_type']) : null,
            'date_from' => isset($query['date_from']) ? Sanitizer::cleanSingleLine((string) $query['date_from']) : null,
            'date_to' => isset($query['date_to']) ? Sanitizer::cleanSingleLine((string) $query['date_to']) : null,
            'assigned_admin_id' => isset($query['assigned_admin_id']) && is_numeric($query['assigned_admin_id']) ? (int) $query['assigned_admin_id'] : null,
            'sort' => isset($query['sort']) ? Sanitizer::cleanSingleLine((string) $query['sort']) : 'created_at',
            'order' => isset($query['order']) ? Sanitizer::cleanSingleLine((string) $query['order']) : 'DESC',
        ];

        $result = $this->adminEnquiryRepository->listPaginated($filters);

        // Sanitize sensitive fields from enquiry items
        $sanitizedItems = [];
        foreach ($result['items'] as $item) {
            $sanitizedItems[] = [
                'id' => (int) $item['id'],
                'reference_code' => (string) $item['reference_code'],
                'full_name' => (string) $item['full_name'],
                'email' => (string) $item['email'],
                'phone' => (string) $item['phone'],
                'property_type' => (string) $item['property_type'],
                'enquiry_type' => (string) $item['enquiry_type'],
                'service_slug' => $item['service_slug'] !== null ? (string) $item['service_slug'] : 'general-enquiry',
                'service_name' => $item['service_name'] !== null ? (string) $item['service_name'] : 'General Enquiry',
                'location' => (string) $item['location'],
                'status' => (string) $item['status'],
                'assigned_admin_id' => $item['assigned_admin_id'] !== null ? (int) $item['assigned_admin_id'] : null,
                'assigned_admin_name' => $item['assigned_admin_name'] !== null ? (string) $item['assigned_admin_name'] : null,
                'email_notified_at' => $item['email_notified_at'],
                'created_at' => (string) $item['created_at'],
                'updated_at' => (string) $item['updated_at'],
            ];
        }

        return Response::success(
            data: [
                'items' => $sanitizedItems,
                'pagination' => [
                    'total' => $result['total'],
                    'page' => $result['page'],
                    'per_page' => $result['per_page'],
                    'total_pages' => $result['total_pages'],
                ],
            ],
            message: 'Enquiries retrieved successfully.',
            statusCode: 200
        );
    }

    public function show(Request $request): Response
    {
        $admin = $request->attribute(AuthMiddleware::REQUEST_ADMIN_ATTRIBUTE);
        if (!$admin instanceof AdminUser) {
            return Response::error('UNAUTHENTICATED', 'Authentication is required.', 401);
        }

        $query = $request->queryParameters();
        $id = isset($query['id']) && is_numeric($query['id']) ? (int) $query['id'] : 0;

        if ($id <= 0) {
            return Response::error('VALIDATION_ERROR', 'A valid enquiry ID is required.', 422);
        }

        $data = $this->adminEnquiryRepository->findByIdWithHistory($id);
        if ($data === null) {
            return Response::error('NOT_FOUND', 'Enquiry not found.', 404);
        }

        $row = $data['enquiry'];
        $historyRows = $data['history'];

        $enquiryPayload = [
            'id' => (int) $row['id'],
            'reference_code' => (string) $row['reference_code'],
            'full_name' => (string) $row['full_name'],
            'email' => (string) $row['email'],
            'phone' => (string) $row['phone'],
            'property_type' => (string) $row['property_type'],
            'enquiry_type' => (string) $row['enquiry_type'],
            'service_slug' => $row['service_slug'] !== null ? (string) $row['service_slug'] : 'general-enquiry',
            'service_name' => $row['service_name'] !== null ? (string) $row['service_name'] : 'General Enquiry',
            'location' => (string) $row['location'],
            'message' => (string) $row['message'],
            'consent_accepted' => ((int) $row['consent_accepted']) === 1,
            'consent_accepted_at' => (string) $row['consent_accepted_at'],
            'privacy_policy_version' => (string) $row['privacy_policy_version'],
            'status' => (string) $row['status'],
            'assigned_admin_id' => $row['assigned_admin_id'] !== null ? (int) $row['assigned_admin_id'] : null,
            'assigned_admin_name' => $row['assigned_admin_name'] !== null ? (string) $row['assigned_admin_name'] : null,
            'email_notified' => $row['email_notified_at'] !== null,
            'created_at' => (string) $row['created_at'],
            'updated_at' => (string) $row['updated_at'],
        ];

        $historyPayload = [];
        foreach ($historyRows as $h) {
            $historyPayload[] = [
                'id' => (int) $h['id'],
                'entry_type' => (string) $h['entry_type'], // 'status_change' or 'note'
                'old_status' => $h['old_status'],
                'new_status' => (string) $h['new_status'],
                'changed_by_admin_id' => $h['changed_by_admin_id'] !== null ? (int) $h['changed_by_admin_id'] : null,
                'admin_name' => $h['admin_name'] !== null ? (string) $h['admin_name'] : null,
                'remark' => $h['remark'] !== null ? (string) $h['remark'] : null,
                'follow_up_at' => $h['follow_up_at'],
                'created_at' => (string) $h['created_at'],
            ];
        }

        try {
            $this->activityLogRepository->log(
                adminUserId: $admin->id,
                actionType: 'enquiry_viewed',
                entityType: 'enquiry',
                entityId: (int) $row['id'],
                details: ['reference_code' => (string) $row['reference_code']],
                ipAddress: $request->clientIp(),
                userAgent: $request->header('User-Agent'),
            );
        } catch (\Throwable) {
        }

        return Response::success(
            data: [
                'enquiry' => $enquiryPayload,
                'history' => $historyPayload,
            ],
            statusCode: 200
        );
    }

    public function updateStatus(Request $request): Response
    {
        $admin = $request->attribute(AuthMiddleware::REQUEST_ADMIN_ATTRIBUTE);
        if (!$admin instanceof AdminUser) {
            return Response::error('UNAUTHENTICATED', 'Authentication is required.', 401);
        }

        $body = $request->jsonBody();
        $id = isset($body['id']) && is_numeric($body['id']) ? (int) $body['id'] : 0;
        $newStatus = isset($body['status']) ? Sanitizer::cleanSingleLine((string) $body['status']) : '';
        $remark = isset($body['remark']) ? Sanitizer::cleanSingleLine((string) $body['remark']) : null;

        $errors = [];
        if ($id <= 0) {
            $errors['id'] = 'A valid enquiry ID is required.';
        }
        if (!in_array($newStatus, self::ALLOWED_STATUSES, true)) {
            $errors['status'] = 'Invalid status specified.';
        }

        if ($errors !== []) {
            return Response::error('VALIDATION_ERROR', 'Please correct the validation errors.', 422, $errors);
        }

        $statusResult = $this->adminEnquiryRepository->updateStatus($id, $newStatus, $admin->id, $remark);
        if (!$statusResult['found']) {
            return Response::error('NOT_FOUND', 'Enquiry not found.', 404);
        }

        if (!$statusResult['changed']) {
            return Response::success(
                data: ['id' => $id, 'status' => $newStatus, 'changed' => false],
                message: 'Enquiry is already in this status.',
                statusCode: 200
            );
        }

        try {
            $this->activityLogRepository->log(
                adminUserId: $admin->id,
                actionType: 'enquiry_status_changed',
                entityType: 'enquiry',
                entityId: $id,
                details: ['new_status' => $newStatus, 'remark' => $remark],
                ipAddress: $request->clientIp(),
                userAgent: $request->header('User-Agent'),
            );
        } catch (\Throwable) {
        }

        return Response::success(
            data: [
                'id' => $id,
                'status' => $newStatus,
                'changed' => true,
                'old_status' => $statusResult['old_status'],
            ],
            message: 'Enquiry status updated successfully.',
            statusCode: 200
        );
    }

    public function addNote(Request $request): Response
    {
        $admin = $request->attribute(AuthMiddleware::REQUEST_ADMIN_ATTRIBUTE);
        if (!$admin instanceof AdminUser) {
            return Response::error('UNAUTHENTICATED', 'Authentication is required.', 401);
        }

        $body = $request->jsonBody();
        $id = isset($body['id']) && is_numeric($body['id']) ? (int) $body['id'] : 0;
        $noteText = isset($body['note']) ? trim((string) $body['note']) : '';
        $followUpAt = isset($body['follow_up_at']) ? Sanitizer::cleanSingleLine((string) $body['follow_up_at']) : null;

        $errors = [];
        if ($id <= 0) {
            $errors['id'] = 'A valid enquiry ID is required.';
        }
        if ($noteText === '' || mb_strlen($noteText, 'UTF-8') > 1000) {
            $errors['note'] = 'Note text is required and must be between 1 and 1000 characters.';
        }

        if ($errors !== []) {
            return Response::error('VALIDATION_ERROR', 'Please correct the validation errors.', 422, $errors);
        }

        try {
            $noteId = $this->adminEnquiryRepository->addNote($id, $noteText, $admin->id, $followUpAt);
        } catch (\RuntimeException $e) {
            return Response::error('NOT_FOUND', $e->getMessage(), 404);
        }

        try {
            $this->activityLogRepository->log(
                adminUserId: $admin->id,
                actionType: 'enquiry_note_added',
                entityType: 'enquiry',
                entityId: $id,
                details: ['note_id' => $noteId],
                ipAddress: $request->clientIp(),
                userAgent: $request->header('User-Agent'),
            );
        } catch (\Throwable) {
        }

        return Response::success(
            data: ['note_id' => $noteId, 'enquiry_id' => $id],
            message: 'Internal note added successfully.',
            statusCode: 201
        );
    }

    public function updateAssignment(Request $request): Response
    {
        $admin = $request->attribute(AuthMiddleware::REQUEST_ADMIN_ATTRIBUTE);
        if (!$admin instanceof AdminUser) {
            return Response::error('UNAUTHENTICATED', 'Authentication is required.', 401);
        }

        $body = $request->jsonBody();
        $id = isset($body['id']) && is_numeric($body['id']) ? (int) $body['id'] : 0;
        $assignedAdminId = null;

        if (array_key_exists('assigned_admin_id', $body) && $body['assigned_admin_id'] !== null && $body['assigned_admin_id'] !== '') {
            if (!is_numeric($body['assigned_admin_id'])) {
                return Response::error('VALIDATION_ERROR', 'Invalid assigned admin ID.', 422);
            }
            $assignedAdminId = (int) $body['assigned_admin_id'];
            if (!$this->adminUserRepository->isActiveAdmin($assignedAdminId)) {
                return Response::error('VALIDATION_ERROR', 'Assigned administrator must be an active, valid admin user.', 422);
            }
        }

        if ($id <= 0) {
            return Response::error('VALIDATION_ERROR', 'A valid enquiry ID is required.', 422);
        }

        $assignment = $this->adminEnquiryRepository->updateAssignment($id, $assignedAdminId, $admin->id);
        if (!$assignment['found']) {
            return Response::error('NOT_FOUND', 'Enquiry not found.', 404);
        }

        if (!$assignment['changed']) {
            return Response::success(
                data: [
                    'id' => $id,
                    'assigned_admin_id' => $assignedAdminId,
                    'changed' => false,
                ],
                message: $assignedAdminId === null
                    ? 'Enquiry is already unassigned.'
                    : 'Enquiry is already assigned to this administrator.',
                statusCode: 200
            );
        }

        $actionType = $assignedAdminId !== null ? 'enquiry_assigned' : 'enquiry_unassigned';

        try {
            $this->activityLogRepository->log(
                adminUserId: $admin->id,
                actionType: $actionType,
                entityType: 'enquiry',
                entityId: $id,
                details: ['assigned_admin_id' => $assignedAdminId],
                ipAddress: $request->clientIp(),
                userAgent: $request->header('User-Agent'),
            );

            if ($assignedAdminId !== null) {
                $this->notificationRepository->create(
                    adminUserId: $assignedAdminId,
                    type: 'enquiry_assigned',
                    title: 'Enquiry Assigned',
                    message: sprintf('You have been assigned to enquiry #%d.', $id),
                    entityType: 'enquiry',
                    entityId: $id,
                );
            }
        } catch (\Throwable) {
        }

        return Response::success(
            data: [
                'id' => $id,
                'assigned_admin_id' => $assignedAdminId,
                'changed' => true,
                'old_assigned_admin_id' => $assignment['old_assigned_admin_id'],
            ],
            message: 'Enquiry assignment updated successfully.',
            statusCode: 200
        );
    }

    public function retryMail(Request $request): Response
    {
        $admin = $request->attribute(AuthMiddleware::REQUEST_ADMIN_ATTRIBUTE);
        if (!$admin instanceof AdminUser) {
            return Response::error('UNAUTHENTICATED', 'Authentication is required.', 401);
        }
        if ($this->enquiryRepository === null || $this->mailerService === null) {
            return Response::error('SERVICE_UNAVAILABLE', 'Email retry service is unavailable.', 503);
        }

        $body = $request->jsonBody();
        $id = isset($body['id']) && is_numeric($body['id']) ? (int) $body['id'] : 0;
        if ($id <= 0) {
            return Response::error('VALIDATION_ERROR', 'A valid enquiry ID is required.', 422);
        }

        $enquiry = $this->enquiryRepository->findByIdForMail($id);
        if ($enquiry === null) {
            return Response::error('NOT_FOUND', 'Enquiry not found.', 404);
        }
        if ($this->enquiryRepository->isEmailNotified($id)) {
            return Response::success(
                data: ['id' => $id, 'mail_status' => 'already_notified', 'changed' => false],
                message: 'Email notification has already been sent.',
                statusCode: 200
            );
        }

        $result = $this->mailerService->deliverAndTrackPersistedEnquiry($enquiry, $this->enquiryRepository);
        $status = (string) ($result['status'] ?? 'temporary_failure');

        try {
            $this->activityLogRepository->log(
                adminUserId: $admin->id,
                actionType: 'enquiry_mail_retry',
                entityType: 'enquiry',
                entityId: $id,
                details: ['mail_status' => $status],
                ipAddress: $request->clientIp(),
                userAgent: $request->header('User-Agent'),
            );
        } catch (\Throwable) {
        }

        if ($status === 'sent') {
            return Response::success(
                data: ['id' => $id, 'mail_status' => 'sent', 'changed' => true],
                message: 'Email notification sent successfully.',
                statusCode: 200
            );
        }
        if ($status === 'already_notified') {
            return Response::success(
                data: ['id' => $id, 'mail_status' => 'already_notified', 'changed' => false],
                message: 'Email notification has already been sent.',
                statusCode: 200
            );
        }
        if ($status === 'disabled') {
            return Response::success(
                data: ['id' => $id, 'mail_status' => 'disabled', 'changed' => false],
                message: 'Email delivery is disabled by configuration.',
                statusCode: 200
            );
        }

        return Response::json([
            'success' => false,
            'error' => [
                'code' => 'MAIL_RETRY_FAILED',
                'message' => 'Email retry failed. Review mail configuration and retry later.',
            ],
            'data' => ['id' => $id, 'mail_status' => $status],
        ], 503);
    }

    public function listAssignees(Request $request): Response
    {
        $admin = $request->attribute(AuthMiddleware::REQUEST_ADMIN_ATTRIBUTE);
        if (!$admin instanceof AdminUser) {
            return Response::error('UNAUTHENTICATED', 'Authentication is required.', 401);
        }

        try {
            $assignees = $this->adminUserRepository->listActiveAssignees();
            return Response::success(
                data: ['assignees' => $assignees],
                message: 'Active assignees loaded.',
                statusCode: 200
            );
        } catch (\Throwable $e) {
            return \App\Utils\InternalErrorResponder::respond($e, __METHOD__);
        }
    }
}
