<?php declare(strict_types=1);

namespace App\Controllers;

use App\Repositories\ActivityLogRepository;
use App\Repositories\CmsMediaRepository;
use App\Repositories\CmsPageRepository;
use App\Repositories\CmsSectionRepository;
use App\Repositories\CmsSettingsRepository;
use App\Services\CmsContentValidator;
use App\Services\CmsInnerBannerService;
use App\Services\CmsReleaseService;
use App\Services\CmsRevisionService;
use App\Utils\Request;
use App\Utils\Response;
use InvalidArgumentException;
use Throwable;

final class CmsInnerBannerController
{
    public function __construct(
        private readonly CmsPageRepository $pageRepository,
        private readonly CmsSectionRepository $sectionRepository,
        private readonly CmsSettingsRepository $settingsRepository,
        private readonly CmsMediaRepository $mediaRepository,
        private readonly CmsInnerBannerService $bannerService,
        private readonly CmsRevisionService $revisionService,
        private readonly ?ActivityLogRepository $activityLogRepository = null,
        private readonly ?CmsReleaseService $releaseService = null,
    ) {
    }

    public function getGlobalSettings(Request $request): Response
    {
        try {
            $settingsList = $this->settingsRepository->getAllSettings();
            $settingsArrays = array_map(static fn ($s) => $s->toArray(), $settingsList);
            $resolved = $this->bannerService->resolveGlobalSettings($settingsArrays);

            return Response::json([
                'success' => true,
                'data' => [
                    'settings' => $resolved,
                    'options' => [
                        'overlay_strengths' => CmsInnerBannerService::ALLOWED_OVERLAY_STRENGTHS,
                        'heights' => CmsInnerBannerService::ALLOWED_HEIGHTS,
                        'alignments' => CmsInnerBannerService::ALLOWED_ALIGNMENTS,
                        'focal_positions' => CmsInnerBannerService::ALLOWED_FOCAL_POSITIONS,
                    ],
                    'preview_viewports' => CmsInnerBannerService::getPreviewViewports(),
                ],
            ]);
        } catch (Throwable $e) {
            return \App\Utils\InternalErrorResponder::respond($e, __METHOD__);
        }
    }

