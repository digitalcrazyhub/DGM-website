<?php declare(strict_types=1);

namespace App\Controllers;

use App\Repositories\CmsSectionRepository;
use App\Repositories\CmsPageRepository;
use App\Repositories\ActivityLogRepository;
use App\Config\DatabaseConfig;
use App\Services\CmsContentValidator;
use App\Services\CmsReleaseService;
use App\Services\CmsRevisionService;
use App\Utils\Request;
use App\Utils\Response;
use App\Utils\TransactionRunner;
use InvalidArgumentException;
use Throwable;

final class CmsSectionController
{
    public function __construct(
        private readonly CmsSectionRepository $sectionRepository,
        private readonly CmsPageRepository $pageRepository,
        private readonly ActivityLogRepository $activityLogRepository,
        private readonly DatabaseConfig $databaseConfig,
        private readonly ?CmsRevisionService $revisionService = null,
        private readonly ?CmsReleaseService $releaseService = null,
    ) {
    }

    public function listSections(Request $request): Response
    {
        $pageId = (int) ($request->query('page_id') ?? 0);
        if ($pageId <= 0) {
            return Response::json(['success' => false, 'error' => ['code' => 'INVALID_PAGE_ID', 'message' => 'Valid page ID is required.']], 422);
        }

        try {
            $sections = $this->sectionRepository->listByPageId($pageId);
            $data = [];
            foreach ($sections as $section) {
                $data[] = $section->toArray();
            }
            return Response::json(['success' => true, 'data' => ['sections' => $data]]);
        } catch (Throwable $e) {
            return \App\Utils\InternalErrorResponder::respond($e, __METHOD__);
        }
    }

