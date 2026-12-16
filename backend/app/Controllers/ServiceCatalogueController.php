<?php declare(strict_types=1);

namespace App\Controllers;

use App\Config\DomainCatalog;
use App\Repositories\ActivityLogRepository;
use App\Repositories\ServiceRepository;
use App\Services\CmsReleaseService;
use App\Utils\Request;
use App\Utils\Response;
use InvalidArgumentException;
use Throwable;

final class ServiceCatalogueController
{
    public function __construct(
        private readonly ServiceRepository $repository,
        private readonly ActivityLogRepository $activityLogRepository,
        private readonly ?CmsReleaseService $releaseService = null,
    ) {
    }

    public function index(Request $request): Response
    {
        try {
            $services = $this->repository->listAll();
            return Response::success(
                data: ['services' => $services],
                message: 'Approved service catalogue retrieved successfully.',
                statusCode: 200
            );
        } catch (Throwable $exception) {
            return \App\Utils\InternalErrorResponder::respond($exception, __METHOD__);
        }
    }

    public function update(Request $request): Response
    {
        $body = $request->jsonBody();
        $id = isset($body['id']) && is_numeric($body['id']) ? (int) $body['id'] : 0;
        $name = trim((string) ($body['name'] ?? ''));
        $displayOrder = isset($body['display_order']) ? filter_var($body['display_order'], FILTER_VALIDATE_INT) : false;
        $isActive = array_key_exists('is_active', $body) ? $body['is_active'] : null;

        if ($id <= 0) {
            return Response::error('VALIDATION_ERROR', 'A valid service ID is required.', 422);
        }
        if ($name === '' || mb_strlen($name, 'UTF-8') > 100) {
            return Response::error('VALIDATION_ERROR', 'Service name is required and must be 100 characters or fewer.', 422);
        }
        if ($displayOrder === false || (int) $displayOrder < 1 || (int) $displayOrder > 9) {
            return Response::error('VALIDATION_ERROR', 'Display order must be an integer from 1 to 9.', 422);
        }
        if (!in_array($isActive, [true, false, 0, 1, '0', '1'], true)) {
            return Response::error('VALIDATION_ERROR', 'is_active must be a boolean value.', 422);
        }

        try {
            $existing = $this->repository->findById($id);
            if ($existing === null) {
                return Response::error('NOT_FOUND', 'Service not found.', 404);
            }
            if (!isset(DomainCatalog::APPROVED_SERVICES[$existing['slug']])) {
                throw new InvalidArgumentException('Only approved service catalogue rows may be edited.');
            }
            if (!in_array($name, DomainCatalog::APPROVED_SERVICES, true) || $name !== DomainCatalog::APPROVED_SERVICES[$existing['slug']]) {
                throw new InvalidArgumentException('Service name must remain identical to the approved catalogue name.');
            }

            $active = in_array($isActive, [true, 1, '1'], true);
            $success = $this->repository->update($id, $name, (int) $displayOrder, $active);
            if (!$success) {
                return Response::error('NOT_FOUND', 'Service not found.', 404);
            }

            $adminId = $request->attribute('admin_id');
            if (is_int($adminId)) {
                try {
                    $this->activityLogRepository->log(
                        adminUserId: $adminId,
                        actionType: 'service_catalogue_updated',
                        entityType: 'services',
                        entityId: $id,
                        details: [
                            'slug' => $existing['slug'],
                            'display_order' => (int) $displayOrder,
                            'is_active' => $active,
                        ],
                        ipAddress: $request->clientIp()
                    );
                } catch (Throwable) {
                }
            }

            $releaseSync = $this->releaseService?->syncIfDeployed();
            $updated = $this->repository->findById($id);
            $responseData = ['service' => $updated];
            if ($releaseSync !== null) {
                $responseData['release_sync'] = $releaseSync;
            }
            return Response::success(
                data: $responseData,
                message: 'Approved service catalogue updated successfully.',
                statusCode: 200
            );
        } catch (InvalidArgumentException $exception) {
            return Response::error('VALIDATION_ERROR', $exception->getMessage(), 422);
        } catch (Throwable $exception) {
            return \App\Utils\InternalErrorResponder::respond($exception, __METHOD__);
        }
    }
}
