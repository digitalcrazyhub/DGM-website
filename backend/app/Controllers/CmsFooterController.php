<?php declare(strict_types=1);

namespace App\Controllers;

use App\Repositories\ActivityLogRepository;
use App\Repositories\CmsNavigationRepository;
use App\Services\CmsReleaseService;
use App\Services\SharedPartialRenderer;
use App\Services\CmsRevisionService;
use App\Utils\Request;
use App\Utils\Response;
use InvalidArgumentException;
use Throwable;

final class CmsFooterController
{
    public function __construct(
        private readonly CmsNavigationRepository $navigationRepository,
        private readonly ?ActivityLogRepository $activityLogRepository = null,
        private readonly ?CmsRevisionService $revisionService = null,
        private readonly ?CmsReleaseService $releaseService = null,
    ) {
    }

    private function captureRevision(Request $request): void
    {
        $adminId = $request->attribute('admin_id');
        if ($this->revisionService !== null && is_int($adminId)) {
            $this->revisionService->captureGlobalState($adminId, 'draft');
        }
        $this->releaseService?->syncIfDeployed();
    }

    private function validateUrl(string $url): void
    {
        $lower = mb_strtolower(trim($url));
        if (str_starts_with($lower, 'javascript:') || str_starts_with($lower, 'data:') || str_starts_with($lower, 'vbscript:')) {
            throw new InvalidArgumentException('Unsafe or prohibited URL scheme in footer link.');
        }
        if (mb_strlen($url, 'UTF-8') > 255) {
            throw new InvalidArgumentException('Footer link URL must not exceed 255 characters.');
        }
    }

    private function normalizeDisplayOrder(mixed $value): int
    {
        if ($value === null || $value === '') {
            return 0;
        }
        if (filter_var($value, FILTER_VALIDATE_INT) === false) {
            throw new InvalidArgumentException('Display order must be an integer between 0 and 255.');
        }
        $order = (int) $value;
        if ($order < 0 || $order > 255) {
            throw new InvalidArgumentException('Display order must be an integer between 0 and 255.');
        }
        return $order;
    }

    /**
     * @param array<string, mixed> $details
     */
    private function logAction(Request $request, string $action, string $entity, int $entityId, array $details = []): void
    {
        if ($this->activityLogRepository === null) {
            return;
        }
        $adminId = $request->attribute('admin_id');
        if (is_int($adminId)) {
            $this->activityLogRepository->log($adminId, $action, $entity, $entityId, $details, $request->clientIp());
        }
    }

    public function listFooter(Request $request): Response
    {
        try {
            $structure = $this->navigationRepository->getFooterStructure();
            $data = [];
            foreach ($structure as $group) {
                $col = $group['column']->toArray();
                $links = [];
                foreach ($group['links'] as $link) {
                    $links[] = $link->toArray();
                }
                $data[] = [
                    'column' => $col,
                    'links' => $links,
                ];
            }
            $maxColumns = SharedPartialRenderer::MAX_FOOTER_DYNAMIC_COLUMNS;
            $columnCount = count($data);

            return Response::json([
                'success' => true,
                'data' => [
                    'footer' => $data,
                    'max_columns' => $maxColumns,
                    'column_count' => $columnCount,
                    'remaining_columns' => max(0, $maxColumns - $columnCount),
                    'limit_reached' => $columnCount >= $maxColumns,
                ],
            ]);
        } catch (Throwable $e) {
            return \App\Utils\InternalErrorResponder::respond($e, __METHOD__);
        }
    }

