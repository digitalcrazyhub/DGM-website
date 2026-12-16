<?php declare(strict_types=1);

namespace App\Services;

final class CmsInnerBannerService
{
    public const CATEGORY = 'inner_banner';

    public const SETTING_ENABLED = 'inner_banner_enabled';
    public const SETTING_DEFAULT_IMAGE_ID = 'inner_banner_default_image_id';
    public const SETTING_DEFAULT_IMAGE_PATH = 'inner_banner_default_image_path';
    public const SETTING_DEFAULT_ALT_TEXT = 'inner_banner_default_alt_text';
    public const SETTING_OVERLAY_STRENGTH = 'inner_banner_overlay_strength';
    public const SETTING_HEIGHT = 'inner_banner_height';
    public const SETTING_ALIGNMENT = 'inner_banner_alignment';
    public const SETTING_FOCAL_POSITION = 'inner_banner_focal_position';

    public const DEFAULT_IMAGE_PATH = '/assets/images/about/dgm-about-hero-property-1600w.webp';
    public const DEFAULT_ALT_TEXT = 'DGM Facility Services organized property maintenance in Chennai';

    /** @var list<string> */
    public const ALLOWED_OVERLAY_STRENGTHS = ['light', 'medium', 'strong'];
    /** @var list<string> */
    public const ALLOWED_HEIGHTS = ['compact', 'default', 'tall'];
    /** @var list<string> */
    public const ALLOWED_ALIGNMENTS = ['left', 'center'];
    /** @var list<string> */
    public const ALLOWED_FOCAL_POSITIONS = ['center', 'top', 'bottom', 'left', 'right'];

    /** @var list<string> */
    private const SERVICE_SLUGS = [
        'electrical-services',
        'plumbing-services',
        'ac-services',
        'deep-cleaning',
        'pest-control-services',
        'painting-services',
        'carpentry-services',
        'structural-repairs',
        'waterproofing-services',
    ];

    public static function isHomeSlug(string $slug): bool
    {
        $normalized = strtolower(trim($slug));
        return $normalized === '' || $normalized === 'index' || $normalized === 'home';
    }

    /**
     * @param list<array<string, mixed>>|array<string, ?string> $settings
     * @return array<string, mixed>
     */
    public function resolveGlobalSettings(array $settings): array
    {
        $map = [];
        foreach ($settings as $key => $item) {
            if (is_array($item) && isset($item['setting_key'])) {
                $map[(string) $item['setting_key']] = $item['setting_value'] ?? null;
            } elseif (is_string($key)) {
                $map[$key] = $item !== null ? (string) $item : null;
            }
        }

        $enabledRaw = $map[self::SETTING_ENABLED] ?? '1';
        $enabled = !in_array(strtolower((string) $enabledRaw), ['0', 'false', 'off', 'no'], true);

        $imageIdRaw = $map[self::SETTING_DEFAULT_IMAGE_ID] ?? null;
        $imageId = ($imageIdRaw !== null && $imageIdRaw !== '' && is_numeric($imageIdRaw)) ? (int) $imageIdRaw : null;

        $imagePath = trim((string) ($map[self::SETTING_DEFAULT_IMAGE_PATH] ?? self::DEFAULT_IMAGE_PATH));
        if ($imagePath === '' || !self::isSafeUrl($imagePath)) {
            $imagePath = self::DEFAULT_IMAGE_PATH;
        }

        $altText = trim((string) ($map[self::SETTING_DEFAULT_ALT_TEXT] ?? self::DEFAULT_ALT_TEXT));
        if ($altText === '') {
            $altText = self::DEFAULT_ALT_TEXT;
        }

        $overlay = (string) ($map[self::SETTING_OVERLAY_STRENGTH] ?? 'medium');
        if (!in_array($overlay, self::ALLOWED_OVERLAY_STRENGTHS, true)) {
            $overlay = 'medium';
        }

        $height = (string) ($map[self::SETTING_HEIGHT] ?? 'default');
        if (!in_array($height, self::ALLOWED_HEIGHTS, true)) {
            $height = 'default';
        }

        $alignment = (string) ($map[self::SETTING_ALIGNMENT] ?? 'left');
        if (!in_array($alignment, self::ALLOWED_ALIGNMENTS, true)) {
            $alignment = 'left';
        }

        $focalPosition = (string) ($map[self::SETTING_FOCAL_POSITION] ?? 'center');
        if (!in_array($focalPosition, self::ALLOWED_FOCAL_POSITIONS, true)) {
            $focalPosition = 'center';
        }

        return [
            'enabled' => $enabled,
            'default_image_id' => $imageId,
            'default_image_path' => $imagePath,
            'default_alt_text' => $altText,
            'overlay_strength' => $overlay,
            'height' => $height,
            'alignment' => $alignment,
            'focal_position' => $focalPosition,
        ];
    }

