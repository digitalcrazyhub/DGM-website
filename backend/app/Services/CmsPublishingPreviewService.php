<?php declare(strict_types=1);

namespace App\Services;

use App\Config\DomainCatalog;
use App\Repositories\CmsPageRepository;
use App\Repositories\CmsSectionRepository;
use App\Repositories\CmsNavigationRepository;
use App\Repositories\CmsMediaRepository;
use App\Repositories\CmsSettingsRepository;
use App\Repositories\ServiceRepository;
use RuntimeException;
use Throwable;

final class CmsPublishingPreviewService
{
    private readonly string $storagePreviewDir;

    public function __construct(
        private readonly CmsPageRepository $pageRepository,
        private readonly CmsSectionRepository $sectionRepository,
        private readonly CmsNavigationRepository $navigationRepository,
        private readonly CmsMediaRepository $mediaRepository,
        private readonly CmsSettingsRepository $settingsRepository,
        string $storagePreviewDir,
        private readonly ?SharedPartialRenderer $partialRenderer = null,
        private readonly ?ServiceRepository $serviceRepository = null,
    ) {
        $storageRoot = realpath(dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'storage');
        if ($storageRoot === false) {
            throw new RuntimeException('Private backend storage directory is missing.');
        }

        $requestedParent = realpath(dirname(rtrim($storagePreviewDir, DIRECTORY_SEPARATOR)));
        $expectedPath = $storageRoot . DIRECTORY_SEPARATOR . 'cms-preview';
        if (
            $requestedParent !== $storageRoot
            || basename(rtrim($storagePreviewDir, DIRECTORY_SEPARATOR)) !== 'cms-preview'
            || (is_link($expectedPath))
        ) {
            throw new RuntimeException('CMS preview output must stay in backend/storage/cms-preview.');
        }

        if (!is_dir($expectedPath) && !mkdir($expectedPath, 0755, true) && !is_dir($expectedPath)) {
            throw new RuntimeException('Could not create private CMS preview storage.');
        }
        $this->storagePreviewDir = realpath($expectedPath) ?: $expectedPath;
    }

    private function partials(): SharedPartialRenderer
    {
        return $this->partialRenderer ?? new SharedPartialRenderer();
    }

