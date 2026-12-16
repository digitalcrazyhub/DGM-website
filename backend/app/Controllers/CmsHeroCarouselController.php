<?php declare(strict_types=1);

namespace App\Controllers;

use App\Repositories\ActivityLogRepository;
use App\Repositories\CmsMediaRepository;
use App\Repositories\CmsPageRepository;
use App\Repositories\CmsSectionRepository;
use App\Services\CmsContentValidator;
use App\Services\CmsReleaseService;
use App\Services\CmsRevisionService;
use App\Utils\Request;
use App\Utils\Response;
use InvalidArgumentException;
use Throwable;

final class CmsHeroCarouselController
{
    /** @var list<string> */
    public const ALLOWED_FOCAL_POSITIONS = [
        'center',
        'top',
        'bottom',
        'left',
        'right',
        'right-30',
        'right-12',
        'right-10',
        'right-14',
    ];

    public const DEFAULT_SLIDES = [
        [
            'id' => 1,
            'title' => 'Pest Control & General Maintenance',
            'image_path' => '/assets/images/hero/herobanner1.png',
            'alt_text' => 'DGM Facility Services pest control technician with precision equipment',
            'focal_position' => 'right-30',
            'sort_order' => 1,
            'is_active' => true,
        ],
        [
            'id' => 2,
            'title' => 'Precision Carpentry & Handyman',
            'image_path' => '/assets/images/hero/herobanner2.png',
            'alt_text' => 'DGM Facility Services carpenter adjusting cabinet hinges with drill',
            'focal_position' => 'right-12',
            'sort_order' => 2,
            'is_active' => true,
        ],
        [
            'id' => 3,
            'title' => 'Reliable Plumbing Solutions',
            'image_path' => '/assets/images/hero/herobanner3.png',
            'alt_text' => 'DGM Facility Services plumber repairing bathroom sink piping with wrench',
            'focal_position' => 'right-12',
            'sort_order' => 3,
            'is_active' => true,
        ],
        [
            'id' => 4,
            'title' => 'Safe Electrical Maintenance',
            'image_path' => '/assets/images/hero/herobanner4.png',
            'alt_text' => 'DGM Facility Services electrician testing circuit breaker panel with multimeter',
            'focal_position' => 'right-10',
            'sort_order' => 4,
            'is_active' => true,
        ],
        [
            'id' => 5,
            'title' => 'Complete Deep Cleaning',
            'image_path' => '/assets/images/hero/herobanner5.png',
            'alt_text' => 'DGM Facility Services deep cleaning technician wiping spotless tile flooring',
            'focal_position' => 'right-14',
            'sort_order' => 5,
            'is_active' => true,
        ],
    ];

    public function __construct(
        private readonly CmsSectionRepository $sectionRepository,
        private readonly CmsPageRepository $pageRepository,
        private readonly ?ActivityLogRepository $activityLogRepository = null,
        private readonly ?CmsMediaRepository $mediaRepository = null,
        private readonly ?CmsRevisionService $revisionService = null,
        private readonly ?CmsReleaseService $releaseService = null,
    ) {
    }

    private function captureRevision(Request $request, int $pageId): void
    {
        $adminId = $request->attribute('admin_id');
        if ($this->revisionService !== null && is_int($adminId)) {
            $this->revisionService->createSnapshotIfChanged($pageId, $adminId, 'draft');
        }
        $this->releaseService?->syncIfDeployed();
    }

    /**
     * @return array<string, array{width: int, width_mode: string, height: int, label: string}>
     */
    public static function getPreviewViewports(): array
    {
        return [
            'desktop' => ['width' => 1366, 'width_mode' => '100%', 'height' => 400, 'label' => 'Desktop (100% Ã— 400px)'],
            'tablet' => ['width' => 768, 'width_mode' => '100%', 'height' => 360, 'label' => 'Tablet (768px Ã— 360px)'],
            'mobile' => ['width' => 390, 'width_mode' => '100%', 'height' => 300, 'label' => 'Mobile (390px Ã— 300px)'],
        ];
    }