    /**
     * Resolves the effective Common Inner Page Banner for any non-home page (including newly created CMS pages).
     * Returns null for homepage (`index`/`home`) or when explicitly disabled.
     *
     * @param array<string, mixed> $page
     * @param list<array<string, mixed>> $sections
     * @param array<string, mixed> $globalSettings
     * @param array<int, array<string, mixed>> $mediaMap
     * @return array<string, mixed>|null
     */
    public function resolvePageBanner(
        array $page,
        array $sections,
        array $globalSettings,
        array $mediaMap = [],
    ): ?array {
        $slug = (string) ($page['slug'] ?? '');
        if (self::isHomeSlug($slug)) {
            return null;
        }

        $bannerSection = null;
        foreach ($sections as $section) {
            if (($section['section_type'] ?? '') === 'inner_banner') {
                $bannerSection = $section;
                break;
            }
        }

        $sectionEnabled = $bannerSection ? (!isset($bannerSection['is_enabled']) || (bool) $bannerSection['is_enabled']) : true;
        $rawContent = [];
        if ($bannerSection && isset($bannerSection['content_json'])) {
            $rawContent = is_array($bannerSection['content_json'])
                ? $bannerSection['content_json']
                : (json_decode((string) $bannerSection['content_json'], true) ?? []);
        }

        $contentEnabled = array_key_exists('enabled', $rawContent) ? (bool) $rawContent['enabled'] : true;
        $globalEnabled = (bool) ($globalSettings['enabled'] ?? true);

        if (!$globalEnabled || !$sectionEnabled || !$contentEnabled) {
            return null;
        }

        $useGlobal = array_key_exists('use_global_defaults', $rawContent)
            ? (bool) $rawContent['use_global_defaults']
            : true;

        $pageTitle = trim((string) ($page['title'] ?? 'DGM Facility Services'));
        $pageDesc = trim((string) ($page['seo_description'] ?? 'Organized doorstep general maintenance across Chennai by our own technician team.'));

        $title = trim((string) ($rawContent['title'] ?? ''));
        if ($title === '') {
            $title = $pageTitle !== '' ? $pageTitle : 'DGM Facility Services';
        }

        $description = trim((string) ($rawContent['description'] ?? ''));
        if ($description === '') {
            $description = $pageDesc;
        }

        $breadcrumbLabel = trim((string) ($rawContent['breadcrumb_label'] ?? ''));
        if ($breadcrumbLabel === '') {
            $breadcrumbLabel = $title;
        }

        $isService = in_array(strtolower($slug), self::SERVICE_SLUGS, true);
        $parentLabel = trim((string) ($rawContent['parent_label'] ?? ($isService ? 'Services' : '')));
        $parentUrl = trim((string) ($rawContent['parent_url'] ?? ($isService ? '/services.html' : '')));
        if ($parentUrl !== '' && !self::isSafeUrl($parentUrl)) {
            $parentUrl = '/services.html';
        }

        $pageImageId = isset($rawContent['image_id']) && is_numeric($rawContent['image_id'])
            ? (int) $rawContent['image_id']
            : null;
        $imageId = $pageImageId ?? ($useGlobal ? ($globalSettings['default_image_id'] ?? null) : null);

        $imagePath = trim((string) ($rawContent['image_path'] ?? ''));
        $altText = trim((string) ($rawContent['alt_text'] ?? ''));

        if ($imageId !== null && isset($mediaMap[$imageId])) {
            $media = $mediaMap[$imageId];
            if ($imagePath === '') {
                $imagePath = !empty($media['file_path'])
                    ? (string) $media['file_path']
                    : '/api/v1/media/serve.php?id=' . $imageId;
            }
            if ($altText === '' && !empty($media['alt_text'])) {
                $altText = (string) $media['alt_text'];
            }
        } elseif ($imagePath === '' && $pageImageId !== null) {
            $imagePath = '/api/v1/media/serve.php?id=' . $pageImageId;
        }

        if ($imagePath === '' || !self::isSafeUrl($imagePath)) {
            $imagePath = (string) ($globalSettings['default_image_path'] ?? self::DEFAULT_IMAGE_PATH);
        }
        if ($altText === '') {
            $altText = (string) ($globalSettings['default_alt_text'] ?? self::DEFAULT_ALT_TEXT);
        }

        $height = (string) ($rawContent['height'] ?? ($useGlobal ? ($globalSettings['height'] ?? 'default') : 'default'));
        if (!in_array($height, self::ALLOWED_HEIGHTS, true)) {
            $height = 'default';
        }

        $overlay = (string) ($rawContent['overlay_strength'] ?? ($useGlobal ? ($globalSettings['overlay_strength'] ?? 'medium') : 'medium'));
        if (!in_array($overlay, self::ALLOWED_OVERLAY_STRENGTHS, true)) {
            $overlay = 'medium';
        }

        $alignment = (string) ($rawContent['alignment'] ?? ($useGlobal ? ($globalSettings['alignment'] ?? 'left') : 'left'));
        if (!in_array($alignment, self::ALLOWED_ALIGNMENTS, true)) {
            $alignment = 'left';
        }

        $focalPosition = (string) ($rawContent['focal_position'] ?? ($useGlobal ? ($globalSettings['focal_position'] ?? 'center') : 'center'));
        if (!in_array($focalPosition, self::ALLOWED_FOCAL_POSITIONS, true)) {
            $focalPosition = 'center';
        }

        $safeSlugId = preg_replace('/[^a-z0-9_-]/i', '-', $slug) ?: 'page';

        return [
            'page_id' => $page['id'] ?? null,
            'slug' => $slug,
            'section_id' => $bannerSection['id'] ?? null,
            'enabled' => true,
            'use_global_defaults' => $useGlobal,
            'inherited_from_global' => $bannerSection === null || $useGlobal,
            'heading_id' => $safeSlugId . '-banner-heading',
            'title' => $title,
            'description' => $description,
            'breadcrumb_label' => $breadcrumbLabel,
            'parent_label' => $parentLabel !== '' ? $parentLabel : null,
            'parent_url' => $parentUrl !== '' ? $parentUrl : null,
            'image_id' => $imageId,
            'image_path' => $imagePath,
            'alt_text' => $altText,
            'focal_position' => $focalPosition,
            'overlay_strength' => $overlay,
            'height' => $height,
            'alignment' => $alignment,
            'preview_viewports' => self::getPreviewViewports(),
        ];
    }