    public function updateGlobalSettings(Request $request): Response
    {
        $body = $request->jsonBody();
        $adminId = is_int($request->attribute('admin_id')) ? $request->attribute('admin_id') : null;

        try {
            if (array_key_exists('overlay_strength', $body) && !in_array($body['overlay_strength'], CmsInnerBannerService::ALLOWED_OVERLAY_STRENGTHS, true)) {
                throw new InvalidArgumentException('Invalid overlay_strength. Allowed: ' . implode(', ', CmsInnerBannerService::ALLOWED_OVERLAY_STRENGTHS));
            }
            if (array_key_exists('height', $body) && !in_array($body['height'], CmsInnerBannerService::ALLOWED_HEIGHTS, true)) {
                throw new InvalidArgumentException('Invalid height. Allowed: ' . implode(', ', CmsInnerBannerService::ALLOWED_HEIGHTS));
            }
            if (array_key_exists('alignment', $body) && !in_array($body['alignment'], CmsInnerBannerService::ALLOWED_ALIGNMENTS, true)) {
                throw new InvalidArgumentException('Invalid alignment. Allowed: ' . implode(', ', CmsInnerBannerService::ALLOWED_ALIGNMENTS));
            }
            if (array_key_exists('focal_position', $body) && !in_array($body['focal_position'], CmsInnerBannerService::ALLOWED_FOCAL_POSITIONS, true)) {
                throw new InvalidArgumentException('Invalid focal_position. Allowed: ' . implode(', ', CmsInnerBannerService::ALLOWED_FOCAL_POSITIONS));
            }

            if (array_key_exists('default_image_path', $body) && $body['default_image_path'] !== null && $body['default_image_path'] !== '') {
                $path = trim((string) $body['default_image_path']);
                if (!CmsInnerBannerService::isSafeUrl($path)) {
                    throw new InvalidArgumentException('Invalid default_image_path URL.');
                }
            }

            if (array_key_exists('default_image_id', $body) && $body['default_image_id'] !== null && $body['default_image_id'] !== '') {
                $mediaId = (int) $body['default_image_id'];
                if ($this->mediaRepository->findById($mediaId) === null) {
                    throw new InvalidArgumentException("Media ID {$mediaId} not found in cms_media.");
                }
            }

            $keyMap = [
                'enabled' => CmsInnerBannerService::SETTING_ENABLED,
                'default_image_id' => CmsInnerBannerService::SETTING_DEFAULT_IMAGE_ID,
                'default_image_path' => CmsInnerBannerService::SETTING_DEFAULT_IMAGE_PATH,
                'default_alt_text' => CmsInnerBannerService::SETTING_DEFAULT_ALT_TEXT,
                'overlay_strength' => CmsInnerBannerService::SETTING_OVERLAY_STRENGTH,
                'height' => CmsInnerBannerService::SETTING_HEIGHT,
                'alignment' => CmsInnerBannerService::SETTING_ALIGNMENT,
                'focal_position' => CmsInnerBannerService::SETTING_FOCAL_POSITION,
            ];

            $updatedKeys = [];
            foreach ($keyMap as $field => $settingKey) {
                if (!array_key_exists($field, $body)) {
                    continue;
                }
                $val = $body[$field];
                if ($field === 'enabled') {
                    $serialized = ($val === false || $val === 0 || $val === '0' || $val === 'false') ? '0' : '1';
                } elseif ($val === null || $val === '') {
                    $serialized = null;
                } else {
                    $serialized = trim((string) $val);
                }

                $this->settingsRepository->upsertSetting($settingKey, $serialized, CmsInnerBannerService::CATEGORY, $adminId);
                $updatedKeys[] = $settingKey;
            }

            if ($this->activityLogRepository !== null && $adminId !== null) {
                $this->activityLogRepository->log(
                    $adminId,
                    'update_inner_banner_settings',
                    'cms_settings',
                    null,
                    ['updated_keys' => $updatedKeys]
                );
            }
            $this->revisionService->captureGlobalState($adminId, 'draft');
            $releaseSync = $this->releaseService?->syncIfDeployed();

            $settingsArrays = array_map(static fn ($s) => $s->toArray(), $this->settingsRepository->getAllSettings());
            $resolved = $this->bannerService->resolveGlobalSettings($settingsArrays);

            $responseData = [
                'settings' => $resolved,
                'updated_keys' => $updatedKeys,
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
        } catch (Throwable $e) {
            return \App\Utils\InternalErrorResponder::respond($e, __METHOD__);
        }
    }

    public function getPageBanner(Request $request): Response
    {
        try {
            $page = $this->resolveTargetPage($request);
            if ($page === null) {
                return Response::json(['success' => false, 'error' => ['code' => 'NOT_FOUND', 'message' => 'Page not found.']], 404);
            }

            if (CmsInnerBannerService::isHomeSlug($page->slug)) {
                return Response::json([
                    'success' => false,
                    'error' => ['code' => 'HOMEPAGE_EXCLUDED', 'message' => 'Common Inner Page Banner is never applied to the homepage.'],
                ], 422);
            }

            $resolved = $this->buildResolvedBannerForPage($page->id, $page->toArray());

            return Response::json([
                'success' => true,
                'data' => [
                    'page' => $page->toArray(),
                    'banner' => $resolved,
                ],
            ]);
        } catch (Throwable $e) {
            return \App\Utils\InternalErrorResponder::respond($e, __METHOD__);
        }
    }

    public function updatePageBanner(Request $request): Response
    {
        $body = $request->jsonBody();
        $adminId = $request->attribute('admin_id');
        if (!is_int($adminId) || $adminId <= 0) {
            return Response::error('UNAUTHENTICATED', 'Authentication is required to update page banners.', 401);
        }

        try {
            $page = $this->resolveTargetPage($request, $body);
            if ($page === null) {
                return Response::json(['success' => false, 'error' => ['code' => 'NOT_FOUND', 'message' => 'Page not found.']], 404);
            }

            if (CmsInnerBannerService::isHomeSlug($page->slug)) {
                return Response::json([
                    'success' => false,
                    'error' => ['code' => 'HOMEPAGE_EXCLUDED', 'message' => 'Common Inner Page Banner cannot be assigned to the homepage.'],
                ], 422);
            }

            $contentPayload = [];
            $allowedFields = [
                'enabled',
                'use_global_defaults',
                'title',
                'description',
                'breadcrumb_label',
                'parent_label',
                'parent_url',
                'image_id',
                'image_path',
                'alt_text',
                'focal_position',
                'overlay_strength',
                'height',
                'alignment',
            ];

            foreach ($allowedFields as $field) {
                if (array_key_exists($field, $body) && $body[$field] !== null && $body[$field] !== '') {
                    $contentPayload[$field] = $body[$field];
                }
            }

            if (isset($contentPayload['image_id'])) {
                $mediaId = (int) $contentPayload['image_id'];
                $media = $this->mediaRepository->findById($mediaId);
                if ($media === null) {
                    throw new InvalidArgumentException("Media ID {$mediaId} not found in cms_media.");
                }
                $contentPayload['image_id'] = $mediaId;
            }

            CmsContentValidator::validate('inner_banner', $contentPayload);

            $isEnabled = !array_key_exists('enabled', $contentPayload) || (bool) $contentPayload['enabled'];
            $sections = $this->sectionRepository->listByPageId((int) $page->id);
            $existingSection = null;
            foreach ($sections as $section) {
                if ($section->sectionType === 'inner_banner') {
                    $existingSection = $section;
                    break;
                }
            }

            if ($existingSection !== null) {
                $sectionId = (int) $existingSection->id;
                $this->sectionRepository->update($sectionId, [
                    'section_type' => 'inner_banner',
                    'content_json' => $contentPayload,
                    'sort_order' => 0,
                    'is_enabled' => $isEnabled ? 1 : 0,
                    'background_variant' => 'dark',
                    'layout_config' => null,
                ]);
            } else {
                $sectionId = $this->sectionRepository->create([
                    'page_id' => $page->id,
                    'section_type' => 'inner_banner',
                    'content_json' => $contentPayload,
                    'sort_order' => 0,
                    'is_enabled' => $isEnabled ? 1 : 0,
                    'background_variant' => 'dark',
                    'layout_config' => null,
                ]);
            }

            $action = strtolower(trim((string) ($body['publish_status'] ?? ($body['action'] ?? 'draft'))));
            $snapshotStatus = $action === 'publish' || $action === 'published' ? 'published' : 'draft';
            if ($snapshotStatus === 'published' && $page->status !== 'published') {
                $this->pageRepository->update((int) $page->id, [
                    'title' => $page->title,
                    'slug' => $page->slug,
                    'template' => $page->template,
                    'nav_visible' => $page->navVisible ? 1 : 0,
                    'nav_order' => $page->navOrder,
                    'status' => 'published',
                    'seo_title' => $page->seoTitle,
                    'seo_description' => $page->seoDescription,
                    'og_image_id' => $page->ogImageId,
                    'updated_by' => $adminId,
                ]);
            }

            $revisionId = $this->revisionService->createSnapshotIfChanged((int) $page->id, $adminId, $snapshotStatus);

            if ($this->activityLogRepository !== null) {
                $this->activityLogRepository->log(
                    $adminId,
                    'update_page_inner_banner',
                    'cms_sections',
                    $sectionId,
                    ['page_id' => $page->id, 'slug' => $page->slug, 'publish_status' => $snapshotStatus, 'revision_id' => $revisionId]
                );
            }
            $releaseSync = $this->releaseService?->syncIfDeployed();

            $resolved = $this->buildResolvedBannerForPage((int) $page->id, $page->toArray());
            $responseData = [
                'section_id' => $sectionId,
                'revision_id' => $revisionId,
                'publish_status' => $snapshotStatus,
                'banner' => $resolved,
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
        } catch (Throwable $e) {
            return \App\Utils\InternalErrorResponder::respond($e, __METHOD__);
        }
    }

    public function listRevisions(Request $request): Response
    {
        try {
            $page = $this->resolveTargetPage($request);
            if ($page === null) {
                return Response::json(['success' => false, 'error' => ['code' => 'NOT_FOUND', 'message' => 'Page not found.']], 404);
            }

            $revisions = $this->revisionService->listRevisions((int) $page->id);
            return Response::json([
                'success' => true,
                'data' => [
                    'page_id' => $page->id,
                    'slug' => $page->slug,
                    'revisions' => $revisions,
                ],
            ]);
        } catch (Throwable $e) {
            return \App\Utils\InternalErrorResponder::respond($e, __METHOD__);
        }
    }

    public function restoreRevision(Request $request): Response
    {
        $body = $request->jsonBody();
        $adminId = $request->attribute('admin_id');
        if (!is_int($adminId) || $adminId <= 0) {
            return Response::error('UNAUTHENTICATED', 'Authentication is required to restore page revisions.', 401);
        }

        try {
            $page = $this->resolveTargetPage($request, $body);
            if ($page === null) {
                return Response::json(['success' => false, 'error' => ['code' => 'NOT_FOUND', 'message' => 'Page not found.']], 404);
            }

            $revisionId = (int) ($body['revision_id'] ?? 0);
            if ($revisionId <= 0) {
                return Response::json(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR', 'message' => 'Valid revision_id is required.']], 422);
            }

            $restored = $this->revisionService->restoreRevision((int) $page->id, $revisionId, $adminId, !empty($body['restore_global_state']));

            if ($this->activityLogRepository !== null) {
                $this->activityLogRepository->log(
                    $adminId,
                    'restore_inner_banner_revision',
                    'cms_pages',
                    (int) $page->id,
                    $restored
                );
            }
            $releaseSync = $this->releaseService?->syncIfDeployed();

            $responseData = [
                'page_id' => $page->id,
                'restored' => $restored,
                'banner' => $this->buildResolvedBannerForPage((int) $page->id, $page->toArray()),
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
        } catch (Throwable $e) {
            return \App\Utils\InternalErrorResponder::respond($e, __METHOD__);
        }
    }

    public function previewPageBanner(Request $request): Response
    {
        try {
            $page = $this->resolveTargetPage($request);
            if ($page === null) {
                return Response::json(['success' => false, 'error' => ['code' => 'NOT_FOUND', 'message' => 'Page not found.']], 404);
            }

            if (CmsInnerBannerService::isHomeSlug($page->slug)) {
                return Response::json([
                    'success' => true,
                    'data' => [
                        'excluded' => true,
                        'reason' => 'Homepage uses hero_carousel instead of Common Inner Page Banner.',
                        'banner' => null,
                        'preview_html' => '',
                    ],
                ]);
            }

            $resolved = $this->buildResolvedBannerForPage((int) $page->id, $page->toArray());
            $previewHtml = $resolved !== null ? $this->bannerService->renderBannerHtml($resolved) : '';

            return Response::json([
                'success' => true,
                'data' => [
                    'excluded' => false,
                    'banner' => $resolved,
                    'preview_html' => $previewHtml,
                    'viewports' => CmsInnerBannerService::getPreviewViewports(),
                ],
            ]);
        } catch (Throwable $e) {
            return \App\Utils\InternalErrorResponder::respond($e, __METHOD__);
        }
    }

    /**
     * @param array<string, mixed> $body
     */
    private function resolveTargetPage(Request $request, array $body = [])
    {
        $pageId = (int) ($request->query('page_id') ?? $body['page_id'] ?? 0);
        if ($pageId > 0) {
            return $this->pageRepository->findById($pageId);
        }

        $slug = trim((string) ($request->query('slug') ?? $body['slug'] ?? ''));
        if ($slug !== '') {
            return $this->pageRepository->findBySlug($slug);
        }

        return null;
    }

    /**
     * @param array<string, mixed> $pageArray
     * @return array<string, mixed>|null
     */
    private function buildResolvedBannerForPage(int $pageId, array $pageArray): ?array
    {
        $settingsArrays = array_map(static fn ($s) => $s->toArray(), $this->settingsRepository->getAllSettings());
        $globalSettings = $this->bannerService->resolveGlobalSettings($settingsArrays);

        $sectionsArrays = array_map(static fn ($s) => $s->toArray(), $this->sectionRepository->listByPageId($pageId));

        $mediaMap = [];
        foreach ($this->mediaRepository->listAll() as $media) {
            if ($media->id !== null) {
                $mediaMap[$media->id] = $media->toArray();
            }
        }

        return $this->bannerService->resolvePageBanner($pageArray, $sectionsArrays, $globalSettings, $mediaMap);
    }
}