    private function getHomepageId(): int
    {
        $homePage = $this->pageRepository->findBySlug('index') ?? $this->pageRepository->findBySlug('home');
        if ($homePage !== null) {
            return $homePage->id;
        }

        $pages = $this->pageRepository->listAll();
        if (!empty($pages)) {
            return $pages[0]->id;
        }

        return $this->pageRepository->create([
            'title' => 'Home',
            'slug' => 'index',
            'template' => 'default',
            'status' => 'published',
            'nav_visible' => 1,
            'nav_order' => 0,
        ]);
    }

    private function findCarouselSection(int $pageId): ?array
    {
        $sections = $this->sectionRepository->listByPageId($pageId);
        foreach ($sections as $s) {
            if ($s->sectionType === 'hero_carousel') {
                return [
                    'id' => $s->id,
                    'is_enabled' => (bool) $s->isEnabled,
                    'content' => is_array($s->contentJson) ? $s->contentJson : (json_decode((string) $s->contentJson, true) ?? []),
                ];
            }
        }
        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function defaultCarouselContent(): array
    {
        return [
            'enabled' => true,
            'autoplay' => true,
            'interval_seconds' => 5,
            'transition_effect' => 'slide',
            'transition_duration_ms' => 700,
            'heading' => 'DGM Facility Services',
            'subtitle' => 'One Call. DGM at Your Door',
            'cta_text' => 'Contact Us',
            'cta_url' => '/contact.html',
            'slides' => self::DEFAULT_SLIDES,
        ];
    }

    /**
     * @param array<string, mixed> $slide
     * @return array<string, mixed>
     */
    private function resolveSlideMedia(array $slide): array
    {
        $mediaId = null;
        if (!empty($slide['media_id']) && is_numeric($slide['media_id'])) {
            $mediaId = (int) $slide['media_id'];
        } elseif (!empty($slide['image_id']) && is_numeric($slide['image_id'])) {
            $mediaId = (int) $slide['image_id'];
        }

        if ($mediaId !== null && $this->mediaRepository !== null) {
            $media = $this->mediaRepository->findById($mediaId);
            if ($media !== null) {
                $slide['media_id'] = $media->id;
                if (empty($slide['image_path'])) {
                    $slide['image_path'] = '/api/v1/media/serve.php?id=' . $media->id;
                }
                if (empty($slide['alt_text']) && !empty($media->altText)) {
                    $slide['alt_text'] = $media->altText;
                }
            }
        }

        if (!empty($slide['focal_position'])) {
            $focal = (string) $slide['focal_position'];
            if (!in_array($focal, self::ALLOWED_FOCAL_POSITIONS, true)) {
                $slide['focal_position'] = 'right-30';
            }
        }

        return $slide;
    }

    /**
     * @param array<string, mixed> $content
     * @return array<string, mixed>
     */
    private function formatCarouselPayload(?int $sectionId, int $pageId, array $content, bool $sectionEnabled = true): array
    {
        $defaults = $this->defaultCarouselContent();
        return [
            'id' => $sectionId,
            'page_id' => $pageId,
            'enabled' => (bool) ($content['enabled'] ?? $sectionEnabled),
            'autoplay' => (bool) ($content['autoplay'] ?? $defaults['autoplay']),
            'interval_seconds' => (int) ($content['interval_seconds'] ?? $defaults['interval_seconds']),
            'transition_effect' => (string) ($content['transition_effect'] ?? $defaults['transition_effect']),
            'transition_duration_ms' => (int) ($content['transition_duration_ms'] ?? $defaults['transition_duration_ms']),
            'heading' => (string) ($content['heading'] ?? $defaults['heading']),
            'subtitle' => (string) ($content['subtitle'] ?? $defaults['subtitle']),
            'cta_text' => (string) ($content['cta_text'] ?? $defaults['cta_text']),
            'cta_url' => (string) ($content['cta_url'] ?? $defaults['cta_url']),
            'slides' => $content['slides'] ?? $defaults['slides'],
            'preview_viewports' => self::getPreviewViewports(),
        ];
    }

    public function getCarousel(Request $request): Response
    {
        try {
            $pageId = $this->getHomepageId();
            $existing = $this->findCarouselSection($pageId);

            if ($existing !== null && !empty($existing['content'])) {
                $carousel = $this->formatCarouselPayload($existing['id'], $pageId, $existing['content'], $existing['is_enabled']);
            } else {
                $carousel = $this->formatCarouselPayload(null, $pageId, $this->defaultCarouselContent(), true);
            }

            return Response::json(['success' => true, 'data' => ['carousel' => $carousel]]);
        } catch (Throwable $e) {
            return \App\Utils\InternalErrorResponder::respond($e, __METHOD__);
        }
    }

    public function updateCarousel(Request $request): Response
    {
        $body = $request->jsonBody();
        $slides = $body['slides'] ?? null;

        if (!is_array($slides) || empty($slides)) {
            return Response::json(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR', 'message' => 'Carousel requires a non-empty slides array.']], 422);
        }

        $intervalSeconds = isset($body['interval_seconds']) ? (int) $body['interval_seconds'] : 5;
        if ($intervalSeconds < 2 || $intervalSeconds > 30) {
            return Response::json(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR', 'message' => 'Interval must be between 2 and 30 seconds.']], 422);
        }

        $transitionDuration = isset($body['transition_duration_ms']) ? (int) $body['transition_duration_ms'] : 700;
        if ($transitionDuration < 200 || $transitionDuration > 2000) {
            $transitionDuration = 700;
        }

        $allowedEffects = ['slide', 'wipe', 'fade'];
        $transitionEffect = in_array($body['transition_effect'] ?? '', $allowedEffects, true)
            ? (string) $body['transition_effect']
            : 'slide';

        $isEnabled = isset($body['enabled']) ? (bool) $body['enabled'] : true;

        $heading = isset($body['heading']) ? trim((string) $body['heading']) : 'DGM Facility Services';
        $subtitle = isset($body['subtitle']) ? trim((string) $body['subtitle']) : 'One Call. DGM at Your Door';
        $ctaText = isset($body['cta_text']) ? trim((string) $body['cta_text']) : 'Contact Us';
        $ctaUrl = isset($body['cta_url']) ? trim((string) $body['cta_url']) : '/contact.html';

        $resolvedSlides = [];
        foreach ($slides as $slide) {
            $resolvedSlides[] = is_array($slide) ? $this->resolveSlideMedia($slide) : $slide;
        }

        $content = [
            'enabled' => $isEnabled,
            'autoplay' => isset($body['autoplay']) ? (bool) $body['autoplay'] : true,
            'interval_seconds' => $intervalSeconds,
            'transition_effect' => $transitionEffect,
            'transition_duration_ms' => $transitionDuration,
            'heading' => $heading,
            'subtitle' => $subtitle,
            'cta_text' => $ctaText,
            'cta_url' => $ctaUrl,
            'slides' => $resolvedSlides,
        ];

        try {
            CmsContentValidator::validate('hero_carousel', $content);

            $pageId = $this->getHomepageId();
            $existing = $this->findCarouselSection($pageId);

            if ($existing !== null) {
                $sectionId = $existing['id'];
                $this->sectionRepository->update($sectionId, [
                    'section_type' => 'hero_carousel',
                    'content_json' => $content,
                    'sort_order' => 0,
                    'is_enabled' => $isEnabled ? 1 : 0,
                    'background_variant' => 'default',
                    'layout_config' => null,
                ]);
            } else {
                $sectionId = $this->sectionRepository->create([
                    'page_id' => $pageId,
                    'section_type' => 'hero_carousel',
                    'content_json' => $content,
                    'sort_order' => 0,
                    'is_enabled' => $isEnabled ? 1 : 0,
                    'background_variant' => 'default',
                    'layout_config' => null,
                ]);
            }

            $this->captureRevision($request, $pageId);
            if ($this->activityLogRepository !== null) {
                $adminId = $request->attribute('admin_id');
                if (is_int($adminId)) {
                    $this->activityLogRepository->log(
                        $adminId,
                        'update_hero_carousel',
                        'cms_sections',
                        $sectionId,
                        ['slides_count' => count($resolvedSlides), 'interval_seconds' => $intervalSeconds, 'enabled' => $isEnabled]
                    );
                }
            }

            return Response::json([
                'success' => true,
                'data' => [
                    'carousel' => $this->formatCarouselPayload($sectionId, $pageId, $content, $isEnabled),
                ],
            ]);
        } catch (InvalidArgumentException $e) {
            return Response::json(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR', 'message' => $e->getMessage()]], 422);
        } catch (Throwable $e) {
            return \App\Utils\InternalErrorResponder::respond($e, __METHOD__);
        }
    }

    public function addSlide(Request $request): Response
    {
        $body = $request->jsonBody();
        $candidateSlide = $this->resolveSlideMedia($body);
        $imagePath = trim((string) ($candidateSlide['image_path'] ?? ''));

        if ($imagePath === '') {
            return Response::json(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR', 'message' => 'Slide image path or valid media ID is required.']], 422);
        }

        try {
            $pageId = $this->getHomepageId();
            $existing = $this->findCarouselSection($pageId);
            $content = $existing['content'] ?? $this->defaultCarouselContent();

            $slides = $content['slides'];
            $newId = count($slides) > 0 ? max(array_column($slides, 'id')) + 1 : 1;
            $altText = trim((string) ($candidateSlide['alt_text'] ?? "DGM Facility Services maintenance banner {$newId}"));

            $newSlide = [
                'id' => $newId,
                'image_path' => $imagePath,
                'alt_text' => $altText,
                'focal_position' => (string) ($candidateSlide['focal_position'] ?? 'right-30'),
                'sort_order' => count($slides) + 1,
                'is_active' => isset($body['is_active']) ? (bool) $body['is_active'] : true,
            ];

            if (!empty($candidateSlide['media_id'])) {
                $newSlide['media_id'] = (int) $candidateSlide['media_id'];
            }

            if (isset($body['title'])) {
                $newSlide['title'] = trim((string) $body['title']);
            }

            $slides[] = $newSlide;
            $content['slides'] = $slides;

            CmsContentValidator::validate('hero_carousel', $content);

            if ($existing !== null) {
                $this->sectionRepository->update($existing['id'], [
                    'section_type' => 'hero_carousel',
                    'content_json' => $content,
                    'sort_order' => 0,
                    'is_enabled' => 1,
                    'background_variant' => 'default',
                    'layout_config' => null,
                ]);
            } else {
                $this->sectionRepository->create([
                    'page_id' => $pageId,
                    'section_type' => 'hero_carousel',
                    'content_json' => $content,
                    'sort_order' => 0,
                    'is_enabled' => 1,
                    'background_variant' => 'default',
                    'layout_config' => null,
                ]);
            }

            $this->captureRevision($request, $pageId);
            return Response::json(['success' => true, 'data' => ['slide' => $newSlide]], 201);
        } catch (InvalidArgumentException $e) {
            return Response::json(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR', 'message' => $e->getMessage()]], 422);
        } catch (Throwable $e) {
            return \App\Utils\InternalErrorResponder::respond($e, __METHOD__);
        }
    }

    public function updateSlide(Request $request): Response
    {
        $body = $request->jsonBody();
        $slideId = (int) ($body['slide_id'] ?? $body['id'] ?? 0);

        if ($slideId <= 0) {
            return Response::json(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR', 'message' => 'Valid slide ID is required.']], 422);
        }

        try {
            $pageId = $this->getHomepageId();
            $existing = $this->findCarouselSection($pageId);
            $content = $existing['content'] ?? $this->defaultCarouselContent();

            $slides = $content['slides'];
            $updatedSlide = null;

            foreach ($slides as $idx => $slide) {
                if ((int) ($slide['id'] ?? 0) !== $slideId) {
                    continue;
                }

                $merged = $slide;
                if (array_key_exists('media_id', $body)) {
                    $merged['media_id'] = $body['media_id'];
                    if (!array_key_exists('image_path', $body)) {
                        unset($merged['image_path']);
                    }
                }
                if (array_key_exists('image_path', $body)) {
                    $merged['image_path'] = trim((string) $body['image_path']);
                }
                if (array_key_exists('alt_text', $body)) {
                    $merged['alt_text'] = trim((string) $body['alt_text']);
                }
                if (array_key_exists('title', $body)) {
                    $merged['title'] = trim((string) $body['title']);
                }
                if (array_key_exists('focal_position', $body)) {
                    $merged['focal_position'] = trim((string) $body['focal_position']);
                }
                if (array_key_exists('is_active', $body)) {
                    $merged['is_active'] = (bool) $body['is_active'];
                }
                if (array_key_exists('sort_order', $body)) {
                    $merged['sort_order'] = (int) $body['sort_order'];
                }

                $merged = $this->resolveSlideMedia($merged);
                $slides[$idx] = $merged;
                $updatedSlide = $merged;
                break;
            }

            if ($updatedSlide === null) {
                return Response::json(['success' => false, 'error' => ['code' => 'NOT_FOUND', 'message' => 'Slide not found.']], 404);
            }

            $content['slides'] = $slides;
            CmsContentValidator::validate('hero_carousel', $content);

            if ($existing !== null) {
                $this->sectionRepository->update($existing['id'], [
                    'section_type' => 'hero_carousel',
                    'content_json' => $content,
                    'sort_order' => 0,
                    'is_enabled' => ($content['enabled'] ?? true) ? 1 : 0,
                    'background_variant' => 'default',
                    'layout_config' => null,
                ]);
                $sectionId = $existing['id'];
            } else {
                $sectionId = $this->sectionRepository->create([
                    'page_id' => $pageId,
                    'section_type' => 'hero_carousel',
                    'content_json' => $content,
                    'sort_order' => 0,
                    'is_enabled' => 1,
                    'background_variant' => 'default',
                    'layout_config' => null,
                ]);
            }

            $this->captureRevision($request, $pageId);
            if ($this->activityLogRepository !== null) {
                $adminId = $request->attribute('admin_id');
                if (is_int($adminId)) {
                    $this->activityLogRepository->log(
                        $adminId,
                        'update_hero_carousel_slide',
                        'cms_sections',
                        $sectionId,
                        ['slide_id' => $slideId]
                    );
                }
            }

            return Response::json(['success' => true, 'data' => ['slide' => $updatedSlide]]);
        } catch (InvalidArgumentException $e) {
            return Response::json(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR', 'message' => $e->getMessage()]], 422);
        } catch (Throwable $e) {
            return \App\Utils\InternalErrorResponder::respond($e, __METHOD__);
        }
    }

    public function deleteSlide(Request $request): Response
    {
        $body = $request->jsonBody();
        $slideId = (int) ($body['slide_id'] ?? 0);

        if ($slideId <= 0) {
            return Response::json(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR', 'message' => 'Valid slide ID is required.']], 422);
        }

        try {
            $pageId = $this->getHomepageId();
            $existing = $this->findCarouselSection($pageId);
            $content = $existing['content'] ?? $this->defaultCarouselContent();

            $slides = $content['slides'];
            if (count($slides) <= 1) {
                return Response::json(['success' => false, 'error' => ['code' => 'MIN_SLIDES_REQUIRED', 'message' => 'Carousel must retain at least one slide.']], 422);
            }

            $filtered = array_values(array_filter($slides, static fn ($s) => ((int) ($s['id'] ?? 0)) !== $slideId));
            if (count($filtered) === count($slides)) {
                return Response::json(['success' => false, 'error' => ['code' => 'NOT_FOUND', 'message' => 'Slide not found.']], 404);
            }

            $content['slides'] = $filtered;
            CmsContentValidator::validate('hero_carousel', $content);

            if ($existing !== null) {
                $this->sectionRepository->update($existing['id'], [
                    'section_type' => 'hero_carousel',
                    'content_json' => $content,
                    'sort_order' => 0,
                    'is_enabled' => 1,
                    'background_variant' => 'default',
                    'layout_config' => null,
                ]);
            }

            $this->captureRevision($request, $pageId);
            return Response::json(['success' => true, 'data' => ['deleted' => true, 'slide_id' => $slideId]]);
        } catch (InvalidArgumentException $e) {
            return Response::json(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR', 'message' => $e->getMessage()]], 422);
        } catch (Throwable $e) {
            return \App\Utils\InternalErrorResponder::respond($e, __METHOD__);
        }
    }

    public function reorderSlides(Request $request): Response
    {
        $body = $request->jsonBody();
        $orderedIds = $body['order'] ?? null;

        if (!is_array($orderedIds) || empty($orderedIds)) {
            return Response::json(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR', 'message' => 'Array of slide IDs is required in order parameter.']], 422);
        }

        try {
            $pageId = $this->getHomepageId();
            $existing = $this->findCarouselSection($pageId);
            $content = $existing['content'] ?? $this->defaultCarouselContent();

            $slidesMap = [];
            foreach ($content['slides'] as $s) {
                $slidesMap[(int) $s['id']] = $s;
            }

            $reordered = [];
            $pos = 1;
            foreach ($orderedIds as $id) {
                $id = (int) $id;
                if (!isset($slidesMap[$id])) {
                    return Response::json(['success' => false, 'error' => ['code' => 'INVALID_SLIDE_ID', 'message' => "Slide ID {$id} not found."]], 422);
                }
                $slide = $slidesMap[$id];
                $slide['sort_order'] = $pos++;
                $reordered[] = $slide;
                unset($slidesMap[$id]);
            }

            foreach ($slidesMap as $s) {
                $s['sort_order'] = $pos++;
                $reordered[] = $s;
            }

            $content['slides'] = $reordered;
            CmsContentValidator::validate('hero_carousel', $content);

            if ($existing !== null) {
                $this->sectionRepository->update($existing['id'], [
                    'section_type' => 'hero_carousel',
                    'content_json' => $content,
                    'sort_order' => 0,
                    'is_enabled' => 1,
                    'background_variant' => 'default',
                    'layout_config' => null,
                ]);
            }

            $this->captureRevision($request, $pageId);
            return Response::json(['success' => true, 'data' => ['slides' => $reordered]]);
        } catch (InvalidArgumentException $e) {
            return Response::json(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR', 'message' => $e->getMessage()]], 422);
        } catch (Throwable $e) {
            return \App\Utils\InternalErrorResponder::respond($e, __METHOD__);
        }
    }

    public function previewCarousel(Request $request): Response
    {
        try {
            $pageId = $this->getHomepageId();
            $existing = $this->findCarouselSection($pageId);
            $savedContent = $existing['content'] ?? $this->defaultCarouselContent();

            $overrides = $request->method() === 'POST' ? $request->jsonBody() : [];
            $merged = array_merge($savedContent, array_intersect_key($overrides, $this->defaultCarouselContent()));

            if (is_array($merged['slides'] ?? null)) {
                $merged['slides'] = array_map(
                    fn ($s) => is_array($s) ? $this->resolveSlideMedia($s) : $s,
                    $merged['slides']
                );
            }

            $carousel = $this->formatCarouselPayload($existing['id'] ?? null, $pageId, $merged, true);
            $previewHtml = $this->renderCarouselHtml($carousel);

            return Response::json([
                'success' => true,
                'data' => [
                    'carousel' => $carousel,
                    'preview_viewports' => self::getPreviewViewports(),
                    'preview_html' => $previewHtml,
                ],
            ]);
        } catch (Throwable $e) {
            return \App\Utils\InternalErrorResponder::respond($e, __METHOD__);
        }
    }

    /**
     * Renders standalone full-width hero carousel HTML matching assets/css/pages/home.css.
     *
     * @param array<string, mixed> $carousel
     */
    public function renderCarouselHtml(array $carousel): string
    {
        $rawSlides = is_array($carousel['slides'] ?? null) ? $carousel['slides'] : self::DEFAULT_SLIDES;
        $activeSlides = array_values(array_filter($rawSlides, static fn ($s) => ($s['is_active'] ?? true) !== false));
        $displaySlides = !empty($activeSlides) ? $activeSlides : $rawSlides;

        $autoplay = ($carousel['autoplay'] ?? true) ? 'true' : 'false';
        $intervalMs = max(2000, ((int) ($carousel['interval_seconds'] ?? 5)) * 1000);
        $transitionEffect = in_array($carousel['transition_effect'] ?? '', ['slide', 'wipe', 'fade'], true)
            ? (string) $carousel['transition_effect']
            : 'slide';
        $transitionDuration = max(200, (int) ($carousel['transition_duration_ms'] ?? 700));

        $heading = htmlspecialchars((string) ($carousel['heading'] ?? 'DGM Facility Services'), ENT_QUOTES, 'UTF-8');
        $subtitle = htmlspecialchars((string) ($carousel['subtitle'] ?? 'One Call. DGM at Your Door'), ENT_QUOTES, 'UTF-8');
        $ctaText = htmlspecialchars((string) ($carousel['cta_text'] ?? 'Contact Us'), ENT_QUOTES, 'UTF-8');
        $ctaUrlRaw = trim((string) ($carousel['cta_url'] ?? '/contact.html'));
        $ctaLower = strtolower($ctaUrlRaw);
        $ctaUrl = (str_starts_with($ctaLower, 'javascript:') || str_starts_with($ctaLower, 'data:') || str_starts_with($ctaLower, 'vbscript:'))
            ? '/contact.html'
            : htmlspecialchars($ctaUrlRaw !== '' ? $ctaUrlRaw : '/contact.html', ENT_QUOTES, 'UTF-8');

        $total = count($displaySlides);
        $slidesHtml = '';
        $dotsHtml = '';

        foreach ($displaySlides as $idx => $slide) {
            $isActive = $idx === 0;
            $slideClass = $isActive ? 'c-hero-carousel__slide is-active' : 'c-hero-carousel__slide';
            $ariaHidden = $isActive ? 'false' : 'true';
            $hiddenAttr = $isActive ? '' : ' hidden';

            $rawImg = trim((string) ($slide['image_path'] ?? ''));
            $imgLower = strtolower($rawImg);
            if ($rawImg === '' || str_starts_with($imgLower, 'javascript:') || str_starts_with($imgLower, 'data:') || str_starts_with($imgLower, 'vbscript:')) {
                $rawImg = '/assets/images/hero/herobanner' . (($idx % 5) + 1) . '.png';
            }
            $imgSrc = htmlspecialchars($rawImg, ENT_QUOTES, 'UTF-8');
            $altText = htmlspecialchars((string) ($slide['alt_text'] ?? 'DGM Facility Services maintenance banner ' . ($idx + 1)), ENT_QUOTES, 'UTF-8');

            $focal = (string) ($slide['focal_position'] ?? 'right-30');
            if (!in_array($focal, self::ALLOWED_FOCAL_POSITIONS, true)) {
                $focal = 'right-30';
            }
            $imgClass = ($idx === 0 ? 'p-hero__img c-hero-carousel__img' : 'c-hero-carousel__img') . ' c-hero-carousel__img--pos-' . $focal;
            $loadingAttrs = $idx === 0 ? 'loading="eager" fetchpriority="high"' : 'loading="lazy" decoding="async"';

            $humanIdx = $idx + 1;
            $slidesHtml .= <<<HTML
        <article class="{$slideClass}" data-carousel-slide="{$idx}" role="group" aria-roledescription="slide" aria-label="{$humanIdx} of {$total}: {$altText}" aria-hidden="{$ariaHidden}"{$hiddenAttr}>
          <img class="{$imgClass}" src="{$imgSrc}" alt="{$altText}" width="1200" height="400" {$loadingAttrs}>
        </article>

HTML;

            $dotClass = $isActive ? 'c-hero-carousel__dot is-active' : 'c-hero-carousel__dot';
            $selected = $isActive ? 'true' : 'false';
            $tabIndex = $isActive ? '0' : '-1';

            $dotsHtml .= "        <button type=\"button\" role=\"tab\" class=\"{$dotClass}\" data-carousel-dot=\"{$idx}\" aria-selected=\"{$selected}\" aria-label=\"Slide {$humanIdx} of {$total}: {$altText}\" tabindex=\"{$tabIndex}\"></button>\n";
        }

        return <<<HTML
<section class="p-hero p-hero--fullscreen" aria-label="Featured Facility Maintenance Services">
  <div class="c-hero-carousel" data-carousel data-autoplay="{$autoplay}" data-interval="{$intervalMs}" data-transition-effect="{$transitionEffect}" data-transition-duration="{$transitionDuration}" role="region" aria-roledescription="carousel" aria-label="Featured Facility Maintenance Services">
    <div class="c-hero-carousel__viewport">
      <div class="c-hero-carousel__track" data-carousel-track>
{$slidesHtml}      </div>
      <div class="c-hero-carousel__scrim" aria-hidden="true"></div>
      <div class="c-hero-carousel__content">
        <div class="c-hero-carousel__content-inner">
          <h1 id="hero-heading" class="c-hero-carousel__title">{$heading}</h1>
          <p class="c-hero-carousel__subtitle">{$subtitle}</p>
          <div class="c-hero-carousel__actions">
            <a href="{$ctaUrl}" class="c-button c-button--primary c-hero-carousel__cta">
              <span>{$ctaText}</span>
              <svg class="c-icon" aria-hidden="true" focusable="false">
                <use href="/assets/icons/lucide-sprite.svg#icon-arrow-right"></use>
              </svg>
            </a>
          </div>
          <div class="c-hero-carousel__nav" role="group" aria-label="Slide navigation controls">
            <button type="button" class="c-hero-carousel__btn c-hero-carousel__btn--prev" data-carousel-prev aria-label="Previous slide">
              <svg class="c-icon" aria-hidden="true" focusable="false">
                <use href="/assets/icons/lucide-sprite.svg#icon-chevron-left"></use>
              </svg>
            </button>
            <button type="button" class="c-hero-carousel__btn c-hero-carousel__btn--next" data-carousel-next aria-label="Next slide">
              <svg class="c-icon" aria-hidden="true" focusable="false">
                <use href="/assets/icons/lucide-sprite.svg#icon-chevron-right"></use>
              </svg>
            </button>
          </div>
        </div>
      </div>
      <div class="c-hero-carousel__pagination" role="tablist" aria-label="Choose slide to display">
{$dotsHtml}      </div>
    </div>
  </div>
</section>
HTML;
    }
}