    public function createSection(Request $request): Response
    {
        $body = $request->jsonBody();
        $pageId = (int) ($body['page_id'] ?? 0);
        $sectionType = (string) ($body['section_type'] ?? '');
        $content = $body['content_json'] ?? [];

        if ($pageId <= 0 || $sectionType === '') {
            return Response::json(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR', 'message' => 'Page ID and section type are required.']], 422);
        }

        try {
            if ($this->pageRepository->findById($pageId) === null) {
                return Response::json(['success' => false, 'error' => ['code' => 'NOT_FOUND', 'message' => 'Page not found.']], 404);
            }
            $this->validateSortOrder($body['sort_order'] ?? 0);
            if (!is_array($content) && !is_string($content)) {
                throw new InvalidArgumentException('Section content_json must be an object or JSON string.');
            }
            $background = $body['background_variant'] ?? 'default';
            if (!is_string($background) || !\App\Services\CmsComponentRegistry::isAllowedBackground($sectionType, $background)) {
                throw new InvalidArgumentException('Section background_variant is not allowed for its component type.');
            }
            if (isset($body['is_enabled']) && !in_array($body['is_enabled'], [true, false, 0, 1, '0', '1'], true)) {
                throw new InvalidArgumentException('Section is_enabled must be a boolean value.');
            }
            CmsContentValidator::validate($sectionType, $content);
            $body['page_id'] = $pageId;
            $body['section_type'] = $sectionType;
            $body['content_json'] = $content;
            $body['sort_order'] = (int) ($body['sort_order'] ?? 0);
            $body['is_enabled'] = (int) ($body['is_enabled'] ?? 1);
            $body['background_variant'] = (string) ($body['background_variant'] ?? 'default');
            $adminId = $request->attribute('admin_id');
            $sectionId = TransactionRunner::run($this->databaseConfig, function () use ($body, $adminId, $pageId, $sectionType): int {
                $createdId = $this->sectionRepository->create($body);
                if (is_int($adminId)) {
                    $this->activityLogRepository->log($adminId, 'cms_section_created', 'cms_sections', $createdId, ['page_id' => $pageId, 'section_type' => $sectionType]);
                }
                return $createdId;
            });
            $section = $this->sectionRepository->findById($sectionId);
            if ($this->revisionService !== null && is_int($adminId)) {
                $this->revisionService->createSnapshotIfChanged($pageId, $adminId, 'draft');
            }
            $this->releaseService?->syncIfDeployed();

            return Response::json([
                'success' => true,
                'data' => ['section' => $section?->toArray()],
            ], 201);
        } catch (InvalidArgumentException $e) {
            return Response::json(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR', 'message' => $e->getMessage()]], 422);
        } catch (Throwable $e) {
            return \App\Utils\InternalErrorResponder::respond($e, __METHOD__);
        }
    }

    public function updateSection(Request $request): Response
    {
        $body = $request->jsonBody();
        $id = (int) ($body['id'] ?? 0);
        if ($id <= 0) {
            return Response::json(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR', 'message' => 'Valid section ID is required.']], 422);
        }

        try {
            $existing = $this->sectionRepository->findById($id);
            if ($existing === null) {
                return Response::json(['success' => false, 'error' => ['code' => 'NOT_FOUND', 'message' => 'Section not found.']], 404);
            }
            $merged = array_merge($existing->toArray(), $body);
            $sectionType = (string) ($merged['section_type'] ?? '');
            $content = $merged['content_json'] ?? [];
            $this->validateSortOrder($merged['sort_order'] ?? 0);
            if (!is_array($content) && !is_string($content)) {
                throw new InvalidArgumentException('Section content_json must be an object or JSON string.');
            }
            if (!is_string($merged['background_variant']) || !\App\Services\CmsComponentRegistry::isAllowedBackground($sectionType, $merged['background_variant'])) {
                throw new InvalidArgumentException('Section background_variant is not allowed for its component type.');
            }
            if (isset($merged['is_enabled']) && !in_array($merged['is_enabled'], [true, false, 0, 1, '0', '1'], true)) {
                throw new InvalidArgumentException('Section is_enabled must be a boolean value.');
            }
            CmsContentValidator::validate($sectionType, $content);
            $adminId = $request->attribute('admin_id');
            $success = TransactionRunner::run($this->databaseConfig, function () use ($id, $merged, $existing, $adminId, $sectionType): bool {
                $updated = $this->sectionRepository->update($id, $merged);
                if ($updated && is_int($adminId)) {
                    $this->activityLogRepository->log($adminId, 'cms_section_updated', 'cms_sections', $id, ['page_id' => $existing->pageId, 'section_type' => $sectionType]);
                }
                return $updated;
            });
            if (!$success) {
                return Response::json(['success' => false, 'error' => ['code' => 'NOT_FOUND', 'message' => 'Section not found.']], 404);
            }

            $section = $this->sectionRepository->findById($id);
            if ($this->revisionService !== null && is_int($adminId)) {
                $this->revisionService->createSnapshotIfChanged($existing->pageId, $adminId, 'draft');
            }
            $this->releaseService?->syncIfDeployed();
            return Response::json([
                'success' => true,
                'data' => ['section' => $section?->toArray()],
            ]);
        } catch (InvalidArgumentException $e) {
            return Response::json(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR', 'message' => $e->getMessage()]], 422);
        } catch (Throwable $e) {
            return \App\Utils\InternalErrorResponder::respond($e, __METHOD__);
        }
    }

    public function deleteSection(Request $request): Response
    {
        $body = $request->jsonBody();
        $id = (int) ($body['id'] ?? 0);
        if ($id <= 0) {
            return Response::json(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR', 'message' => 'Valid section ID is required.']], 422);
        }

        try {
            $existing = $this->sectionRepository->findById($id);
            if ($existing === null) {
                return Response::json(['success' => false, 'error' => ['code' => 'NOT_FOUND', 'message' => 'Section not found.']], 404);
            }
            $adminId = $request->attribute('admin_id');
            $success = TransactionRunner::run($this->databaseConfig, function () use ($id, $existing, $adminId): bool {
                $deleted = $this->sectionRepository->delete($id);
                if ($deleted && is_int($adminId)) {
                    $this->activityLogRepository->log($adminId, 'cms_section_deleted', 'cms_sections', $id, ['page_id' => $existing->pageId]);
                }
                return $deleted;
            });
            if (!$success) {
                return Response::json(['success' => false, 'error' => ['code' => 'NOT_FOUND', 'message' => 'Section not found.']], 404);
            }
            if ($this->revisionService !== null && is_int($adminId)) {
                $this->revisionService->createSnapshotIfChanged($existing->pageId, $adminId, 'draft');
            }
            $this->releaseService?->syncIfDeployed();
            return Response::json(['success' => true, 'data' => ['deleted' => true]]);
        } catch (Throwable $e) {
            return \App\Utils\InternalErrorResponder::respond($e, __METHOD__);
        }
    }

    public function listComponentRegistry(Request $request): Response
    {
        $components = [];
        foreach (\App\Services\CmsComponentRegistry::getAllTypes() as $type) {
            $def = \App\Services\CmsComponentRegistry::getDefinition($type);
            if ($def !== null) {
                $components[$type] = $def;
            }
        }

        return Response::json([
            'success' => true,
            'data' => [
                'components' => $components,
                'inner_banner_options' => [
                    'focal_position' => \App\Services\CmsInnerBannerService::ALLOWED_FOCAL_POSITIONS,
                    'overlay_strength' => \App\Services\CmsInnerBannerService::ALLOWED_OVERLAY_STRENGTHS,
                    'height' => \App\Services\CmsInnerBannerService::ALLOWED_HEIGHTS,
                    'alignment' => \App\Services\CmsInnerBannerService::ALLOWED_ALIGNMENTS,
                ],
                'hero_carousel_options' => [
                    'focal_position' => CmsHeroCarouselController::ALLOWED_FOCAL_POSITIONS,
                    'transition_effect' => ['slide', 'wipe', 'fade'],
                ],
            ],
        ]);
    }

    public function reorderSections(Request $request): Response
    {
        $body = $request->jsonBody();
        $pageId = (int) ($body['page_id'] ?? 0);
        $items = $body['items'] ?? null;

        if ($pageId <= 0 || !is_array($items) || $items === []) {
            return Response::json(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR', 'message' => 'Valid page_id and non-empty items array are required.']], 422);
        }

        try {
            if ($this->pageRepository->findById($pageId) === null) {
                return Response::json(['success' => false, 'error' => ['code' => 'NOT_FOUND', 'message' => 'Page not found.']], 404);
            }

            $existing = $this->sectionRepository->listByPageId($pageId);
            $existingIds = [];
            foreach ($existing as $sec) {
                if ($sec->id !== null) {
                    $existingIds[$sec->id] = true;
                }
            }

            $normalized = [];
            foreach ($items as $item) {
                if (!is_array($item)) {
                    throw new InvalidArgumentException('Each reorder entry must be an object.');
                }
                $sectionId = (int) ($item['id'] ?? 0);
                if ($sectionId <= 0 || !isset($existingIds[$sectionId])) {
                    throw new InvalidArgumentException("Section ID {$sectionId} does not belong to page {$pageId}.");
                }
                $this->validateSortOrder($item['sort_order'] ?? 0);
                $normalized[] = [
                    'id' => $sectionId,
                    'sort_order' => (int) ($item['sort_order'] ?? 0),
                ];
            }

            $adminId = $request->attribute('admin_id');
            TransactionRunner::run($this->databaseConfig, function () use ($pageId, $normalized, $adminId): void {
                $this->sectionRepository->reorderForPage($pageId, $normalized);
                if (is_int($adminId)) {
                    $this->activityLogRepository->log($adminId, 'cms_sections_reordered', 'cms_pages', $pageId, ['count' => count($normalized)]);
                }
            });

            $reordered = array_map(static fn ($s): array => $s->toArray(), $this->sectionRepository->listByPageId($pageId));
            if ($this->revisionService !== null && is_int($adminId)) {
                $this->revisionService->createSnapshotIfChanged($pageId, $adminId, 'draft');
            }
            $this->releaseService?->syncIfDeployed();
            return Response::json([
                'success' => true,
                'data' => ['sections' => $reordered],
            ]);
        } catch (InvalidArgumentException $e) {
            return Response::json(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR', 'message' => $e->getMessage()]], 422);
        } catch (Throwable $e) {
            return \App\Utils\InternalErrorResponder::respond($e, __METHOD__);
        }
    }

    private function validateSortOrder(mixed $value): void
    {
        if (filter_var($value, FILTER_VALIDATE_INT) === false || (int) $value < 0 || (int) $value > 255) {
            throw new InvalidArgumentException('Section sort_order must be an integer from 0 to 255.');
        }
    }
}
