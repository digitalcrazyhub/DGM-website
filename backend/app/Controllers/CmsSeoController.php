<?php declare(strict_types=1);

namespace App\Controllers;

use App\Middleware\AuthMiddleware;
use App\Models\AdminUser;
use App\Repositories\CmsPageRepository;
use App\Repositories\ActivityLogRepository;
use App\Repositories\CmsSettingsRepository;
use App\Repositories\CmsMediaRepository;
use App\Config\DatabaseConfig;
use App\Services\CmsReleaseService;
use App\Services\CmsSeoValidationService;
use App\Services\CmsRevisionService;
use App\Utils\TransactionRunner;
use App\Utils\Request;
use App\Utils\Response;
use InvalidArgumentException;
use Throwable;

final class CmsSeoController
{
    public function __construct(
        private readonly CmsPageRepository $pageRepository,
        private readonly ActivityLogRepository $activityLogRepository,
        private readonly CmsSettingsRepository $settingsRepository,
        private readonly CmsMediaRepository $mediaRepository,
        private readonly DatabaseConfig $databaseConfig,
        private readonly ?CmsRevisionService $revisionService = null,
        private readonly ?CmsReleaseService $releaseService = null,
    ) {
    }

    public function listSeo(Request $request): Response
    {
        try {
            $pages = $this->pageRepository->listAll();
            $data = [];
            foreach ($pages as $page) {
                $arr = $page->toArray();
                $metadata = $this->settingsRepository->getPageSeoMetadata((int) $page->id);
                $data[] = [
                    'id' => $arr['id'],
                    'title' => $arr['title'],
                    'slug' => $arr['slug'],
                    'seo_title' => $arr['seo_title'],
                    'seo_description' => $arr['seo_description'],
                    'canonical_url' => $metadata['canonical_url'],
                    'structured_data' => $metadata['structured_data'],
                    'og_image_id' => $arr['og_image_id'],
                    'nav_visible' => $arr['nav_visible'],
                ];
            }
            return Response::json(['success' => true, 'data' => ['pages' => $data]]);
        } catch (Throwable $e) {
            return \App\Utils\InternalErrorResponder::respond($e, __METHOD__);
        }
    }