    /**
     * @return array<string, array{width: int, height: int, label: string}>
     */
    public static function getPreviewViewports(): array
    {
        return [
            'desktop' => ['width' => 1440, 'height' => 290, 'label' => 'Desktop (1440px)'],
            'tablet' => ['width' => 768, 'height' => 260, 'label' => 'Tablet (768px)'],
            'mobile' => ['width' => 390, 'height' => 220, 'label' => 'Mobile (390px)'],
        ];
    }

    /**
     * Renders safe HTML from shared `components/inner-banner*.html` with zero inline styles.
     *
     * @param array<string, mixed> $banner
     */
    public function renderBannerHtml(array $banner): string
    {
        $renderer = new SharedPartialRenderer();
        return $renderer->renderInnerBanner($banner);
    }

    public static function isSafeUrl(string $url): bool
    {
        $trimmed = trim($url);
        if (
            $trimmed === ''
            || preg_match('/[\x00-\x20\x7f"\'<>\\\\]/', $trimmed) === 1
            || str_starts_with($trimmed, '//')
        ) {
            return false;
        }
        $lower = strtolower($trimmed);
        if (str_starts_with($lower, 'javascript:') || str_starts_with($lower, 'data:') || str_starts_with($lower, 'vbscript:')) {
            return false;
        }
        if (str_starts_with($trimmed, '/') || str_starts_with($trimmed, '#')) {
            return true;
        }

        if (preg_match('/^mailto:/i', $trimmed) === 1) {
            $recipient = explode('?', substr($trimmed, 7), 2)[0];
            return preg_match('/^[^\s@<>]+@[^\s@<>.]+(?:\.[^\s@<>.]+)+$/', $recipient) === 1;
        }

        $parts = parse_url($trimmed);
        return is_array($parts)
            && in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true)
            && !empty($parts['host'])
            && !isset($parts['user'])
            && !isset($parts['pass']);
    }
}
