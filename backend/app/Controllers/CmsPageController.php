<?php declare(strict_types=1);

namespace App\Controllers;

use App\Repositories\ActivityLogRepository;
use App\Repositories\CmsMediaRepository;
use App\Repositories\CmsNavigationRepository;
use App\Repositories\CmsPageRepository;
use App\Repositories\CmsSectionRepository;
use App\Repositories\CmsSettingsRepository;
use App\Services\CmsPageService;
use App\Services\CmsPublishingPreviewService;
use App\Services\CmsRevisionService;
use App\Services\CmsReleaseService;
use App\Utils\Request;
use App\Utils\Response;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

final class CmsPageController
{
    public function __construct(
        private readonly CmsPageRepository $pageRepository,
        private readonly CmsSectionRepository $sectionRepository,
        private readonly CmsPageService $pageService,
        private readonly ?CmsRevisionService $revisionService = null,
        private readonly ?ActivityLogRepository $activityLogRepository = null,
        private readonly ?CmsNavigationRepository $navigationRepository = null,
        private readonly ?CmsMediaRepository $mediaRepository = null,
        private readonly ?CmsSettingsRepository $settingsRepository = null,
        private readonly ?CmsReleaseService $releaseService = null,
    ) {
    }

    public function listPages(Request $request): Response
    {
        try {
            $pages = $this->pageRepository->listAll();
            $data = [];
            foreach ($pages as $page) {
                $data[] = $page->toArray();
            }
            return Response::json(['success' => true, 'data' => ['pages' => $data]]);
        } catch (Throwable $exception) {
            return \App\Utils\InternalErrorResponder::respond($exception, __METHOD__);
        }
    }

    public function getPage(Request $request): Response
    {
        $id = (int) ($request->query('id') ?? 0);
        if ($id <= 0) {
            return Response::json(['success' => false, 'error' => ['code' => 'INVALID_ID', 'message' => 'Valid page ID is required.']], 422);
        }

        try {
            $page = $this->pageRepository->findById($id);
            if ($page === null) {
                return Response::json(['success' => false, 'error' => ['code' => 'NOT_FOUND', 'message' => 'Page not found.']], 404);
            }

            $sections = $this->sectionRepository->listByPageId($id);
            $sectionData = [];
            foreach ($sections as $section) {
                $sectionData[] = $section->toArray();
            }

            return Response::json([
                'success' => true,
                'data' => [
                    'page' => $page->toArray(),
                    'sections' => $sectionData,
                ],
            ]);
        } catch (Throwable $e) {
            return \App\Utils\InternalErrorResponder::respond($e, __METHOD__);
        }
    }