    public function getSeoDetail(Request $request): Response
    {
        $pageId = (int) ($request->query('page_id') ?? 0);
        if ($pageId <= 0) {
            return Response::json(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR', 'message' => 'Valid page_id is required.']], 422);
        }

        try {
            $page = $this->pageRepository->findById($pageId);
            if ($page === null) {
                return Response::json(['success' => false, 'error' => ['code' => 'NOT_FOUND', 'message' => 'Page not found.']], 404);
            }

            return Response::json(['success' => true, 'data' => ['seo' => array_merge(
                $page->toArray(),
                $this->settingsRepository->getPageSeoMetadata($pageId)
            )]]);
        } catch (Throwable $e) {
            return \App\Utils\InternalErrorResponder::respond($e, __METHOD__);
        }
    }

    public function updateSeo(Request $request): Response
    {
        $body = $request->jsonBody();
        $pageId = (int) ($body['page_id'] ?? 0);
        if ($pageId <= 0) {
            return Response::json(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR', 'message' => 'Valid page_id is required.']], 422);
        }

        try {
            $page = $this->pageRepository->findById($pageId);
            if ($page === null) {
                return Response::json(['success' => false, 'error' => ['code' => 'NOT_FOUND', 'message' => 'Page not found.']], 404);
            }

            $currentMetadata = $this->settingsRepository->getPageSeoMetadata($pageId);
            $canonicalValue = array_key_exists('canonical_url', $body) ? $body['canonical_url'] : $currentMetadata['canonical_url'];
            $structuredValue = array_key_exists('structured_data', $body) ? $body['structured_data'] : $currentMetadata['structured_data'];
            if ($canonicalValue !== null && !is_string($canonicalValue)) {
                throw new InvalidArgumentException('Canonical URL must be a string or null.');
            }
            foreach (['seo_title' => 160, 'seo_description' => 300] as $field => $maximumLength) {
                if (array_key_exists($field, $body) && $body[$field] !== null && !is_string($body[$field])) {
                    throw new InvalidArgumentException($field . ' must be a string or null.');
                }
                if (is_string($body[$field] ?? null) && mb_strlen($body[$field]) > $maximumLength) {
                    throw new InvalidArgumentException($field . ' exceeds the allowed length.');
                }
            }
            $ogImageId = $page->ogImageId;
            if (array_key_exists('og_image_id', $body)) {
                $candidateImageId = $body['og_image_id'];
                if ($candidateImageId === null || $candidateImageId === '') {
                    $ogImageId = null;
                } elseif (filter_var($candidateImageId, FILTER_VALIDATE_INT) === false || (int) $candidateImageId <= 0) {
                    throw new InvalidArgumentException('og_image_id must be a positive media ID or null.');
                } else {
                    $ogImageId = (int) $candidateImageId;
                    if ($this->mediaRepository->findById($ogImageId) === null) {
                        throw new InvalidArgumentException('Selected social image does not exist in the media library.');
                    }
                }
            }
            $canonicalValue = is_string($canonicalValue) && trim($canonicalValue) !== '' ? trim($canonicalValue) : null;
            if (is_string($structuredValue) && trim($structuredValue) === '') {
                $structuredValue = null;
            }
            $structuredJson = $structuredValue === null ? null : json_encode($structuredValue, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $structuredForValidation = $structuredValue;

            $allPagesArrays = [];
            foreach ($this->pageRepository->listAll() as $p) {
                $allPagesArrays[] = $p->toArray();
            }

            $rawAdmin = $request->attribute(AuthMiddleware::REQUEST_ADMIN_ATTRIBUTE);
            $admin = $rawAdmin instanceof AdminUser ? $rawAdmin : null;

            $updatedData = [
                'title' => $page->title,
                'slug' => $page->slug,
                'template' => $page->template,
                'nav_visible' => $page->navVisible ? 1 : 0,
                'nav_order' => $page->navOrder,
                'status' => $page->status,
                'seo_title' => $body['seo_title'] ?? $page->seoTitle,
                'seo_description' => $body['seo_description'] ?? $page->seoDescription,
                'og_image_id' => $ogImageId,
                'updated_by' => $admin?->id,
            ];

            $errors = CmsSeoValidationService::validatePageSeo(array_merge($updatedData, [
                'id' => $pageId,
                'canonical_url' => $canonicalValue,
                'structured_data' => $structuredForValidation,
            ]), $allPagesArrays);
            if (!empty($errors)) {
                return Response::json(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR', 'message' => implode(' ', $errors)]], 422);
            }

            TransactionRunner::run($this->databaseConfig, function () use ($pageId, $updatedData, $canonicalValue, $structuredJson, $admin, $request, $page): void {
                if (!$this->pageRepository->update($pageId, $updatedData)) {
                    throw new \RuntimeException('SEO page update failed.');
                }
                $this->settingsRepository->savePageSeoMetadata($pageId, $canonicalValue, $structuredJson, $admin?->id);
                if ($admin !== null) {
                    $this->activityLogRepository->log(
                        adminUserId: $admin->id,
                        actionType: 'cms.seo.update',
                        entityType: 'cms_pages',
                        entityId: $pageId,
                        details: [
                            'slug' => $page->slug,
                            'canonical_url_updated' => true,
                            'structured_data_updated' => true,
                        ],
                        ipAddress: $request->clientIp()
                    );
                }
            });
            if ($this->revisionService !== null && $admin !== null) {
                $this->revisionService->createSnapshotIfChanged($pageId, $admin->id, $page->status);
            }
            $releaseSync = $this->releaseService?->syncIfDeployed();

            $refreshed = $this->pageRepository->findById($pageId);
            $responseData = ['seo' => $refreshed === null ? null : array_merge(
                $refreshed->toArray(),
                $this->settingsRepository->getPageSeoMetadata($pageId)
            )];
            if ($releaseSync !== null) {
                $responseData['release_sync'] = $releaseSync;
            }
            return Response::json(['success' => true, 'data' => $responseData]);
        } catch (Throwable $e) {
            if ($e instanceof InvalidArgumentException) {
                return Response::json(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR', 'message' => $e->getMessage()]], 422);
            }
            return \App\Utils\InternalErrorResponder::respond($e, __METHOD__);
        }
    }

    public function validateSeo(Request $request): Response
    {
        $body = $request->jsonBody();
        try {
            $allPagesArrays = [];
            foreach ($this->pageRepository->listAll() as $p) {
                $allPagesArrays[] = $p->toArray();
            }

            $errors = CmsSeoValidationService::validatePageSeo($body, $allPagesArrays);
            return Response::json([
                'success' => true,
                'data' => [
                    'valid' => empty($errors),
                    'errors' => $errors,
                ],
            ]);
        } catch (Throwable $e) {
            return \App\Utils\InternalErrorResponder::respond($e, __METHOD__);
        }
    }

    public function getSeoOverview(Request $request): Response
    {
        try {
            $pages = $this->pageRepository->listAll();
            $total = count($pages);
            $hasTitle = 0;
            $missingDescription = 0;
            $missingCanonical = 0;
            $missingSocialImages = 0;
            $excludedIndexing = 0;

            foreach ($pages as $p) {
                if (!empty($p->seoTitle)) {
                    $hasTitle++;
                }
                if (empty($p->seoDescription)) {
                    $missingDescription++;
                }
                $metadata = $this->settingsRepository->getPageSeoMetadata((int) $p->id);
                if (empty($metadata['canonical_url'])) {
                    $missingCanonical++;
                }
                if ($p->ogImageId === null) {
                    $missingSocialImages++;
                }
                if ($p->status !== 'published') {
                    $excludedIndexing++;
                }
            }

            return Response::json([
                'success' => true,
                'data' => [
                    'overview' => [
                        'total_pages' => $total,
                        'pages_with_seo_titles' => $hasTitle,
                        'pages_missing_descriptions' => $missingDescription,
                        'missing_canonical_urls' => $missingCanonical,
                        'missing_social_images' => $missingSocialImages,
                        'pages_excluded_from_indexing' => $excludedIndexing,
                        'sitemap_inclusion_status' => 'dynamic_sitemap_managed_by_release',
                    ],
                ],
            ]);
        } catch (Throwable $e) {
            return \App\Utils\InternalErrorResponder::respond($e, __METHOD__);
        }
    }
}