    public function createFooterColumn(Request $request): Response
    {
        $body = $request->jsonBody();
        $title = trim((string) ($body['title'] ?? ''));
        if ($title === '' || mb_strlen($title, 'UTF-8') > 80) {
            return Response::json(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR', 'message' => 'Column title is required and must be 80 characters or fewer.']], 422);
        }

        try {
            $displayOrder = $this->normalizeDisplayOrder($body['display_order'] ?? 0);
            $maxColumns = SharedPartialRenderer::MAX_FOOTER_DYNAMIC_COLUMNS;
            $columnId = $this->navigationRepository->createFooterColumn($title, $displayOrder, $maxColumns);
            $this->logAction($request, 'create_footer_column', 'cms_footer_columns', $columnId, ['title' => $title]);
            $this->captureRevision($request);

            return Response::json([
                'success' => true,
                'data' => [
                    'column_id' => $columnId,
                    'max_columns' => $maxColumns,
                ],
            ], 201);
        } catch (InvalidArgumentException $e) {
            return Response::json(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR', 'message' => $e->getMessage()]], 422);
        } catch (Throwable $e) {
            return \App\Utils\InternalErrorResponder::respond($e, __METHOD__);
        }
    }

    public function updateFooterColumn(Request $request): Response
    {
        $body = $request->jsonBody();
        $id = (int) ($body['id'] ?? 0);
        $title = trim((string) ($body['title'] ?? ''));
        if ($id <= 0 || $title === '' || mb_strlen($title, 'UTF-8') > 80) {
            return Response::json(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR', 'message' => 'Valid column ID and title (max 80 chars) are required.']], 422);
        }

        try {
            $displayOrder = $this->normalizeDisplayOrder($body['display_order'] ?? 0);
            $result = $this->navigationRepository->updateFooterColumn($id, $title, $displayOrder);

            if (!$result['found']) {
                return Response::json(['success' => false, 'error' => ['code' => 'NOT_FOUND', 'message' => 'Footer column not found.']], 404);
            }

            if ($result['changed']) {
                $this->logAction($request, 'update_footer_column', 'cms_footer_columns', $id, ['title' => $title]);
                $this->captureRevision($request);
            }

            return Response::json(['success' => true, 'data' => ['updated' => true, 'changed' => $result['changed']]]);
        } catch (InvalidArgumentException $e) {
            return Response::json(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR', 'message' => $e->getMessage()]], 422);
        } catch (Throwable $e) {
            return \App\Utils\InternalErrorResponder::respond($e, __METHOD__);
        }
    }

    public function deleteFooterColumn(Request $request): Response
    {
        $body = $request->jsonBody();
        $id = (int) ($body['id'] ?? 0);
        if ($id <= 0) {
            return Response::json(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR', 'message' => 'Valid column ID is required.']], 422);
        }

        try {
            if ($this->navigationRepository->findFooterColumnById($id) === null) {
                return Response::json(['success' => false, 'error' => ['code' => 'NOT_FOUND', 'message' => 'Footer column not found.']], 404);
            }

            if ($this->navigationRepository->countFooterLinksInColumn($id) > 0) {
                return Response::json([
                    'success' => false,
                    'error' => [
                        'code' => 'HAS_LINKS',
                        'message' => 'Cannot delete footer column because it contains dependent footer links.',
                    ],
                ], 409);
            }

            $this->navigationRepository->deleteFooterColumn($id);
            $this->logAction($request, 'delete_footer_column', 'cms_footer_columns', $id);
            $this->captureRevision($request);

            return Response::json(['success' => true, 'data' => ['deleted' => true]]);
        } catch (Throwable $e) {
            return \App\Utils\InternalErrorResponder::respond($e, __METHOD__);
        }
    }

    public function createFooterLink(Request $request): Response
    {
        $body = $request->jsonBody();
        $columnId = (int) ($body['column_id'] ?? 0);
        $label = trim((string) ($body['label'] ?? ''));
        $url = trim((string) ($body['url'] ?? ''));

        if ($columnId <= 0 || $label === '' || mb_strlen($label, 'UTF-8') > 80 || $url === '') {
            return Response::json(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR', 'message' => 'Valid column ID, label (max 80 chars), and URL are required.']], 422);
        }

        try {
            $this->validateUrl($url);
            $displayOrder = $this->normalizeDisplayOrder($body['display_order'] ?? 0);

            if ($this->navigationRepository->findFooterColumnById($columnId) === null) {
                return Response::json(['success' => false, 'error' => ['code' => 'NOT_FOUND', 'message' => 'Target footer column not found.']], 404);
            }

            $linkId = $this->navigationRepository->createFooterLink($columnId, $label, $url, $displayOrder);
            $this->logAction($request, 'create_footer_link', 'cms_footer_links', $linkId, ['column_id' => $columnId, 'label' => $label]);
            $this->captureRevision($request);

            return Response::json(['success' => true, 'data' => ['link_id' => $linkId]], 201);
        } catch (InvalidArgumentException $e) {
            return Response::json(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR', 'message' => $e->getMessage()]], 422);
        } catch (Throwable $e) {
            return \App\Utils\InternalErrorResponder::respond($e, __METHOD__);
        }
    }

    public function updateFooterLink(Request $request): Response
    {
        $body = $request->jsonBody();
        $id = (int) ($body['id'] ?? 0);
        $label = trim((string) ($body['label'] ?? ''));
        $url = trim((string) ($body['url'] ?? ''));

        if ($id <= 0 || $label === '' || mb_strlen($label, 'UTF-8') > 80 || $url === '') {
            return Response::json(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR', 'message' => 'Valid link ID, label (max 80 chars), and URL are required.']], 422);
        }

        try {
            $this->validateUrl($url);
            $displayOrder = $this->normalizeDisplayOrder($body['display_order'] ?? 0);

            $result = $this->navigationRepository->updateFooterLink($id, $label, $url, $displayOrder);
            if (!$result['found']) {
                return Response::json(['success' => false, 'error' => ['code' => 'NOT_FOUND', 'message' => 'Footer link not found.']], 404);
            }

            if ($result['changed']) {
                $this->logAction($request, 'update_footer_link', 'cms_footer_links', $id, ['label' => $label]);
                $this->captureRevision($request);
            }

            return Response::json(['success' => true, 'data' => ['updated' => true, 'changed' => $result['changed']]]);
        } catch (InvalidArgumentException $e) {
            return Response::json(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR', 'message' => $e->getMessage()]], 422);
        } catch (Throwable $e) {
            return \App\Utils\InternalErrorResponder::respond($e, __METHOD__);
        }
    }

    public function deleteFooterLink(Request $request): Response
    {
        $body = $request->jsonBody();
        $id = (int) ($body['id'] ?? 0);
        if ($id <= 0) {
            return Response::json(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR', 'message' => 'Valid link ID is required.']], 422);
        }

        try {
            $deleted = $this->navigationRepository->deleteFooterLink($id);
            if (!$deleted) {
                return Response::json(['success' => false, 'error' => ['code' => 'NOT_FOUND', 'message' => 'Footer link not found.']], 404);
            }

            $this->logAction($request, 'delete_footer_link', 'cms_footer_links', $id);
            $this->captureRevision($request);

            return Response::json(['success' => true, 'data' => ['deleted' => true]]);
        } catch (Throwable $e) {
            return \App\Utils\InternalErrorResponder::respond($e, __METHOD__);
        }
    }

    public function reorderFooter(Request $request): Response
    {
        $body = $request->jsonBody();
        $columns = $body['columns'] ?? [];

        if (!is_array($columns) || empty($columns)) {
            return Response::json(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR', 'message' => 'Columns reorder payload is required.']], 422);
        }

        try {
            $normalizedColumns = [];
            $seenColumnIds = [];
            foreach ($columns as $col) {
                if (!is_array($col)) {
                    throw new InvalidArgumentException('Invalid footer column entry.');
                }
                $colId = (int) ($col['id'] ?? 0);
                if ($colId <= 0) {
                    throw new InvalidArgumentException('Invalid footer column ID.');
                }
                if (isset($seenColumnIds[$colId])) {
                    throw new InvalidArgumentException("Duplicate footer column ID {$colId} in reorder payload.");
                }
                $seenColumnIds[$colId] = true;
                $colOrder = $this->normalizeDisplayOrder($col['display_order'] ?? 0);

                $normalizedLinks = [];
                $links = $col['links'] ?? [];
                if (!is_array($links)) {
                    throw new InvalidArgumentException('Footer column links must be an array.');
                }
                foreach ($links as $link) {
                    if (!is_array($link)) {
                        throw new InvalidArgumentException('Invalid footer link entry.');
                    }
                    $linkId = (int) ($link['id'] ?? 0);
                    if ($linkId <= 0) {
                        throw new InvalidArgumentException('Invalid footer link ID.');
                    }
                    $normalizedLinks[] = [
                        'id' => $linkId,
                        'display_order' => $this->normalizeDisplayOrder($link['display_order'] ?? 0),
                    ];
                }

                $normalizedColumns[] = [
                    'id' => $colId,
                    'display_order' => $colOrder,
                    'links' => $normalizedLinks,
                ];
            }

            $this->navigationRepository->reorderFooter($normalizedColumns);
            $this->logAction($request, 'reorder_footer', 'cms_footer_columns', 0, ['columns_count' => count($normalizedColumns)]);
            $this->captureRevision($request);

            return Response::json(['success' => true, 'data' => ['reordered' => true]]);
        } catch (InvalidArgumentException $e) {
            return Response::json(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR', 'message' => $e->getMessage()]], 422);
        } catch (Throwable $e) {
            return \App\Utils\InternalErrorResponder::respond($e, __METHOD__);
        }
    }
}