    public function createPage(Request $request): Response
    {
        $body = $request->jsonBody();
        $adminId = $request->attribute('admin_id');
        if (!is_int($adminId)) {
            return Response::json(['success' => false, 'error' => ['code' => 'UNAUTHORIZED', 'message' => 'Admin context required.']], 401);
        }

        if (!is_string($body['title'] ?? null) || !is_string($body['slug'] ?? null)) {
            return Response::json(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR', 'message' => 'Title and slug must be strings.']], 422);
        }
        $title = trim($body['title']);
        $slug = trim($body['slug']);
        if ($title === '' || $slug === '') {
            return Response::json(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR', 'message' => 'Title and slug are required.']], 422);
        }

        try {
            $sections = $body['sections'] ?? [];
            if (!is_array($sections)) {
                throw new InvalidArgumentException('Sections must be an array.');
            }
            $pageId = $this->pageService->createPageWithSections($body, $sections, $adminId);
            $releaseSync = (($body['status'] ?? 'draft') === 'published')
                ? $this->releaseService?->syncIfDeployed()
                : null;

            $page = $this->pageRepository->findById($pageId);
            $responseData = ['page' => $page?->toArray()];
            if ($releaseSync !== null) {
                $responseData['release_sync'] = $releaseSync;
            }
            return Response::json([
                'success' => true,
                'data' => $responseData,
            ], 201);
        } catch (InvalidArgumentException $e) {
            return Response::json(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR', 'message' => $e->getMessage()]], 422);
        } catch (Throwable $e) {
            return \App\Utils\InternalErrorResponder::respond($e, __METHOD__);
        }
    }

    public function deletePage(Request $request): Response
    {
        $body = $request->jsonBody();
        $pageId = (int) ($body['id'] ?? 0);
        $adminId = $request->attribute('admin_id');
        if ($pageId <= 0 || !is_int($adminId)) {
            return Response::json([
                'success' => false,
                'error' => ['code' => 'VALIDATION_ERROR', 'message' => 'Valid page ID and admin context are required.'],
            ], 422);
        }
        if ($this->releaseService === null) {
            return Response::error('SERVICE_UNAVAILABLE', 'CMS release service is unavailable.', 503);
        }
        try {
            $page = $this->pageRepository->findById($pageId);
            if ($page === null) {
                return Response::json([
                    'success' => false,
                    'error' => ['code' => 'NOT_FOUND', 'message' => 'Page not found.'],
                ], 404);
            }
            if (in_array($page->slug, CmsPageService::CORE_PUBLIC_SLUGS, true)) {
                return Response::json([
                    'success' => false,
                    'error' => ['code' => 'PROTECTED_PAGE', 'message' => 'Core public pages cannot be deleted.'],
                ], 409);
            }
            $release = $this->releaseService->deleteAndRelease($pageId, $adminId);
            return Response::json([
                'success' => true,
                'data' => ['release' => $release],
            ]);
        } catch (\InvalidArgumentException $exception) {
            return Response::json([
                'success' => false,
                'error' => ['code' => 'VALIDATION_ERROR', 'message' => $exception->getMessage()],
            ], 422);
        } catch (RuntimeException $exception) {
            return Response::json([
                'success' => false,
                'error' => ['code' => 'DELETE_FAILED', 'message' => $exception->getMessage()],
            ], 500);
        } catch (Throwable $exception) {
            return \App\Utils\InternalErrorResponder::respond($exception, __METHOD__);
        }
    }

    public function updatePage(Request $request): Response
    {
        $body = $request->jsonBody();
        $id = (int) ($body['id'] ?? 0);
        $adminId = $request->attribute('admin_id');
        if ($id <= 0 || !is_int($adminId)) {
            return Response::json(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR', 'message' => 'Valid page ID and admin context are required.']], 422);
        }

        try {
            $hasSections = array_key_exists('sections', $body);
            $sections = $hasSections ? $body['sections'] : null;
            if ($hasSections && !is_array($sections)) {
                throw new InvalidArgumentException('Sections must be an array.');
            }
            $success = $this->pageService->updatePageSections($id, $body, $sections, $adminId);
            if (!$success) {
                return Response::json(['success' => false, 'error' => ['code' => 'NOT_FOUND', 'message' => 'Page update failed or not found.']], 404);
            }

            $releaseSync = $this->releaseService?->syncIfDeployed();
            $page = $this->pageRepository->findById($id);
            $responseData = ['page' => $page?->toArray()];
            if ($releaseSync !== null) {
                $responseData['release_sync'] = $releaseSync;
            }

            return Response::json([
                'success' => true,
                'data' => $responseData,
            ]);
        } catch (InvalidArgumentException $e) {
            return Response::json(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR', 'message' => $e->getMessage()]], 422);
        } catch (RuntimeException $e) {
            return Response::json(['success' => false, 'error' => ['code' => 'PUBLISH_FAILED', 'message' => $e->getMessage()]], 500);
        } catch (Throwable $e) {
            return \App\Utils\InternalErrorResponder::respond($e, __METHOD__);
        }
    }

    public function listTemplates(Request $request): Response
    {
        return Response::json([
            'success' => true,
            'data' => [
                'templates' => ['default', 'service', 'legal', 'error', 'debug'],
            ],
        ]);
    }

    public function duplicatePage(Request $request): Response
    {
        $body = $request->jsonBody();
        $sourceId = (int) ($body['id'] ?? 0);
        $adminId = $request->attribute('admin_id');
        if ($sourceId <= 0 || !is_int($adminId)) {
            return Response::json(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR', 'message' => 'Valid source page ID and admin context are required.']], 422);
        }

        try {
            $source = $this->pageRepository->findById($sourceId);
            if ($source === null) {
                return Response::json(['success' => false, 'error' => ['code' => 'NOT_FOUND', 'message' => 'Source page not found.']], 404);
            }

            $baseTitle = is_string($body['title'] ?? null) && trim($body['title']) !== ''
                ? trim($body['title'])
                : mb_substr($source->title . ' (Copy)', 0, 160, 'UTF-8');

            if (is_string($body['slug'] ?? null) && trim($body['slug']) !== '') {
                $targetSlug = trim($body['slug']);
            } else {
                $candidateBase = mb_substr($source->slug . '-copy', 0, 145, 'UTF-8');
                $targetSlug = $candidateBase;
                $suffix = 2;
                while ($this->pageRepository->findBySlug($targetSlug) !== null && $suffix <= 100) {
                    $targetSlug = $candidateBase . '-' . $suffix;
                    $suffix++;
                }
            }

            $sourceSections = array_map(
                static fn ($sec): array => [
                    'section_type' => $sec->sectionType,
                    'content_json' => json_decode($sec->contentJson, true) ?: [],
                    'sort_order' => $sec->sortOrder,
                    'is_enabled' => $sec->isEnabled ? 1 : 0,
                    'background_variant' => $sec->backgroundVariant,
                ],
                $this->sectionRepository->listByPageId($sourceId)
            );

            $newPageId = $this->pageService->createPageWithSections([
                'title' => $baseTitle,
                'slug' => $targetSlug,
                'template' => $source->template,
                'nav_visible' => 0,
                'nav_order' => 0,
                'status' => 'draft',
                'seo_title' => $source->seoTitle,
                'seo_description' => $source->seoDescription,
                'og_image_id' => $source->ogImageId,
            ], $sourceSections, $adminId);

            if ($this->activityLogRepository !== null) {
                $this->activityLogRepository->log($adminId, 'cms_page_duplicated', 'cms_pages', $newPageId, [
                    'source_page_id' => $sourceId,
                    'slug' => $targetSlug,
                ]);
            }

            $created = $this->pageRepository->findById($newPageId);
            return Response::json([
                'success' => true,
                'data' => ['page' => $created?->toArray()],
            ], 201);
        } catch (InvalidArgumentException $e) {
            return Response::json(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR', 'message' => $e->getMessage()]], 422);
        } catch (Throwable $e) {
            return \App\Utils\InternalErrorResponder::respond($e, __METHOD__);
        }
    }

    public function listRevisions(Request $request): Response
    {
        $pageId = (int) ($request->query('page_id') ?? 0);
        if ($pageId <= 0 || $this->revisionService === null) {
            return Response::json(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR', 'message' => 'Valid page_id is required.']], 422);
        }

        try {
            $page = $this->pageRepository->findById($pageId);
            if ($page === null) {
                return Response::json(['success' => false, 'error' => ['code' => 'NOT_FOUND', 'message' => 'Page not found.']], 404);
            }

            return Response::json([
                'success' => true,
                'data' => [
                    'page_id' => $pageId,
                    'revisions' => $this->revisionService->listRevisions($pageId),
                ],
            ]);
        } catch (Throwable $e) {
            return \App\Utils\InternalErrorResponder::respond($e, __METHOD__);
        }
    }

    public function publishPage(Request $request): Response
    {
        $body = $request->jsonBody();
        $pageId = (int) ($body['id'] ?? 0);
        $status = strtolower(trim((string) ($body['status'] ?? '')));
        $adminId = $request->attribute('admin_id');

        if ($pageId <= 0 || !is_int($adminId)) {
            return Response::json([
                'success' => false,
                'error' => [
                    'code' => 'VALIDATION_ERROR',
                    'message' => 'Valid page ID and admin context are required.',
                ],
            ], 422);
        }
        if (!in_array($status, ['draft', 'published', 'archived'], true)) {
            return Response::json([
                'success' => false,
                'error' => [
                    'code' => 'VALIDATION_ERROR',
                    'message' => 'Release status must be draft, published, or archived.',
                ],
            ], 422);
        }
        if ($this->releaseService === null) {
            return Response::error('SERVICE_UNAVAILABLE', 'CMS publishing service is unavailable.', 503);
        }

        try {
            $release = $this->releaseService->releaseStatus($pageId, $adminId, $status);
            if ($this->activityLogRepository !== null) {
                $this->activityLogRepository->log(
                    $adminId,
                    'cms_page_release',
                    'cms_pages',
                    $pageId,
                    [
                        'status' => $status,
                        'release_id' => $release['release_id'],
                        'generated_pages' => $release['generated_pages'],
                    ],
                    $request->clientIp()
                );
            }
            return Response::json([
                'success' => true,
                'data' => [
                    'release' => $release,
                ],
            ]);
        } catch (\InvalidArgumentException $exception) {
            return Response::json([
                'success' => false,
                'error' => [
                    'code' => 'VALIDATION_ERROR',
                    'message' => $exception->getMessage(),
                ],
            ], 422);
        } catch (RuntimeException $exception) {
            return Response::json([
                'success' => false,
                'error' => [
                    'code' => 'PUBLISH_FAILED',
                    'message' => $exception->getMessage(),
                ],
            ], 500);
        } catch (Throwable $exception) {
            return \App\Utils\InternalErrorResponder::respond($exception, __METHOD__);
        }
    }

    public function restoreRevision(Request $request): Response
    {
        $body = $request->jsonBody();
        $pageId = (int) ($body['page_id'] ?? 0);
        $revisionId = (int) ($body['revision_id'] ?? 0);
        $adminId = $request->attribute('admin_id');

        if ($pageId <= 0 || $revisionId <= 0 || !is_int($adminId) || $this->revisionService === null) {
            return Response::json(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR', 'message' => 'Valid page_id, revision_id, and admin context are required.']], 422);
        }

        try {
            $restoreGlobalState = !empty($body['restore_global_state']);
            $restored = $this->revisionService->restoreRevision($pageId, $revisionId, $adminId, $restoreGlobalState);
            if ($this->activityLogRepository !== null) {
                $this->activityLogRepository->log($adminId, 'cms_page_revision_restored', 'cms_pages', $pageId, $restored);
            }
            $releaseSync = $this->releaseService?->syncIfDeployed();

            $page = $this->pageRepository->findById($pageId);
            $sections = array_map(static fn ($s): array => $s->toArray(), $this->sectionRepository->listByPageId($pageId));
            $responseData = [
                'restored' => $restored,
                'page' => $page?->toArray(),
                'page_seo' => $this->settingsRepository?->getPageSeoMetadata($pageId),
                'sections' => $sections,
            ];
            if ($releaseSync !== null) {
                $responseData['release_sync'] = $releaseSync;
            }
            return Response::json([
                'success' => true,
                'data' => $responseData,
            ]);
        } catch (InvalidArgumentException $e) {
            return Response::json(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR', 'message' => $e->getMessage()]], 422);
        } catch (RuntimeException $e) {
            return Response::json(['success' => false, 'error' => ['code' => 'PUBLISH_FAILED', 'message' => $e->getMessage()]], 500);
        } catch (Throwable $e) {
            return \App\Utils\InternalErrorResponder::respond($e, __METHOD__);
        }
    }

    public function previewPage(Request $request): Response
    {
        $pageId = (int) ($request->query('id') ?? 0);
        $body = $request->method() === 'POST' ? $request->jsonBody() : [];
        if ($pageId <= 0 && isset($body['id'])) {
            $pageId = (int) $body['id'];
        }
        if ($pageId <= 0) {
            return Response::json(['success' => false, 'error' => ['code' => 'INVALID_ID', 'message' => 'Valid page ID is required.']], 422);
        }

        if (
            $this->navigationRepository === null
            || $this->mediaRepository === null
            || $this->settingsRepository === null
        ) {
            return Response::error('SERVICE_UNAVAILABLE', 'CMS preview dependencies are unavailable.', 503);
        }

        try {
            $page = $this->pageRepository->findById($pageId);
            if ($page === null) {
                return Response::json(['success' => false, 'error' => ['code' => 'NOT_FOUND', 'message' => 'Page not found.']], 404);
            }

            $pageData = array_merge($page->toArray(), $this->settingsRepository->getPageSeoMetadata($pageId));
            if (is_string($body['title'] ?? null) && trim($body['title']) !== '') {
                $pageData['title'] = trim($body['title']);
            }
            if (array_key_exists('seo_title', $body)) {
                $pageData['seo_title'] = $body['seo_title'];
            }
            if (array_key_exists('seo_description', $body)) {
                $pageData['seo_description'] = $body['seo_description'];
            }

            $sectionsData = array_map(
                static fn ($sec): array => [
                    'id' => $sec->id,
                    'section_type' => \App\Services\CmsComponentRegistry::normalizeType($sec->sectionType),
                    'sort_order' => $sec->sortOrder,
                    'is_enabled' => $sec->isEnabled,
                    'content_json' => json_decode($sec->contentJson, true) ?: [],
                ],
                array_values(array_filter(
                    $this->sectionRepository->listByPageId($pageId),
                    static fn ($sec): bool => $sec->isEnabled
                ))
            );

            $navMenus = [];
            foreach ($this->navigationRepository->listMenus() as $menu) {
                $menuArr = $menu->toArray();
                $items = $menu->id !== null ? $this->navigationRepository->getNavigationItemsForMenu($menu->id) : [];
                $menuArr['items'] = array_map(static fn ($item): array => $item->toArray(), $items);
                $navMenus[] = $menuArr;
            }

            $footerCols = [];
            foreach ($this->navigationRepository->getFooterStructure() as $group) {
                $colArr = $group['column']->toArray();
                $colArr['links'] = array_map(static fn ($link): array => $link->toArray(), $group['links']);
                $footerCols[] = $colArr;
            }

            $settings = array_map(static fn ($s): array => $s->toArray(), $this->settingsRepository->getAllSettings());
            $tokens = array_map(static fn ($t): array => $t->toArray(), $this->settingsRepository->getAllDesignTokens());
            $media = array_map(static fn ($m): array => $m->toArray(), $this->mediaRepository->listAll());

            $previewDir = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'cms-preview';
            $previewService = new CmsPublishingPreviewService(
                $this->pageRepository,
                $this->sectionRepository,
                $this->navigationRepository,
                $this->mediaRepository,
                $this->settingsRepository,
                $previewDir
            );

            $renderedHtml = $previewService->renderSnapshotPage(
                $pageData,
                $sectionsData,
                $settings,
                $media,
                $navMenus,
                $footerCols,
                $tokens
            );

            return Response::json([
                'success' => true,
                'data' => [
                    'page' => $pageData,
                    'preview_html' => $renderedHtml,
                ],
            ]);
        } catch (Throwable $e) {
            return \App\Utils\InternalErrorResponder::respond($e, __METHOD__);
        }
    }
}