    /**
     * Securely exports validated CMS publishing data to the private PHP preview workflow.
     * Does NOT expose data publicly.
     *
     * @return array{snapshot_path: string, total_pages: int, published_pages: int, draft_pages: int, exported_at: string}
     */
    public function exportSnapshot(): array
    {
        $pages = $this->pageRepository->listAll();
        $allPagesArrays = [];
        $publishedCount = 0;
        $draftCount = 0;

        foreach ($pages as $p) {
            $arr = $p->toArray();
            $allPagesArrays[] = $arr;
            if ($p->status === 'published') {
                $publishedCount++;
            } else {
                $draftCount++;
            }
        }

        $pagesData = [];
        foreach ($pages as $page) {
            $pageArray = $page->toArray();
            $seoMetadata = $page->id !== null ? $this->settingsRepository->getPageSeoMetadata($page->id) : ['canonical_url' => null, 'structured_data' => null];
            $pageArray = array_merge($pageArray, $seoMetadata);
            $seoErrors = CmsSeoValidationService::validatePageSeo($pageArray, $allPagesArrays);

            $sections = $this->sectionRepository->listByPageId($page->id);
            $sectionsData = [];
            foreach ($sections as $s) {
                $sectionsData[] = [
                    'id' => $s->id,
                    'section_type' => CmsComponentRegistry::normalizeType($s->sectionType),
                    'sort_order' => $s->sortOrder,
                    'content_json' => $s->contentJson,
                ];
            }

            $pagesData[] = [
                'id' => $page->id,
                'title' => $page->title,
                'slug' => $page->slug,
                'template' => $page->template,
                'nav_visible' => $page->navVisible,
                'nav_order' => $page->navOrder,
                'status' => $page->status,
                'seo_title' => $page->seoTitle,
                'seo_description' => $page->seoDescription,
                'canonical_url' => $seoMetadata['canonical_url'],
                'structured_data' => $seoMetadata['structured_data'],
                'og_image_id' => $page->ogImageId,
                'seo_valid' => empty($seoErrors),
                'seo_errors' => $seoErrors,
                'sections' => $sectionsData,
            ];
        }

        $navMenus = [];
        foreach ($this->navigationRepository->listMenus() as $menu) {
            $menuArray = $menu->toArray();
            $items = $menu->id !== null ? $this->navigationRepository->getNavigationItemsForMenu($menu->id) : [];
            $menuArray['items'] = array_map(static fn ($item): array => $item->toArray(), $items);
            $navMenus[] = $menuArray;
        }

        $footerColumns = [];
        foreach ($this->navigationRepository->getFooterStructure() as $entry) {
            $colArray = $entry['column']->toArray();
            $colArray['links'] = array_map(static fn ($link): array => $link->toArray(), $entry['links']);
            $footerColumns[] = $colArray;
        }

        $settings = [];
        foreach ($this->settingsRepository->getAllSettings() as $setting) {
            $settings[] = $setting->toArray();
        }

        $designTokens = [];
        foreach ($this->settingsRepository->getAllDesignTokens() as $token) {
            $designTokens[] = $token->toArray();
        }

        $mediaList = [];
        foreach ($this->mediaRepository->listAll() as $media) {
            $mediaList[] = $media->toArray();
        }

        $servicesList = $this->loadSafeServiceCatalogue([]);

        $snapshot = [
            'exported_at' => gmdate('Y-m-d H:i:s'),
            'version' => '1.1.0',
            'schema_mode' => 'migrations_001_014',
            'pages' => $pagesData,
            'navigation_menus' => $navMenus,
            'footer_columns' => $footerColumns,
            'settings' => $settings,
            'design_tokens' => $designTokens,
            'media' => $mediaList,
            'services' => $servicesList,
        ];

        $snapshotPath = rtrim($this->storagePreviewDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'cms-build-data.json';
        $written = file_put_contents($snapshotPath, json_encode($snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        if ($written === false) {
            throw new RuntimeException("Failed to write CMS build-data snapshot to '{$snapshotPath}'.");
        }

        return [
            'snapshot_path' => $snapshotPath,
            'total_pages' => count($pages),
            'published_pages' => $publishedCount,
            'draft_pages' => $draftCount,
            'exported_at' => $snapshot['exported_at'],
        ];
    }

    /**
     * Executes the preview generation workflow in dry-run mode.
     *
     * @return array{generated_pages: list<string>, skipped_pages: list<array{slug: string, reason: string}>, validation_errors: list<string>, seo_report: list<array<string, mixed>>, manifest_path: string}
     */
    public function generatePreview(): array
    {
        $exportMeta = $this->exportSnapshot();
        return $this->generatePreviewFromSnapshot($exportMeta['snapshot_path']);
    }

    /**
     * Render a PHP-exported JSON snapshot without opening a database connection.
     * The input and generated files must remain in the private CMS preview directory.
     *
     * @return array{generated_pages: list<string>, skipped_pages: list<array{slug: string, reason: string}>, validation_errors: list<string>, seo_report: list<array<string, mixed>>, manifest_path: string}
     */
    public function generatePreviewFromSnapshot(string $snapshotPath): array
    {
        $previewRoot = realpath($this->storagePreviewDir);
        $resolvedSnapshot = realpath($snapshotPath);
        if (
            $previewRoot === false
            || $resolvedSnapshot === false
            || !str_starts_with($resolvedSnapshot, rtrim($previewRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)
            || !is_file($resolvedSnapshot)
        ) {
            throw new RuntimeException('CMS preview snapshots must be read from backend/storage/cms-preview.');
        }

        $snapshotRaw = file_get_contents($resolvedSnapshot);
        if (!is_string($snapshotRaw)) {
            throw new RuntimeException('Could not read the private CMS build-data snapshot.');
        }
        try {
            $snapshot = json_decode($snapshotRaw, true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable $error) {
            throw new RuntimeException('The private CMS build-data snapshot is invalid JSON.', 0, $error);
        }
        if (!is_array($snapshot) || !is_array($snapshot['pages'] ?? null)) {
            throw new RuntimeException('The private CMS build-data snapshot has an invalid page list.');
        }

        $generatedPages = [];
        $skippedPages = [];
        $validationErrors = [];
        $seoReport = [];

        foreach ($snapshot['pages'] ?? [] as $page) {
            $slug = $page['slug'] ?? '';
            $status = $page['status'] ?? 'draft';

            if ($status !== 'published') {
                $skippedPages[] = [
                    'slug' => $slug,
                    'reason' => "Page status is '{$status}' (only published pages are generated).",
                ];
                continue;
            }

            if (!empty($page['seo_errors'])) {
                $validationErrors[] = "Page '{$slug}' has SEO validation errors: " . implode(' ', $page['seo_errors']);
                $seoReport[] = [
                    'slug' => $slug,
                    'valid' => false,
                    'errors' => $page['seo_errors'],
                ];
                $skippedPages[] = [
                    'slug' => $slug,
                    'reason' => 'Failed SEO validation check.',
                ];
                continue;
            }

            $seoReport[] = [
                'slug' => $slug,
                'valid' => true,
                'errors' => [],
            ];

            // Render standalone preview document into storage preview directory
            $html = $this->renderPageDocument(
                $page,
                $page['sections'] ?? [],
                $snapshot['settings'] ?? [],
                $snapshot['media'] ?? [],
                $snapshot['navigation_menus'] ?? [],
                $snapshot['footer_columns'] ?? [],
                $snapshot['design_tokens'] ?? [],
                false,
                is_array($snapshot['services'] ?? null) ? $snapshot['services'] : [],
                []
            );
            $safeFilename = preg_replace('/[^a-z0-9_-]/i', '_', $slug) . '.html';
            $outputPath = rtrim($this->storagePreviewDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $safeFilename;

            if (file_put_contents($outputPath, $html, LOCK_EX) === false) {
                throw new RuntimeException("Could not write private CMS preview page '{$slug}'.");
            }
            $generatedPages[] = $slug;
        }

        $manifest = [
            'generated_at' => gmdate('Y-m-d H:i:s'),
            'mode' => 'preview_dry_run',
            'generated_pages' => $generatedPages,
            'skipped_pages' => $skippedPages,
            'validation_errors' => $validationErrors,
            'seo_report' => $seoReport,
            'snapshot_source' => $resolvedSnapshot,
        ];

        $manifestPath = rtrim($this->storagePreviewDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'build-manifest.json';
        $manifestJson = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        if (file_put_contents($manifestPath, $manifestJson, LOCK_EX) === false) {
            throw new RuntimeException('Could not write the private CMS preview manifest.');
        }

        return [
            'generated_pages' => $generatedPages,
            'skipped_pages' => $skippedPages,
            'validation_errors' => $validationErrors,
            'seo_report' => $seoReport,
            'manifest_path' => $manifestPath,
        ];
    }

    /** @internal Render one page from a validated private snapshot without connecting to MySQL. */
    public function renderSnapshotPage(
        array $page,
        array $sections,
        array $settings = [],
        array $media = [],
        array $navigationMenus = [],
        array $footerColumns = [],
        array $designTokens = [],
        bool $forStaticRelease = false,
        array $serviceCatalogue = [],
        array $excludedPaths = []
    ): string {
        return $this->renderPageDocument(
            $page,
            $sections,
            $settings,
            $media,
            $navigationMenus,
            $footerColumns,
            $designTokens,
            $forStaticRelease,
            $serviceCatalogue,
            $excludedPaths
        );
    }

    private function renderPageDocument(
        array $page,
        array $sections,
        array $settings = [],
        array $media = [],
        array $navigationMenus = [],
        array $footerColumns = [],
        array $designTokens = [],
        bool $forStaticRelease = false,
        array $serviceCatalogue = [],
        array $excludedPaths = []
    ): string {
        $rawTitle = trim((string) (($page['seo_title'] ?? '') ?: ($page['title'] ?? 'DGM Facility Services')));
        if ($rawTitle === '') {
            $rawTitle = 'DGM Facility Services';
        }
        $fullTitle = str_contains($rawTitle, '| DGM Facility Services')
            ? $rawTitle
            : $rawTitle . ' | DGM Facility Services';
        $title = htmlspecialchars($fullTitle, ENT_QUOTES, 'UTF-8');
        $description = htmlspecialchars((string) ($page['seo_description'] ?? ''), ENT_QUOTES, 'UTF-8');
        $slugRaw = (string) ($page['slug'] ?? 'index');
        $slug = htmlspecialchars($slugRaw, ENT_QUOTES, 'UTF-8');
        $rawCanonical = trim((string) ($page['canonical_url'] ?? ''));
        if ($rawCanonical !== '' && CmsInnerBannerService::isSafeUrl($rawCanonical)) {
            $canonicalUrl = htmlspecialchars($rawCanonical, ENT_QUOTES, 'UTF-8');
        } elseif ($slugRaw === 'index') {
            $canonicalUrl = 'https://dgmfacilityservices.com/';
        } else {
            $canonicalUrl = htmlspecialchars(
                'https://dgmfacilityservices.com/' . rawurlencode($slugRaw) . '.html',
                ENT_QUOTES,
                'UTF-8'
            );
        }
        $isNoIndex = in_array(strtolower($slugRaw), ['404', 'foundation-preview'], true)
            || (($page['template'] ?? '') === 'debug');
        $robotsMeta = htmlspecialchars(
            $isNoIndex ? 'noindex, nofollow' : ((string) ($page['robots_meta'] ?? 'index, follow')),
            ENT_QUOTES,
            'UTF-8'
        );

        $resolvedServices = $this->loadSafeServiceCatalogue($serviceCatalogue);
        $bannerService = new CmsInnerBannerService();
        $globalSettings = $bannerService->resolveGlobalSettings($settings);
        $mediaMap = [];
        foreach ($media as $m) {
            if (is_array($m) && isset($m['id'])) {
                $mediaMap[(int) $m['id']] = $m;
            }
        }

        $contentHtml = '';
        $resolvedBanner = $bannerService->resolvePageBanner($page, $sections, $globalSettings, $mediaMap);
        if ($resolvedBanner !== null) {
            $contentHtml .= $bannerService->renderBannerHtml($resolvedBanner) . "\n";
        }

        $hasCarousel = false;
        foreach ($sections as $section) {
            $type = (string) ($section['section_type'] ?? '');
            if ($type === 'inner_banner') {
                continue;
            }
            if ($type === 'hero_carousel') {
                $hasCarousel = true;
            }
            $content = (array) ($section['content_json'] ?? []);
            if (!CmsComponentRegistry::isSupported($type)) {
                $contentHtml .= "\n<!-- Unsupported component type: {$type} -->\n";
                continue;
            }
            $contentHtml .= $this->renderComponent($type, $content, $mediaMap, $resolvedServices);
        }

        $headBaseHtml = $this->partials()->renderPartial('head-base.html', [
            'pageTitle' => $title,
            'metaDescription' => $description,
            'canonicalUrl' => $canonicalUrl,
            'robotsMeta' => $robotsMeta,
        ]);
        $ogImageId = isset($page['og_image_id']) && is_numeric($page['og_image_id']) ? (int) $page['og_image_id'] : 0;
        if ($ogImageId > 0 && isset($mediaMap[$ogImageId])) {
            $ogUrl = htmlspecialchars('https://dgmfacilityservices.com/api/v1/media/serve.php?id=' . $ogImageId, ENT_QUOTES, 'UTF-8');
            $headBaseHtml = preg_replace(
                '/(<meta\b[^>]*\b(?:property="og:image"|name="twitter:image")[^>]*\bcontent=")[^"]*(")/i',
                '$1' . $ogUrl . '$2',
                $headBaseHtml
            ) ?? $headBaseHtml;
        }
        $structuredDataJson = null;
        $structuredData = $page['structured_data'] ?? null;
        if (is_string($structuredData)) {
            $structuredData = json_decode($structuredData, true);
        }
        if (is_array($structuredData) && isset($structuredData['@type'])) {
            $typeList = is_array($structuredData['@type']) ? $structuredData['@type'] : [$structuredData['@type']];
            $typesAllowed = $typeList !== [];
            foreach ($typeList as $type) {
                if (!is_string($type) || !in_array($type, CmsSeoValidationService::ALLOWED_SCHEMA_TYPES, true)) {
                    $typesAllowed = false;
                    break;
                }
            }
            if ($typesAllowed) {
                $encoded = json_encode($structuredData, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
                if (is_string($encoded)) {
                    $structuredDataJson = "\n  <script type=\"application/ld+json\">{$encoded}</script>";
                }
            }
        }
        $pageCssTags = $this->renderPageCssTags($slugRaw, $hasCarousel);
        $homeScriptTag = $hasCarousel ? "\n  <script type=\"module\" src=\"/assets/js/pages/home.js\"></script>" : '';
        $designTokenStylesheet = $this->renderDesignTokenStylesheetTag($designTokens, $forStaticRelease);
        $settingsMap = $this->mapSettingsByKey($settings);
        $headerHtml = $this->partials()->renderHeader($slugRaw, $settingsMap, $navigationMenus, $resolvedServices, $excludedPaths);
        $footerHtml = $this->partials()->renderFooter($settingsMap, $footerColumns, $resolvedServices, $excludedPaths);

        $html = <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
{$headBaseHtml}{$pageCssTags}{$designTokenStylesheet}{$structuredDataJson}
</head>
<body data-page="{$slug}">
{$headerHtml}
  <main id="main-content">
{$contentHtml}
  </main>
{$footerHtml}
  <script type="module" src="/assets/js/main.js"></script>{$homeScriptTag}
</body>
</html>
HTML;

        $mountPrefix = $forStaticRelease ? '/' : self::resolvePreviewMountPrefix();
        return $this->applyPreviewMountPrefix($html, $mountPrefix);
    }

    private static function resolvePreviewMountPrefix(): string
    {
        if (PHP_SAPI === 'cli') {
            return '/';
        }

        $scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
        $apiPos = strpos($scriptName, '/api/');
        if ($apiPos === false) {
            return '/';
        }

        $base = rtrim(substr($scriptName, 0, $apiPos), '/');
        return $base === '' ? '/' : ($base . '/');
    }

    private function applyPreviewMountPrefix(string $html, string $prefix): string
    {
        $prefix = '/' . ltrim($prefix, '/');
        if (!str_ends_with($prefix, '/')) {
            $prefix .= '/';
        }

        // Normalize relative and leading-slash local references for standalone srcdoc previews.
        $html = preg_replace_callback(
            '/\b(href|src)=("|\')(?!https?:|mailto:|tel:|data:|blob:|#)([^"\']+)\2/i',
            static function (array $m) use ($prefix): string {
                $val = $m[3];
                if ($prefix !== '/' && str_starts_with($val, $prefix)) {
                    return $m[0];
                }
                if (str_starts_with($val, '//')) {
                    return $m[0];
                }
                if (preg_match('/^\/?(assets\/|api\/|favicon\.ico$|index\.html$|[a-z0-9-]+\.html(?:[#?].*)?$)/i', $val) !== 1) {
                    return $m[0];
                }
                $clean = ltrim($val, '/');
                return $m[1] . '=' . $m[2] . $prefix . $clean . $m[2];
            },
            $html
        ) ?? $html;

        return preg_replace_callback(
            '/\bsrcset=("|\')([^"\']+)\1/i',
            static function (array $m) use ($prefix): string {
                $parts = array_map(
                    static function (string $item) use ($prefix): string {
                        $trimmed = trim($item);
                        if ($trimmed === '') {
                            return $trimmed;
                        }
                        $chunks = preg_split('/\s+/', $trimmed, 2) ?: [];
                        $url = $chunks[0] ?? '';
                        $desc = isset($chunks[1]) ? ' ' . $chunks[1] : '';
                        if (preg_match('/^\/?(assets\/.+)$/i', $url, $um) === 1 && !str_starts_with($url, $prefix)) {
                            return $prefix . $um[1] . $desc;
                        }
                        return $trimmed;
                    },
                    explode(',', $m[2])
                );
                return 'srcset=' . $m[1] . implode(', ', $parts) . $m[1];
            },
            $html
        ) ?? $html;
    }

    private function mapSettingsByKey(array $settings): array
    {
        $map = [];
        foreach ($settings as $item) {
            if (is_array($item) && !empty($item['setting_key'])) {
                $map[(string) $item['setting_key']] = (string) ($item['setting_value'] ?? '');
            }
        }
        return $map;
    }

    /**
     * Resolve page-specific stylesheets from the actual public HTML templates and assets/css/pages/.
     * Never hardcodes a parallel page map or injects unrelated page stylesheets.
     *
     * @return list<string>
     */
    public function resolvePageStylesheetHrefs(string $slugRaw, bool $hasCarousel = false): array
    {
        $projectRoot = realpath(dirname(__DIR__, 3));
        if ($projectRoot === false || !is_dir($projectRoot)) {
            return [];
        }

        $pagesCssDir = realpath($projectRoot . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'css' . DIRECTORY_SEPARATOR . 'pages');
        if ($pagesCssDir === false || !is_dir($pagesCssDir)) {
            return [];
        }

        $slug = strtolower(trim($slugRaw));
        if (str_ends_with($slug, '.html')) {
            $slug = substr($slug, 0, -5);
        }
        $slug = ltrim($slug, '/');

        $hrefs = [];
        $validSlug = ($slug !== '' && preg_match('/^[a-z0-9][a-z0-9_-]*$/', $slug) === 1);

        if ($validSlug || $slug === '') {
            $htmlSlug = ($slug === '' || $slug === 'home') ? 'index' : $slug;
            $htmlCandidate = $projectRoot . DIRECTORY_SEPARATOR . $htmlSlug . '.html';
            $realHtml = realpath($htmlCandidate);
            if (
                $realHtml !== false
                && dirname($realHtml) === $projectRoot
                && is_file($realHtml)
            ) {
                $headSnippet = @file_get_contents($realHtml, false, null, 0, 8192);
                if (is_string($headSnippet) && preg_match_all(
                    '/<link\b[^>]*\bhref=["\'](\/?assets\/css\/pages\/([a-z0-9][a-z0-9_-]*\.css))["\'][^>]*>/i',
                    $headSnippet,
                    $matches,
                    PREG_SET_ORDER
                )) {
                    foreach ($matches as $match) {
                        $cssFile = $match[2];
                        $realCss = realpath($pagesCssDir . DIRECTORY_SEPARATOR . $cssFile);
                        if (
                            $realCss !== false
                            && str_starts_with($realCss, $pagesCssDir . DIRECTORY_SEPARATOR)
                            && is_file($realCss)
                        ) {
                            $hrefs[] = '/assets/css/pages/' . $cssFile;
                        }
                    }
                }
            }

            if ($hrefs === [] && $validSlug) {
                $cssBase = $slug === 'index' ? 'home' : $slug;
                $realCss = realpath($pagesCssDir . DIRECTORY_SEPARATOR . $cssBase . '.css');
                if (
                    $realCss !== false
                    && str_starts_with($realCss, $pagesCssDir . DIRECTORY_SEPARATOR)
                    && is_file($realCss)
                ) {
                    $hrefs[] = '/assets/css/pages/' . $cssBase . '.css';
                }
            }
        }

        if ($hrefs === [] && $hasCarousel) {
            $homeCss = realpath($pagesCssDir . DIRECTORY_SEPARATOR . 'home.css');
            if ($homeCss !== false && is_file($homeCss)) {
                $hrefs[] = '/assets/css/pages/home.css';
            }
        }

        return array_values(array_unique($hrefs));
    }

    private function renderPageCssTags(string $slugRaw, bool $hasCarousel): string
    {
        $tags = '';
        foreach ($this->resolvePageStylesheetHrefs($slugRaw, $hasCarousel) as $href) {
            $safeHref = htmlspecialchars($href, ENT_QUOTES, 'UTF-8');
            $tags .= "\n  <link rel=\"stylesheet\" href=\"{$safeHref}\">";
        }

        return $tags;
    }

    private function renderDesignTokenStylesheetTag(array $designTokens, bool $forStaticRelease = false): string
    {
        $declarations = CmsDesignSettingsService::sanitizeTokenDeclarations($designTokens);
        if ($declarations === []) {
            return '';
        }

        if ($forStaticRelease) {
            return "\n  <link rel=\"stylesheet\" id=\"cms-design-tokens\" href=\"/assets/css/cms-tokens.css\">";
        }

        return "\n  <link rel=\"stylesheet\" id=\"cms-design-tokens\" href=\"/api/v1/admin/cms/design-tokens.php?format=css\">";
    }

    /**
     * @param list<array<string, mixed>> $serviceCatalogue
     * @return list<array<string, mixed>>
     */
    private function loadSafeServiceCatalogue(array $serviceCatalogue): array
    {
        if ($serviceCatalogue !== []) {
            return $serviceCatalogue;
        }
        if ($this->serviceRepository !== null) {
            try {
                $rows = $this->serviceRepository->listAll();
                if ($rows !== []) {
                    return $rows;
                }
            } catch (Throwable) {
                // Fall back to default approved catalogue when services table is unavailable in synthetic tests.
            }
        }
        $defaults = [];
        $order = 1;
        foreach (DomainCatalog::APPROVED_SERVICES as $slug => $name) {
            $defaults[] = [
                'id' => $order,
                'slug' => $slug,
                'name' => $name,
                'display_order' => $order,
                'is_active' => true,
            ];
            $order++;
        }
        return $defaults;
    }

    public function renderHeroCarouselMarkup(array $content, array $mediaMap = []): string
    {
        return $this->renderComponent('hero_carousel', $content, $mediaMap);
    }

    private function renderComponent(string $type, array $content, array $mediaMap = [], array $serviceCatalogue = []): string
    {
        $type = CmsComponentRegistry::normalizeType($type);

        if ($type === 'hero') {
            $heading = htmlspecialchars((string) ($content['heading'] ?? ''), ENT_QUOTES, 'UTF-8');
            $subheading = htmlspecialchars((string) ($content['subheading'] ?? ''), ENT_QUOTES, 'UTF-8');
            $ctaText = htmlspecialchars((string) ($content['cta_text'] ?? ''), ENT_QUOTES, 'UTF-8');
            $rawCtaUrl = (string) ($content['cta_url'] ?? '');
            $ctaUrl = CmsInnerBannerService::isSafeUrl($rawCtaUrl)
                ? htmlspecialchars($rawCtaUrl, ENT_QUOTES, 'UTF-8')
                : '#';
            $description = $subheading !== '' ? "\n      <p class=\"c-hero__description\">{$subheading}</p>" : '';
            $actions = ($ctaText !== '' && $ctaUrl !== '#')
                ? "\n      <div class=\"c-hero__actions\"><a href=\"{$ctaUrl}\" class=\"c-btn c-btn--primary c-button c-button--primary\">{$ctaText}</a></div>"
                : '';
            return "\n<section class=\"c-hero c-hero--cms\">\n  <div class=\"c-hero__container l-container\">\n    <div class=\"c-hero__content\">\n      <h1 class=\"c-hero__title\">{$heading}</h1>{$description}{$actions}\n    </div>\n  </div>\n</section>";
        }

        if ($type === 'inner_banner') {
            $bannerService = new CmsInnerBannerService();
            $banner = $bannerService->resolvePageBanner(
                ['slug' => 'page', 'title' => $content['title'] ?? 'DGM Facility Services'],
                [['section_type' => 'inner_banner', 'content_json' => $content, 'is_enabled' => true]],
                $bannerService->resolveGlobalSettings([]),
                $mediaMap
            );
            return $banner !== null ? $bannerService->renderBannerHtml($banner) : '';
        }

        if ($type === 'contact_cta') {
            return $this->partials()->renderGlobalCta($content);
        }

        if ($type === 'hero_carousel') {
            $rawSlides = is_array($content['slides'] ?? null) ? $content['slides'] : [];
            $activeSlides = array_values(array_filter($rawSlides, static fn ($s) => ($s['is_active'] ?? true) !== false));
            $displaySlides = !empty($activeSlides) ? $activeSlides : $rawSlides;
            $allowedFocal = ['center', 'top', 'bottom', 'left', 'right', 'right-30', 'right-12', 'right-10', 'right-14'];
            $autoplay = ($content['autoplay'] ?? true) ? 'true' : 'false';
            $intervalMs = max(2000, ((int) ($content['interval_seconds'] ?? 5)) * 1000);
            $effect = in_array($content['transition_effect'] ?? '', ['slide', 'wipe', 'fade'], true)
                ? (string) $content['transition_effect']
                : 'slide';
            $duration = max(200, (int) ($content['transition_duration_ms'] ?? 700));
            $heading = htmlspecialchars((string) ($content['heading'] ?? 'DGM Facility Services'), ENT_QUOTES, 'UTF-8');
            $subtitle = htmlspecialchars((string) ($content['subtitle'] ?? 'One Call. DGM at Your Door'), ENT_QUOTES, 'UTF-8');
            $ctaText = htmlspecialchars((string) ($content['cta_text'] ?? 'Contact Us'), ENT_QUOTES, 'UTF-8');
            $ctaUrl = CmsInnerBannerService::isSafeUrl((string) ($content['cta_url'] ?? ''))
                ? htmlspecialchars((string) $content['cta_url'], ENT_QUOTES, 'UTF-8')
                : '/contact.html';

            $total = count($displaySlides);
            $slidesHtml = '';
            $dotsHtml = '';
            foreach ($displaySlides as $idx => $s) {
                $isActive = $idx === 0;
                $humanIdx = $idx + 1;
                $mediaId = $s['media_id'] ?? $s['image_id'] ?? null;
                $imgPath = trim((string) ($s['image_path'] ?? ''));
                $altRaw = trim((string) ($s['alt_text'] ?? ''));
                if ($mediaId !== null && is_numeric($mediaId) && isset($mediaMap[(int) $mediaId])) {
                    $m = $mediaMap[(int) $mediaId];
                    if ($imgPath === '') {
                        $imgPath = (string) ($m['file_path'] ?? '/api/v1/media/serve.php?id=' . (int) $mediaId);
                    }
                    if ($altRaw === '' && !empty($m['alt_text'])) {
                        $altRaw = (string) $m['alt_text'];
                    }
                }
                if ($imgPath === '' || !CmsInnerBannerService::isSafeUrl($imgPath)) {
                    $imgPath = '/assets/images/hero/herobanner' . (($idx % 5) + 1) . '.png';
                }
                $safeImg = htmlspecialchars($imgPath, ENT_QUOTES, 'UTF-8');
                $safeAlt = htmlspecialchars($altRaw !== '' ? $altRaw : "DGM Facility Services maintenance banner {$humanIdx}", ENT_QUOTES, 'UTF-8');
                $focal = in_array($s['focal_position'] ?? '', $allowedFocal, true) ? (string) $s['focal_position'] : 'right-30';
                $imgClass = ($idx === 0 ? 'p-hero__img c-hero-carousel__img' : 'c-hero-carousel__img') . ' c-hero-carousel__img--pos-' . $focal;
                $slideClass = $isActive ? 'c-hero-carousel__slide is-active' : 'c-hero-carousel__slide';
                $ariaHidden = $isActive ? 'false' : 'true';
                $hidden = $isActive ? '' : ' hidden';
                $loadAttrs = $idx === 0 ? 'loading="eager" fetchpriority="high"' : 'loading="lazy" decoding="async"';

                $slidesHtml .= <<<HTML
        <article class="{$slideClass}" data-carousel-slide="{$idx}" role="group" aria-roledescription="slide" aria-label="{$humanIdx} of {$total}: {$safeAlt}" aria-hidden="{$ariaHidden}"{$hidden}>
          <img class="{$imgClass}" src="{$safeImg}" alt="{$safeAlt}" width="1200" height="400" {$loadAttrs}>
        </article>

HTML;
                $dotClass = $isActive ? 'c-hero-carousel__dot is-active' : 'c-hero-carousel__dot';
                $selected = $isActive ? 'true' : 'false';
                $tabIndex = $isActive ? '0' : '-1';
                $dotsHtml .= "        <button type=\"button\" role=\"tab\" class=\"{$dotClass}\" data-carousel-dot=\"{$idx}\" aria-selected=\"{$selected}\" aria-label=\"Slide {$humanIdx} of {$total}: {$safeAlt}\" tabindex=\"{$tabIndex}\"></button>\n";
            }

            return <<<HTML
<section class="p-hero p-hero--fullscreen" aria-label="Featured Facility Maintenance Services">
  <div class="c-hero-carousel" data-carousel data-autoplay="{$autoplay}" data-interval="{$intervalMs}" data-transition-effect="{$effect}" data-transition-duration="{$duration}" role="region" aria-roledescription="carousel" aria-label="Featured Facility Maintenance Services">
    <div class="c-hero-carousel__viewport">
      <div class="c-hero-carousel__track" data-carousel-track>
{$slidesHtml}      </div>
      <div class="c-hero-carousel__scrim" aria-hidden="true"></div>
      <div class="c-hero-carousel__content">
        <div class="c-hero-carousel__content-inner">
          <h1 id="hero-heading" class="c-hero-carousel__title">{$heading}</h1>
          <p class="c-hero-carousel__subtitle">{$subtitle}</p>
          <div class="c-hero-carousel__actions">
            <a href="{$ctaUrl}" class="c-btn c-btn--primary c-hero-carousel__cta">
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

        if ($type === 'services_grid') {
            $title = htmlspecialchars((string) ($content['title'] ?? 'Our Property Maintenance Services'), ENT_QUOTES, 'UTF-8');
            $subtitle = htmlspecialchars((string) ($content['subtitle'] ?? ''), ENT_QUOTES, 'UTF-8');
            $lead = $subtitle !== '' ? "\n      <p class=\"c-section-header__lead t-lead\">{$subtitle}</p>" : '';
            $resolved = $this->loadSafeServiceCatalogue($serviceCatalogue);
            usort(
                $resolved,
                static fn (array $a, array $b): int => ((int) ($a['display_order'] ?? 0)) <=> ((int) ($b['display_order'] ?? 0))
            );
            $cardsHtml = '';
            foreach ($resolved as $svc) {
                $isActive = ($svc['is_active'] ?? true) === true || ($svc['is_active'] ?? 0) === 1;
                if (!$isActive) {
                    continue;
                }
                $svcSlug = (string) ($svc['slug'] ?? '');
                $meta = DomainCatalog::APPROVED_SERVICE_META[$svcSlug] ?? null;
                if ($meta === null) {
                    continue;
                }
                $safeSlug = htmlspecialchars($svcSlug, ENT_QUOTES, 'UTF-8');
                $safeName = htmlspecialchars((string) ($svc['name'] ?? $meta['name']), ENT_QUOTES, 'UTF-8');
                $safeImg = htmlspecialchars($meta['image'], ENT_QUOTES, 'UTF-8');
                $safeAlt = htmlspecialchars($meta['alt'], ENT_QUOTES, 'UTF-8');
                $safeIcon = htmlspecialchars($meta['icon'], ENT_QUOTES, 'UTF-8');
                $safeDesc = htmlspecialchars($meta['desc'], ENT_QUOTES, 'UTF-8');
                $safeHref = htmlspecialchars('/' . ltrim($meta['url'], '/'), ENT_QUOTES, 'UTF-8');
                $cardsHtml .= <<<HTML
      <li class="c-catalog-card" data-service-slug="{$safeSlug}">
        <div class="c-catalog-card__media">
          <img class="c-catalog-card__img" src="{$safeImg}" alt="{$safeAlt}" width="800" height="500" loading="lazy" decoding="async">
        </div>
        <div class="c-catalog-card__body">
          <div class="c-catalog-card__head">
            <span class="c-catalog-card__icon" aria-hidden="true">
              <svg class="c-icon"><use href="/assets/icons/lucide-sprite.svg#{$safeIcon}"></use></svg>
            </span>
            <h3 class="c-catalog-card__title">{$safeName}</h3>
          </div>
          <p class="c-catalog-card__desc">{$safeDesc}</p>
          <div class="c-catalog-card__footer">
            <a class="c-catalog-card__link" href="{$safeHref}">
              <span>Explore {$safeName}</span>
              <svg class="c-icon c-icon--sm" aria-hidden="true" focusable="false">
                <use href="/assets/icons/lucide-sprite.svg#icon-arrow-right"></use>
              </svg>
            </a>
          </div>
        </div>
      </li>

HTML;
            }
            $gridHtml = $cardsHtml !== ''
                ? "<ul class=\"l-service-grid\" data-reveal>\n{$cardsHtml}    </ul>"
                : "<p class=\"t-body\">Service catalogue entries are currently paused. Please <a href=\"/contact.html\">contact our team</a> for general property maintenance enquiries.</p>";
            return "\n<section class=\"c-services-overview l-section\">\n  <div class=\"l-container\">\n    <div class=\"c-section-header\">\n      <h2 class=\"c-section-header__title\">{$title}</h2>{$lead}\n    </div>\n    {$gridHtml}\n  </div>\n</section>";
        }

        if ($type === 'features_list') {
            $title = htmlspecialchars((string) ($content['title'] ?? 'Key Features'), ENT_QUOTES, 'UTF-8');
            $itemsHtml = '';
            foreach (is_array($content['items'] ?? null) ? $content['items'] : [] as $item) {
                $itemTitleRaw = is_string($item)
                    ? $item
                    : (is_array($item) ? (string) ($item['title'] ?? '') : '');
                $itemDescriptionRaw = is_array($item) ? (string) ($item['description'] ?? '') : '';
                $itemTitle = htmlspecialchars($itemTitleRaw, ENT_QUOTES, 'UTF-8');
                $itemDescription = htmlspecialchars($itemDescriptionRaw, ENT_QUOTES, 'UTF-8');
                $description = $itemDescription !== '' ? "\n        <p class=\"c-features-list__item-desc\">{$itemDescription}</p>" : '';
                $itemsHtml .= "\n      <li class=\"c-features-list__item\">\n        <h3 class=\"c-features-list__item-title\">{$itemTitle}</h3>{$description}\n      </li>";
            }
            return "\n<section class=\"c-features-list l-section\">\n  <div class=\"l-container\">\n    <h2 class=\"c-features-list__heading\">{$title}</h2>\n    <ul class=\"c-features-list__grid\">{$itemsHtml}\n    </ul>\n  </div>\n</section>";
        }

        if ($type === 'text_block') {
            $rawHeading = (string) ($content['heading'] ?? '');
            $heading = $rawHeading !== ''
                ? "\n    <h2 class=\"c-text-block__heading\">" . htmlspecialchars($rawHeading, ENT_QUOTES, 'UTF-8') . '</h2>'
                : '';
            $safeContent = htmlspecialchars((string) ($content['content'] ?? ''), ENT_QUOTES, 'UTF-8');
            $safeContent = preg_replace('/\n\n+/', '</p><p>', $safeContent) ?? $safeContent;
            $safeContent = str_replace("\n", '<br>', $safeContent);
            return "\n<section class=\"c-text-block l-section\">\n  <div class=\"l-container\">{$heading}\n    <div class=\"c-text-block__body\">\n      <p>{$safeContent}</p>\n    </div>\n  </div>\n</section>";
        }

        if ($type === 'faq_accordion') {
            $title = htmlspecialchars((string) ($content['title'] ?? 'Frequently Asked Questions'), ENT_QUOTES, 'UTF-8');
            $faqsHtml = '';
            foreach (is_array($content['faqs'] ?? null) ? $content['faqs'] : [] as $index => $faq) {
                $question = htmlspecialchars(is_array($faq) ? (string) ($faq['question'] ?? '') : '', ENT_QUOTES, 'UTF-8');
                $answer = htmlspecialchars(is_array($faq) ? (string) ($faq['answer'] ?? '') : '', ENT_QUOTES, 'UTF-8');
                $faqsHtml .= "\n      <div class=\"c-accordion__item\">\n        <button class=\"c-accordion__trigger\" aria-expanded=\"false\" id=\"faq-trigger-{$index}\">\n          <span>{$question}</span>\n        </button>\n        <div class=\"c-accordion__panel\" id=\"faq-panel-{$index}\" hidden>\n          <p>{$answer}</p>\n        </div>\n      </div>";
            }
            return "\n<section class=\"c-faq l-section\">\n  <div class=\"l-container\">\n    <h2 class=\"c-faq__heading\">{$title}</h2>\n    <div class=\"c-accordion\">{$faqsHtml}\n    </div>\n  </div>\n</section>";
        }

        return "\n<!-- Unsupported component type: " . htmlspecialchars($type, ENT_QUOTES, 'UTF-8') . " -->\n";
    }
}
