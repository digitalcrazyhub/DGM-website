<?php declare(strict_types=1);

namespace App\Controllers;

use App\Repositories\ActivityLogRepository;
use App\Repositories\CmsNavigationRepository;
use App\Services\CmsNavigationFooterService;
use App\Services\CmsReleaseService;
use App\Services\CmsRevisionService;
use App\Utils\Request;
use App\Utils\Response;
use InvalidArgumentException;
use Throwable;

final class CmsNavigationController
{
    public function __construct(
        private readonly CmsNavigationRepository $navigationRepository,
        private readonly CmsNavigationFooterService $navigationFooterService,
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
            throw new InvalidArgumentException('Unsafe or prohibited URL scheme in navigation item.');
        }
        if (mb_strlen($url, 'UTF-8') > 255) {
            throw new InvalidArgumentException('Navigation item URL must not exceed 255 characters.');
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

    public function listNavigation(Request $request): Response
    {
        try {
            $menus = $this->navigationRepository->listMenus();
            $data = [];
            foreach ($menus as $menu) {
                $menuId = (int) $menu->id;
                $items = $this->navigationRepository->getNavigationItemsForMenu($menuId);
                $itemData = [];
                foreach ($items as $item) {
                    $itemData[] = $item->toArray();
                }
                $data[] = [
                    'menu' => $menu->toArray(),
                    'items' => $itemData,
                ];
            }

            return Response::json(['success' => true, 'data' => ['navigation' => $data]]);
        } catch (Throwable $e) {
            return \App\Utils\InternalErrorResponder::respond($e, __METHOD__);
        }
    }

    public function getNavigationDetail(Request $request): Response
    {
        $id = (int) ($request->query('id') ?? 0);
        if ($id <= 0) {
            return Response::json(['success' => false, 'error' => ['code' => 'INVALID_ID', 'message' => 'Valid menu ID is required.']], 422);
        }

        try {
            $menu = $this->navigationRepository->findMenuById($id);
            if ($menu === null) {
                return Response::json(['success' => false, 'error' => ['code' => 'NOT_FOUND', 'message' => 'Navigation menu not found.']], 404);
            }

            $items = $this->navigationRepository->getNavigationItemsForMenu($id);
            $itemData = [];
            foreach ($items as $item) {
                $itemData[] = $item->toArray();
            }

            return Response::json([
                'success' => true,
                'data' => [
                    'menu' => $menu->toArray(),
                    'items' => $itemData,
                ],
            ]);
        } catch (Throwable $e) {
            return \App\Utils\InternalErrorResponder::respond($e, __METHOD__);
        }
    }

    public function createMenu(Request $request): Response
    {
        $body = $request->jsonBody();
        $name = trim((string) ($body['name'] ?? ''));
        $slug = trim((string) ($body['slug'] ?? ''));

        if ($name === '' || $slug === '' || mb_strlen($name, 'UTF-8') > 60 || mb_strlen($slug, 'UTF-8') > 60) {
            return Response::json(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR', 'message' => 'Menu name and slug (max 60 chars) are required.']], 422);
        }

        try {
            if ($this->navigationRepository->findMenuBySlug($slug) !== null) {
                return Response::json(['success' => false, 'error' => ['code' => 'DUPLICATE_SLUG', 'message' => 'A navigation menu with that slug already exists.']], 409);
            }

            $menuId = $this->navigationRepository->createMenu($name, $slug);
            $this->logAction($request, 'create_menu', 'cms_navigation_menus', $menuId, ['name' => $name]);
            $this->captureRevision($request);

            return Response::json(['success' => true, 'data' => ['menu_id' => $menuId]], 201);
        } catch (Throwable $e) {
            return \App\Utils\InternalErrorResponder::respond($e, __METHOD__);
        }
    }

    public function updateMenu(Request $request): Response
    {
        $body = $request->jsonBody();
        $id = (int) ($body['id'] ?? 0);
        $name = trim((string) ($body['name'] ?? ''));
        $slug = trim((string) ($body['slug'] ?? ''));

        if ($id <= 0 || $name === '' || $slug === '' || mb_strlen($name, 'UTF-8') > 60 || mb_strlen($slug, 'UTF-8') > 60) {
            return Response::json(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR', 'message' => 'Valid menu ID, name, and slug (max 60 chars) are required.']], 422);
        }

        try {
            $slugOwner = $this->navigationRepository->findMenuBySlug($slug);
            if ($slugOwner !== null && $slugOwner->id !== $id) {
                return Response::json(['success' => false, 'error' => ['code' => 'DUPLICATE_SLUG', 'message' => 'A navigation menu with that slug already exists.']], 409);
            }

            $result = $this->navigationRepository->updateMenu($id, $name, $slug);
            if (!$result['found']) {
                return Response::json(['success' => false, 'error' => ['code' => 'NOT_FOUND', 'message' => 'Menu not found.']], 404);
            }

            if ($result['changed']) {
                $this->logAction($request, 'update_menu', 'cms_navigation_menus', $id, ['name' => $name]);
                $this->captureRevision($request);
            }

            return Response::json(['success' => true, 'data' => ['updated' => true, 'changed' => $result['changed']]]);
        } catch (Throwable $e) {
            return \App\Utils\InternalErrorResponder::respond($e, __METHOD__);
        }
    }

    public function createNavigationItem(Request $request): Response
    {
        $body = $request->jsonBody();
        $menuId = (int) ($body['menu_id'] ?? 0);
        $label = trim((string) ($body['label'] ?? ''));
        $url = trim((string) ($body['url'] ?? ''));
        $parentId = isset($body['parent_id']) && $body['parent_id'] !== '' ? (int) $body['parent_id'] : null;

        if ($menuId <= 0 || $label === '' || mb_strlen($label, 'UTF-8') > 80 || $url === '') {
            return Response::json(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR', 'message' => 'Valid menu ID, label (max 80 chars), and URL are required.']], 422);
        }

        try {
            $this->validateUrl($url);
            $displayOrder = $this->normalizeDisplayOrder($body['display_order'] ?? 0);

            if ($this->navigationRepository->findMenuById($menuId) === null) {
                return Response::json(['success' => false, 'error' => ['code' => 'NOT_FOUND', 'message' => 'Navigation menu not found.']], 404);
            }

            $existingItems = $this->navigationRepository->getNavigationItemsForMenu($menuId);
            if ($parentId !== null) {
                $parentFoundInMenu = false;
                foreach ($existingItems as $item) {
                    if ($item->id === $parentId) {
                        $parentFoundInMenu = true;
                        break;
                    }
                }
                if (!$parentFoundInMenu) {
                    throw new InvalidArgumentException('Selected parent navigation item was not found in this menu.');
                }
                $this->navigationFooterService->validateNoCircularNesting(0, $parentId, $existingItems);
            }

            $pageId = isset($body['page_id']) && $body['page_id'] !== '' ? (int) $body['page_id'] : null;
            if ($pageId !== null && !$this->navigationRepository->pageExists($pageId)) {
                throw new InvalidArgumentException('Referenced CMS page does not exist.');
            }

            $itemId = $this->navigationRepository->createNavigationItem([
                'menu_id' => $menuId,
                'parent_id' => $parentId,
                'label' => $label,
                'url' => $url,
                'page_id' => $pageId,
                'display_order' => $displayOrder,
                'is_active' => isset($body['is_active']) ? ((int) $body['is_active'] ? 1 : 0) : 1,
                'target_blank' => !empty($body['target_blank']) ? 1 : 0,
            ]);

            $this->logAction($request, 'create_navigation_item', 'cms_navigation_items', $itemId, ['menu_id' => $menuId, 'label' => $label]);
            $this->captureRevision($request);

            return Response::json(['success' => true, 'data' => ['item_id' => $itemId]], 201);
        } catch (InvalidArgumentException $e) {
            return Response::json(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR', 'message' => $e->getMessage()]], 422);
        } catch (Throwable $e) {
            return \App\Utils\InternalErrorResponder::respond($e, __METHOD__);
        }
    }

    public function updateNavigationItem(Request $request): Response
    {
        $body = $request->jsonBody();
        $id = (int) ($body['id'] ?? 0);
        if ($id <= 0) {
            return Response::json(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR', 'message' => 'Valid navigation item ID is required.']], 422);
        }

        try {
            $existing = $this->navigationRepository->findNavigationItemById($id);
            if ($existing === null) {
                return Response::json(['success' => false, 'error' => ['code' => 'NOT_FOUND', 'message' => 'Navigation item not found.']], 404);
            }

            $label = trim((string) ($body['label'] ?? $existing->label));
            $url = trim((string) ($body['url'] ?? $existing->url));
            if ($label === '' || mb_strlen($label, 'UTF-8') > 80 || $url === '') {
                return Response::json(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR', 'message' => 'Navigation label (max 80 chars) and URL are required.']], 422);
            }
            $this->validateUrl($url);

            $parentId = array_key_exists('parent_id', $body)
                ? ($body['parent_id'] !== '' && $body['parent_id'] !== null ? (int) $body['parent_id'] : null)
                : $existing->parentId;

            $existingItems = $this->navigationRepository->getNavigationItemsForMenu($existing->menuId);
            if ($parentId !== null) {
                $parentFoundInMenu = false;
                foreach ($existingItems as $item) {
                    if ($item->id === $parentId) {
                        $parentFoundInMenu = true;
                        break;
                    }
                }
                if (!$parentFoundInMenu) {
                    throw new InvalidArgumentException('Selected parent navigation item was not found in this menu.');
                }
                $this->navigationFooterService->validateNoCircularNesting($id, $parentId, $existingItems);
            }

            $pageId = array_key_exists('page_id', $body)
                ? ($body['page_id'] !== '' && $body['page_id'] !== null ? (int) $body['page_id'] : null)
                : $existing->pageId;
            if ($pageId !== null && !$this->navigationRepository->pageExists($pageId)) {
                throw new InvalidArgumentException('Referenced CMS page does not exist.');
            }

            $displayOrder = array_key_exists('display_order', $body)
                ? $this->normalizeDisplayOrder($body['display_order'])
                : $existing->displayOrder;

            $isActive = array_key_exists('is_active', $body)
                ? ((int) $body['is_active'] ? 1 : 0)
                : ($existing->isActive ? 1 : 0);
            $targetBlank = array_key_exists('target_blank', $body)
                ? ((int) $body['target_blank'] ? 1 : 0)
                : ($existing->targetBlank ? 1 : 0);

            $result = $this->navigationRepository->updateNavigationItem($id, [
                'parent_id' => $parentId,
                'label' => $label,
                'url' => $url,
                'page_id' => $pageId,
                'display_order' => $displayOrder,
                'is_active' => $isActive,
                'target_blank' => $targetBlank,
            ]);

            if (!$result['found']) {
                return Response::json(['success' => false, 'error' => ['code' => 'NOT_FOUND', 'message' => 'Navigation item not found.']], 404);
            }

            if ($result['changed']) {
                $this->logAction($request, 'update_navigation_item', 'cms_navigation_items', $id, ['label' => $label]);
                $this->captureRevision($request);
            }

            return Response::json(['success' => true, 'data' => ['updated' => true, 'changed' => $result['changed']]]);
        } catch (InvalidArgumentException $e) {
            return Response::json(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR', 'message' => $e->getMessage()]], 422);
        } catch (Throwable $e) {
            return \App\Utils\InternalErrorResponder::respond($e, __METHOD__);
        }
    }

    public function deleteNavigationItem(Request $request): Response
    {
        $body = $request->jsonBody();
        $id = (int) ($body['id'] ?? 0);
        if ($id <= 0) {
            return Response::json(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR', 'message' => 'Valid navigation item ID is required.']], 422);
        }

        try {
            if ($this->navigationRepository->findNavigationItemById($id) === null) {
                return Response::json(['success' => false, 'error' => ['code' => 'NOT_FOUND', 'message' => 'Navigation item not found.']], 404);
            }

            if ($this->navigationRepository->countNavigationItemChildren($id) > 0) {
                return Response::json([
                    'success' => false,
                    'error' => [
                        'code' => 'HAS_CHILDREN',
                        'message' => 'Cannot delete navigation item because it has active child items.',
                    ],
                ], 409);
            }

            $this->navigationRepository->deleteNavigationItem($id);
            $this->logAction($request, 'delete_navigation_item', 'cms_navigation_items', $id);
            $this->captureRevision($request);

            return Response::json(['success' => true, 'data' => ['deleted' => true]]);
        } catch (Throwable $e) {
            return \App\Utils\InternalErrorResponder::respond($e, __METHOD__);
        }
    }

    public function reorderNavigation(Request $request): Response
    {
        $body = $request->jsonBody();
        $menuId = (int) ($body['menu_id'] ?? 0);
        $items = $body['items'] ?? [];

        if ($menuId <= 0 || !is_array($items) || empty($items)) {
            return Response::json(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR', 'message' => 'Valid menu ID and items array are required.']], 422);
        }

        try {
            if ($this->navigationRepository->findMenuById($menuId) === null) {
                return Response::json(['success' => false, 'error' => ['code' => 'NOT_FOUND', 'message' => 'Navigation menu not found.']], 404);
            }

            $normalizedItems = [];
            foreach ($items as $item) {
                if (!is_array($item)) {
                    throw new InvalidArgumentException('Invalid navigation item in reorder list.');
                }
                $itemId = (int) ($item['id'] ?? 0);
                if ($itemId <= 0) {
                    throw new InvalidArgumentException('Invalid navigation item ID in reorder list.');
                }
                $normalizedItems[] = [
                    'id' => $itemId,
                    'display_order' => $this->normalizeDisplayOrder($item['display_order'] ?? 0),
                ];
            }

            $this->navigationRepository->reorderNavigationItems($menuId, $normalizedItems);
            $this->logAction($request, 'reorder_navigation', 'cms_navigation_menus', $menuId, ['items_count' => count($normalizedItems)]);
            $this->captureRevision($request);

            return Response::json(['success' => true, 'data' => ['reordered' => true]]);
        } catch (InvalidArgumentException $e) {
            return Response::json(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR', 'message' => $e->getMessage()]], 422);
        } catch (Throwable $e) {
            return \App\Utils\InternalErrorResponder::respond($e, __METHOD__);
        }
    }
}
