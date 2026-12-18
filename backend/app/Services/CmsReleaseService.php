<?php declare(strict_types=1);

namespace App\Services;

use App\Config\DomainCatalog;
use App\Repositories\CmsMediaRepository;
use App\Repositories\CmsNavigationRepository;
use App\Repositories\CmsPageRepository;
use App\Repositories\CmsSectionRepository;
use App\Repositories\CmsSettingsRepository;
use App\Repositories\ServiceRepository;
use RuntimeException;
use Throwable;

final class CmsReleaseService
{
    private readonly string $projectRoot;
    private readonly string $distDirectory;
    private readonly string $lockDirectory;
    private readonly SharedPartialRenderer $partials;

    public function __construct(
        private readonly CmsPageRepository $pageRepository,
        private readonly CmsSectionRepository $sectionRepository,
        private readonly CmsNavigationRepository $navigationRepository,
        private readonly CmsMediaRepository $mediaRepository,
        private readonly CmsSettingsRepository $settingsRepository,
        private readonly CmsPageService $pageService,
        private readonly CmsPublishingPreviewService $previewService,
        ?string $projectRoot = null,
        ?string $distDirectory = null,
        ?string $lockDirectory = null,
        private readonly ?ServiceRepository $serviceRepository = null,
    ) {
        $resolvedRoot = realpath($projectRoot ?? dirname(__DIR__, 3));
        if ($resolvedRoot === false || !is_dir($resolvedRoot)) {
            throw new RuntimeException('CMS release project root is unavailable.');
        }
        $this->projectRoot = $resolvedRoot;
        $this->distDirectory = $distDirectory ?? ($resolvedRoot . DIRECTORY_SEPARATOR . 'dist');
        $this->lockDirectory = $lockDirectory ?? ($resolvedRoot . DIRECTORY_SEPARATOR . 'backend' . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'cms-preview');
        $this->partials = new SharedPartialRenderer($resolvedRoot . DIRECTORY_SEPARATOR . 'components');
    }

    /**
     * Synchronize an already-deployed dist/ release via the single staged publishing pipeline.
     * Returns null without creating dist/ if no public release has been deployed yet.
     *
     * @return array{page_id:int,status:string,dist_directory:string,built_pages:int,generated_pages:list<string>,release_id:string}|null
     */
    public function syncIfDeployed(): ?array
    {
        if (!is_dir($this->distDirectory)) {
            return null;
        }
        return $this->syncRelease();
    }

    /**
     * Synchronize the full public release with the current database state using the single staged pipeline.
     *
     * @return array{page_id:int,status:string,dist_directory:string,built_pages:int,generated_pages:list<string>,release_id:string}
     */
    public function syncRelease(): array
    {
        $releasePlan = $this->buildReleasePlan(0, 'published');
        return $this->executeRelease(0, 'sync', $releasePlan, null);
    }

    /**
     * @return array{page_id:int,status:string,dist_directory:string,built_pages:int,generated_pages:list<string>,release_id:string}
     */
    public function deleteAndRelease(int $pageId, int $adminId): array
    {
        $page = $this->pageRepository->findById($pageId);
        if ($page === null) {
            throw new \InvalidArgumentException("Page ID {$pageId} not found.");
        }
        if (in_array($page->slug, CmsPageService::CORE_PUBLIC_SLUGS, true)) {
            throw new \InvalidArgumentException("Core public page '{$page->slug}' is protected and cannot be deleted.");
        }

        $releasePlan = $this->buildReleasePlan($pageId, 'draft', $pageId);
        return $this->executeRelease(
            $pageId,
            'deleted',
            $releasePlan,
            function () use ($pageId, $adminId): void {
                if (!$this->pageService->deletePage($pageId, $adminId)) {
                    throw new RuntimeException('Page deletion could not be completed.');
                }
            },
            $page->slug
        );
    }

    /**
     * @return array{page_id:int,status:string,dist_directory:string,built_pages:int,generated_pages:list<string>,release_id:string}
     */
    public function releaseStatus(int $pageId, int $adminId, string $status): array
    {
        if (!in_array($status, ['draft', 'published', 'archived'], true)) {
            throw new \InvalidArgumentException('Release status must be draft, published, or archived.');
        }

        $page = $this->pageRepository->findById($pageId);
        if ($page === null) {
            throw new \InvalidArgumentException("Page ID {$pageId} not found.");
        }

        CmsPageService::validatePageFields([
            'title' => $page->title,
            'slug' => $page->slug,
            'template' => $page->template,
            'status' => $status,
            'nav_visible' => $page->navVisible ? 1 : 0,
            'nav_order' => $page->navOrder,
            'seo_title' => $page->seoTitle,
            'seo_description' => $page->seoDescription,
            'og_image_id' => $page->ogImageId,
        ]);

        $releasePlan = $this->buildReleasePlan($pageId, $status);
        return $this->executeRelease(
            $pageId,
            $status,
            $releasePlan,
            function () use ($pageId, $page, $status, $adminId): void {
                $updateSucceeded = $this->pageService->updatePageSections(
                    $pageId,
                    array_merge($page->toArray(), [
                        'status' => $status,
                    ]),
                    null,
                    $adminId
                );
                if (!$updateSucceeded) {
                    throw new RuntimeException('Page status could not be persisted after the static release.');
                }
            }
        );
    }

    /**
     * Unified staged build, verification, promotion, persistence, and rollback pipeline.
     *
     * @param array<string, mixed> $releasePlan
     * @return array{page_id:int,status:string,dist_directory:string,built_pages:int,generated_pages:list<string>,release_id:string}
     */
    private function executeRelease(
        int $pageId,
        string $resultStatus,
        array $releasePlan,
        ?callable $postPromoteMutation = null,
        ?string $deletedSlug = null
    ): array {
        $lock = $this->acquireLock();
        $releaseId = bin2hex(random_bytes(8));
        $stagingDirectory = $this->projectRoot . DIRECTORY_SEPARATOR . '.cms-release-' . $releaseId;
        $rollbackParent = dirname($this->distDirectory);
        if (!is_dir($rollbackParent) && !@mkdir($rollbackParent, 0755, true) && !is_dir($rollbackParent)) {
            $rollbackParent = $this->projectRoot;
        }
        $rollbackDirectory = $rollbackParent . DIRECTORY_SEPARATOR . '.cms-dist-rollback-' . $releaseId;
        $promoted = false;

        try {
            $buildResult = $this->buildStaticRelease($stagingDirectory);
            if ($deletedSlug !== null && $deletedSlug !== '') {
                $deletedFilename = self::slugToFilename($deletedSlug);
                $deletedOutput = $stagingDirectory . DIRECTORY_SEPARATOR . $deletedFilename;
                if (is_file($deletedOutput) && !unlink($deletedOutput)) {
                    throw new RuntimeException("Could not remove deleted page '{$deletedFilename}' from the staged release.");
                }
            }

            $generatedPages = $this->renderPublishedPages($stagingDirectory, $releasePlan);
            $this->verifyRelease($stagingDirectory, $generatedPages, $releasePlan);
            $this->promoteStagingDirectory($stagingDirectory, $rollbackDirectory);
            $promoted = true;

            if ($postPromoteMutation !== null) {
                $postPromoteMutation();
            }

            if (is_dir($rollbackDirectory)) {
                $this->deleteDirectory($rollbackDirectory);
            }

            return [
                'page_id' => $pageId,
                'status' => $resultStatus,
                'dist_directory' => $this->distDirectory,
                'built_pages' => (int) ($buildResult['builtFilesCount'] ?? 0),
                'generated_pages' => $generatedPages,
                'release_id' => $releaseId,
            ];
        } catch (Throwable $exception) {
            if ($promoted && is_dir($rollbackDirectory)) {
                $this->restoreDist($rollbackDirectory);
            }
            if (is_dir($stagingDirectory)) {
                $this->deleteDirectory($stagingDirectory);
            }
            if (is_dir($rollbackDirectory) && !$promoted) {
                $this->deleteDirectory($rollbackDirectory);
            }
            throw $exception;
        } finally {
            if (is_resource($lock)) {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
        }
    }

    /**
     * @return array{
     *   pages:list<array<string,mixed>>,
     *   generated_slugs:list<string>,
     *   excluded_slugs:list<string>,
     *   inactive_service_slugs:list<string>,
     *   service_catalogue:list<array<string,mixed>>
     * }
     */
    private function buildReleasePlan(int $pageId, string $targetStatus, int $excludePageId = 0): array
    {
        $allPages = $this->pageRepository->listAll();
        $allPageArrays = array_map(static fn ($page): array => $page->toArray(), $allPages);

        $serviceCatalogue = $this->loadSafeServiceCatalogue();
        $inactiveServiceSlugs = [];
        foreach ($serviceCatalogue as $svc) {
            if (($svc['is_active'] ?? true) !== true && ($svc['is_active'] ?? 0) !== 1) {
                $inactiveServiceSlugs[] = (string) ($svc['slug'] ?? '');
            }
        }
        $inactiveServiceSlugs = array_values(array_filter(array_unique($inactiveServiceSlugs)));

        $releasePages = [];
        $generatedSlugs = [];
        $excludedSlugs = $inactiveServiceSlugs;

        foreach ($allPages as $page) {
            $slug = (string) $page->slug;
            if ((int) $page->id === $excludePageId) {
                $excludedSlugs[] = $slug;
                continue;
            }
            $effectiveStatus = ((int) $page->id === $pageId) ? $targetStatus : $page->status;
            if ($effectiveStatus !== 'published') {
                $excludedSlugs[] = $slug;
                continue;
            }
            if (in_array($slug, $inactiveServiceSlugs, true)) {
                $excludedSlugs[] = $slug;
                continue;
            }

            $pageData = array_merge(
                $page->toArray(),
                $this->settingsRepository->getPageSeoMetadata((int) $page->id)
            );
            $pageData['status'] = 'published';

            $sections = array_map(
                static fn ($section): array => [
                    'id' => $section->id,
                    'section_type' => $section->sectionType,
                    'sort_order' => $section->sortOrder,
                    'is_enabled' => $section->isEnabled,
                    'background_variant' => $section->backgroundVariant,
                    'content_json' => json_decode($section->contentJson, true) ?: [],
                ],
                $this->sectionRepository->listByPageId((int) $page->id)
            );

            CmsPageService::validatePageFields([
                'title' => $page->title,
                'slug' => $page->slug,
                'template' => $page->template,
                'status' => 'published',
                'nav_visible' => $page->navVisible ? 1 : 0,
                'nav_order' => $page->navOrder,
                'seo_title' => $page->seoTitle,
                'seo_description' => $page->seoDescription,
                'og_image_id' => $page->ogImageId,
            ]);
            CmsPageService::validateSectionList($sections);

            $seoErrors = CmsSeoValidationService::validatePageSeo($pageData, $allPageArrays);
            if ($seoErrors !== []) {
                throw new \InvalidArgumentException(
                    "Cannot publish '{$page->slug}': " . implode(' ', $seoErrors)
                );
            }

            $releasePages[] = [
                'page' => $pageData,
                'sections' => $sections,
            ];
            $generatedSlugs[] = $slug;
        }

        return [
            'pages' => $releasePages,
            'generated_slugs' => array_values(array_unique($generatedSlugs)),
            'excluded_slugs' => array_values(array_unique($excludedSlugs)),
            'inactive_service_slugs' => $inactiveServiceSlugs,
            'service_catalogue' => $serviceCatalogue,
        ];
    }

    /** @return array<string,mixed> */
    private function buildStaticRelease(string $stagingDirectory): array
    {
        $command = [
            $this->resolvePhpCliBinary(),
            $this->projectRoot . DIRECTORY_SEPARATOR . 'scripts' . DIRECTORY_SEPARATOR . 'build.php',
            '--root=' . $this->projectRoot,
            '--output=' . $stagingDirectory,
            '--json',
        ];

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $process = proc_open($command, $descriptors, $pipes, $this->projectRoot);
        if (!is_resource($process)) {
            throw new RuntimeException('Could not start the static site builder.');
        }
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);

        if ($exitCode !== 0) {
            $message = trim($stderr !== false ? $stderr : '');
            throw new RuntimeException(
                $message !== '' ? "Static build failed: {$message}" : 'Static build failed with no error detail.'
            );
        }

        $decoded = is_string($stdout) ? json_decode($stdout, true) : null;
        if (!is_array($decoded)) {
            throw new RuntimeException('Static build returned an invalid JSON build result.');
        }

        return [
            'builtFilesCount' => count($decoded['builtFiles'] ?? []),
            'copiedStylesCount' => count($decoded['copiedStyles'] ?? []),
        ];
    }

    private function resolvePhpCliBinary(): string
    {
        if (PHP_SAPI === 'cli') {
            return PHP_BINARY;
        }

        $currentBinary = PHP_BINARY;
        if (in_array(strtolower(basename($currentBinary)), ['php', 'php.exe'], true) && is_file($currentBinary)) {
            return $currentBinary;
        }

        $executableName = PHP_OS_FAMILY === 'Windows' ? 'php.exe' : 'php';
        $candidates = [];
        $loadedIni = php_ini_loaded_file();
        if (is_string($loadedIni) && $loadedIni !== '') {
            $candidates[] = dirname($loadedIni) . DIRECTORY_SEPARATOR . $executableName;
        }
        $candidates[] = PHP_BINDIR . DIRECTORY_SEPARATOR . $executableName;

        foreach (array_unique($candidates) as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        throw new RuntimeException('Could not locate the PHP CLI executable required for static publishing.');
    }

    /**
     * @param array<string, mixed> $releasePlan
     * @return list<string>
     */
    private function renderPublishedPages(string $stagingDirectory, array $releasePlan): array
    {
        $settings = array_map(
            static fn ($setting): array => $setting->toArray(),
            $this->settingsRepository->getAllSettings()
        );
        $media = array_map(
            static fn ($item): array => $item->toArray(),
            $this->mediaRepository->listAll()
        );
        $tokens = array_map(
            static fn ($token): array => $token->toArray(),
            $this->settingsRepository->getAllDesignTokens()
        );
        $navigationMenus = [];
        foreach ($this->navigationRepository->listMenus() as $menu) {
            $menuArray = $menu->toArray();
            $items = $menu->id !== null ? $this->navigationRepository->getNavigationItemsForMenu((int) $menu->id) : [];
            $menuArray['items'] = array_map(static fn ($item): array => $item->toArray(), $items);
            $navigationMenus[] = $menuArray;
        }
        $footerColumns = [];
        foreach ($this->navigationRepository->getFooterStructure() as $group) {
            $column = $group['column']->toArray();
            $column['links'] = array_map(static fn ($link): array => $link->toArray(), $group['links']);
            $footerColumns[] = $column;
        }

        $serviceCatalogue = is_array($releasePlan['service_catalogue'] ?? null)
            ? $releasePlan['service_catalogue']
            : $this->loadSafeServiceCatalogue();
        $excludedSlugs = is_array($releasePlan['excluded_slugs'] ?? null)
            ? $releasePlan['excluded_slugs']
            : [];
        $inactiveServiceSlugs = is_array($releasePlan['inactive_service_slugs'] ?? null)
            ? $releasePlan['inactive_service_slugs']
            : [];

        // Remove unpublished/archived core pages and disabled service pages from staged static output.
        foreach ($excludedSlugs as $excludedSlug) {
            $excludedFile = $stagingDirectory . DIRECTORY_SEPARATOR . self::slugToFilename((string) $excludedSlug);
            if (is_file($excludedFile) && !unlink($excludedFile)) {
                throw new RuntimeException("Could not remove unpublished page '{$excludedSlug}' from the staged release.");
            }
        }

        $generated = [];
        $tokenDeclarations = CmsDesignSettingsService::sanitizeTokenDeclarations($tokens);
        $tokenCss = '';
        if ($tokenDeclarations !== []) {
            $lines = [];
            foreach ($tokenDeclarations as $cssVariable => $value) {
                $lines[] = "  {$cssVariable}: {$value};";
            }
            $tokenCss = ":root {\n" . implode("\n", $lines) . "\n}\n";
        }
        $tokenCssPath = $stagingDirectory . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'css' . DIRECTORY_SEPARATOR . 'cms-tokens.css';
        if (!is_dir(dirname($tokenCssPath)) && !mkdir(dirname($tokenCssPath), 0755, true) && !is_dir(dirname($tokenCssPath))) {
            throw new RuntimeException('Could not create the generated CMS token stylesheet directory.');
        }
        if (file_put_contents($tokenCssPath, $tokenCss, LOCK_EX) === false) {
            throw new RuntimeException('Could not write the generated CMS token stylesheet.');
        }

        $settingsMap = $this->mapSettingsByKey($settings);
        $mediaMap = [];
        foreach ($media as $m) {
            if (is_array($m) && isset($m['id'])) {
                $mediaMap[(int) $m['id']] = $m;
            }
        }

        $publishedDbByFilename = [];
        foreach ($releasePlan['pages'] as $entry) {
            $page = $entry['page'];
            $slug = (string) $page['slug'];
            $filename = self::slugToFilename($slug);
            $outputPath = $stagingDirectory . DIRECTORY_SEPARATOR . $filename;
            $publishedDbByFilename[$filename] = $page;

            $isCoreSlug = in_array($slug, CmsPageService::CORE_PUBLIC_SLUGS, true);
            $hasBodySections = $this->hasCustomBodySections($slug, $entry['sections']);

            if ($isCoreSlug && is_file($outputPath) && !$hasBodySections) {
                $staticRaw = file_get_contents($outputPath);
                if (!is_string($staticRaw)) {
                    throw new RuntimeException("Could not read staged static core page '{$filename}'.");
                }
                $html = $this->synchronizeStaticCorePageHtml(
                    $staticRaw,
                    $page,
                    $entry['sections'],
                    $settings,
                    $settingsMap,
                    $mediaMap,
                    $navigationMenus,
                    $footerColumns,
                    $tokenDeclarations !== [],
                    $serviceCatalogue,
                    $excludedSlugs,
                    $inactiveServiceSlugs
                );
            } else {
                $html = $this->previewService->renderSnapshotPage(
                    $page,
                    $entry['sections'],
                    $settings,
                    $media,
                    $navigationMenus,
                    $footerColumns,
                    $tokens,
                    true,
                    $serviceCatalogue,
                    $excludedSlugs
                );
                $html = str_replace(
                    '/api/v1/admin/cms/design-tokens.php?format=css',
                    '/assets/css/cms-tokens.css',
                    $html
                );
                if ($tokenDeclarations !== [] && !str_contains($html, '/assets/css/cms-tokens.css')) {
                    $html = preg_replace('/<\/head>/i', "  <link rel=\"stylesheet\" id=\"cms-design-tokens\" href=\"/assets/css/cms-tokens.css\">\n</head>", $html, 1) ?? $html;
                }
            }

            if (str_contains($html, 'Unsupported component type:')) {
                throw new RuntimeException("Published page '{$page['slug']}' contains unsupported CMS components.");
            }

            if (file_put_contents($outputPath, $html, LOCK_EX) === false) {
                throw new RuntimeException("Could not write rendered public page '{$filename}'.");
            }
            $generated[] = $filename;
        }

        // Synchronize unseeded static root pages when CMS pages table does not contain every core slug.
        foreach (new \DirectoryIterator($stagingDirectory) as $entry) {
            if (!$entry->isFile() || strtolower($entry->getExtension()) !== 'html') {
                continue;
            }
            $fname = $entry->getFilename();
            if (isset($publishedDbByFilename[$fname])) {
                continue;
            }
            $slug = $fname === 'index.html' ? 'index' : preg_replace('/\.html$/i', '', $fname);
            if (!is_string($slug) || in_array($slug, $excludedSlugs, true)) {
                continue;
            }
            $staticRaw = file_get_contents($entry->getPathname());
            if (!is_string($staticRaw)) {
                continue;
            }
            $synced = $this->synchronizeStaticCorePageHtml(
                $staticRaw,
                ['slug' => $slug],
                [],
                $settings,
                $settingsMap,
                $mediaMap,
                $navigationMenus,
                $footerColumns,
                $tokenDeclarations !== [],
                $serviceCatalogue,
                $excludedSlugs,
                $inactiveServiceSlugs
            );
            if (file_put_contents($entry->getPathname(), $synced, LOCK_EX) === false) {
                throw new RuntimeException("Could not synchronize static release page '{$fname}'.");
            }
            $generated[] = $fname;
        }

        $this->writeReleaseSitemap($stagingDirectory, $publishedDbByFilename, $excludedSlugs);
        return array_values(array_unique($generated));
    }

    /**
     * @param array<string, mixed> $releasePlan
     * @param list<string> $generatedPages
     */
    private function verifyRelease(string $stagingDirectory, array $generatedPages, array $releasePlan = []): void
    {
        foreach ($generatedPages as $filename) {
            $path = $stagingDirectory . DIRECTORY_SEPARATOR . $filename;
            $html = is_file($path) ? file_get_contents($path) : false;
            if (!is_string($html) || !preg_match('/^\s*<!DOCTYPE html>/i', $html)) {
                throw new RuntimeException("Rendered release page '{$filename}' is missing a valid HTML document.");
            }
            if (str_contains($html, 'backend/storage') || str_contains($html, 'cms-build-data.json') || str_contains($html, 'build-manifest.json')) {
                throw new RuntimeException("Rendered release page '{$filename}' exposed private CMS output.");
            }
            if (preg_match('#(?:href|src)="[^"]*/backend/public/#i', $html) === 1) {
                throw new RuntimeException("Rendered release page '{$filename}' leaked an internal HTTP mount prefix.");
            }
        }

        $excludedSlugs = is_array($releasePlan['excluded_slugs'] ?? null) ? $releasePlan['excluded_slugs'] : [];
        foreach ($excludedSlugs as $excludedSlug) {
            $excludedFile = $stagingDirectory . DIRECTORY_SEPARATOR . self::slugToFilename((string) $excludedSlug);
            if (is_file($excludedFile)) {
                throw new RuntimeException("Unpublished or disabled page '{$excludedSlug}' must not be exposed in the staged release.");
            }
        }

        $sitemapPath = $stagingDirectory . DIRECTORY_SEPARATOR . 'sitemap.xml';
        if (!is_file($sitemapPath)) {
            throw new RuntimeException('Generated sitemap.xml is missing from the staged release.');
        }
        $sitemapXml = file_get_contents($sitemapPath);
        if (!is_string($sitemapXml) || !str_contains($sitemapXml, '<urlset')) {
            throw new RuntimeException('Generated sitemap.xml is invalid.');
        }
        if (str_contains($sitemapXml, '/404.html')) {
            throw new RuntimeException('Generated sitemap.xml must exclude 404.html.');
        }
    }

    private static function slugToFilename(string $slug): string
    {
        if ($slug === 'index') {
            return 'index.html';
        }
        if ($slug === '404') {
            return '404.html';
        }
        return $slug . '.html';
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function loadSafeServiceCatalogue(): array
    {
        if ($this->serviceRepository !== null) {
            try {
                $rows = $this->serviceRepository->listAll();
                if ($rows !== []) {
                    return $rows;
                }
            } catch (Throwable) {
                // Keep minimal unit tests working when the services table is omitted.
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

    /**
     * @param list<array<string, mixed>> $sections
     */
    private function hasCustomBodySections(string $slug, array $sections): bool
    {
        foreach ($sections as $section) {
            if (empty($section['is_enabled'])) {
                continue;
            }
            $type = CmsComponentRegistry::normalizeType((string) ($section['section_type'] ?? ''));
            if ($type === 'inner_banner') {
                continue;
            }
            if ($slug === 'index' && $type === 'hero_carousel') {
                continue;
            }
            return true;
        }
        return false;
    }

    /**
     * @param list<array<string, mixed>> $settings
     * @return array<string, string>
     */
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
     * @param array<string, mixed> $page
     * @param list<array<string, mixed>> $sections
     * @param list<array<string, mixed>> $settings
     * @param array<string, string> $settingsMap
     * @param array<int, array<string, mixed>> $mediaMap
     * @param list<array<string, mixed>> $navigationMenus
     * @param list<array<string, mixed>> $footerColumns
     * @param list<array<string, mixed>> $serviceCatalogue
     * @param list<string> $excludedSlugs
     * @param list<string> $inactiveServiceSlugs
     */
    private function synchronizeStaticCorePageHtml(
        string $html,
        array $page,
        array $sections,
        array $settings,
        array $settingsMap,
        array $mediaMap,
        array $navigationMenus,
        array $footerColumns,
        bool $hasDesignTokens,
        array $serviceCatalogue,
        array $excludedSlugs,
        array $inactiveServiceSlugs
    ): string {
        $slug = (string) ($page['slug'] ?? 'index');

        if ($hasDesignTokens && !str_contains($html, '/assets/css/cms-tokens.css')) {
            $tokenTag = "  <link rel=\"stylesheet\" id=\"cms-design-tokens\" href=\"/assets/css/cms-tokens.css\">\n";
            if (preg_match('/<script\b/i', $html) === 1) {
                $html = preg_replace('/(\s*<script\b)/i', "\n" . $tokenTag . '$1', $html, 1) ?? $html;
            } else {
                $html = preg_replace('/<\/head>/i', $tokenTag . "</head>", $html, 1) ?? $html;
            }
        }

        // Update topbar, header, and mobile navigation drawer while preserving rich page content.
        $renderedHeader = $this->partials->renderHeader($slug, $settingsMap, $navigationMenus, $serviceCatalogue, $excludedSlugs);
        $html = preg_replace(
            '/<a class="skip-link" href="#main-content">[\s\S]*?<\/aside>(?=\s*<main\b)/i',
            $renderedHeader,
            $html,
            1
        ) ?? $html;
        $html = preg_replace(
            '/<header\b(?=[^>]*\bid="navbar-container")[^>]*>[\s\S]*?<\/header>/i',
            $renderedHeader,
            $html,
            1
        ) ?? $html;

        // Update footer with connected business settings, dynamic columns, and active ordered services.
        $renderedFooter = $this->partials->renderFooter($settingsMap, $footerColumns, $serviceCatalogue, $excludedSlugs);
        $html = preg_replace(
            '/<footer\b(?=[^>]*\bclass="(?:c-footer|site-footer)")[^>]*>[\s\S]*?<\/footer>/i',
            $renderedFooter,
            $html,
            1
        ) ?? $html;

        // Synchronize SEO tags when DB metadata defines explicit values, without altering inline JSON-LD CSP hashes.
        $seoTitle = trim((string) ($page['seo_title'] ?? ''));
        if ($seoTitle !== '') {
            $safeTitle = htmlspecialchars($seoTitle, ENT_QUOTES, 'UTF-8');
            $html = preg_replace('/<title>[\s\S]*?<\/title>/i', "<title>{$safeTitle}</title>", $html, 1) ?? $html;
            $html = preg_replace(
                '/(<meta\b[^>]*\b(?:property="og:title"|name="twitter:title")[^>]*\bcontent=")[^"]*(")/i',
                '$1' . $safeTitle . '$2',
                $html
            ) ?? $html;
        }
        $seoDescription = trim((string) ($page['seo_description'] ?? ''));
        if ($seoDescription !== '') {
            $safeDesc = htmlspecialchars($seoDescription, ENT_QUOTES, 'UTF-8');
            $html = preg_replace(
                '/(<meta\b[^>]*\b(?:name="description"|property="og:description"|name="twitter:description")[^>]*\bcontent=")[^"]*(")/i',
                '$1' . $safeDesc . '$2',
                $html
            ) ?? $html;
        }
        $canonicalRaw = trim((string) ($page['canonical_url'] ?? ''));
        if ($canonicalRaw !== '' && CmsInnerBannerService::isSafeUrl($canonicalRaw)) {
            $canonicalResolved = str_starts_with($canonicalRaw, '/')
                ? 'https://dgmfacilityservices.com' . $canonicalRaw
                : $canonicalRaw;
            $safeCanon = htmlspecialchars($canonicalResolved, ENT_QUOTES, 'UTF-8');
            $html = preg_replace(
                '/(<link\b[^>]*\brel="canonical"[^>]*\bhref=")[^"]*(")/i',
                '$1' . $safeCanon . '$2',
                $html,
                1
            ) ?? $html;
            $html = preg_replace(
                '/(<meta\b[^>]*\bproperty="og:url"[^>]*\bcontent=")[^"]*(")/i',
                '$1' . $safeCanon . '$2',
                $html,
                1
            ) ?? $html;
        }
        $ogImageId = isset($page['og_image_id']) && is_numeric($page['og_image_id']) ? (int) $page['og_image_id'] : 0;
        if ($ogImageId > 0 && isset($mediaMap[$ogImageId])) {
            $safeOgImg = htmlspecialchars('https://dgmfacilityservices.com/api/v1/media/serve.php?id=' . $ogImageId, ENT_QUOTES, 'UTF-8');
            $html = preg_replace(
                '/(<meta\b[^>]*\b(?:property="og:image"|name="twitter:image")[^>]*\bcontent=")[^"]*(")/i',
                '$1' . $safeOgImg . '$2',
                $html
            ) ?? $html;
        }

        // Apply inner_banner overrides on non-home inner pages ONLY when explicitly configured in CMS.
        $hasInnerBannerOverride = $this->hasCustomInnerBannerConfig($sections, $settings);
        if ($hasInnerBannerOverride && $slug !== 'index' && $slug !== '404') {
            $bannerService = new CmsInnerBannerService();
            $resolvedBanner = $bannerService->resolvePageBanner(
                $page,
                $sections,
                $bannerService->resolveGlobalSettings($settings),
                $mediaMap
            );
            if ($resolvedBanner !== null) {
                $renderedBanner = $bannerService->renderBannerHtml($resolvedBanner);
                $renderedBanner = preg_replace('/\b(src|href)="\/(assets\/|index\.html|services\.html)/i', '$1="$2', $renderedBanner) ?? $renderedBanner;
                $html = preg_replace(
                    '/<section\b[^>]*\bdata-inner-banner\b[^>]*>[\s\S]*?<\/section>/i',
                    $renderedBanner,
                    $html,
                    1
                ) ?? $html;
            }
        }

        // Apply custom homepage hero_carousel section when configured on index.
        if ($slug === 'index') {
            foreach ($sections as $section) {
                if (!empty($section['is_enabled']) && CmsComponentRegistry::normalizeType((string) ($section['section_type'] ?? '')) === 'hero_carousel') {
                    $carouselHtml = $this->previewService->renderHeroCarouselMarkup((array) ($section['content_json'] ?? []), $mediaMap);
                    $carouselHtml = preg_replace('/\b(src|href)="\/(assets\/|contact\.html)/i', '$1="$2', $carouselHtml) ?? $carouselHtml;
                    $html = preg_replace(
                        '/<section\b[^>]*class="[^"]*\bp-hero\b[^"]*"[^>]*>[\s\S]*?<\/section>/i',
                        $carouselHtml,
                        $html,
                        1
                    ) ?? $html;
                    break;
                }
            }
        }

        // Synchronize service grids (`index.html`, `services.html`) with active order and disabled services.
        if ($serviceCatalogue !== [] && str_contains($html, 'class="l-service-grid"')) {
            $html = $this->synchronizeStaticServiceGrids($html, $serviceCatalogue);
        }

        // Prune related-service cards referencing disabled services or unpublished/deleted pages.
        if ($excludedSlugs !== [] && str_contains($html, 'c-related-card')) {
            $html = preg_replace_callback(
                '/<(li|article)\b[^>]*class="c-related-card"[\s\S]*?<\/\1>/i',
                static function (array $m) use ($excludedSlugs, $inactiveServiceSlugs): string {
                    if (preg_match('/href=("|\')([^"\']+)\1/i', $m[0], $hm) === 1) {
                        $path = preg_replace('/\.html$/i', '', ltrim(strtolower($hm[2]), '/')) ?? '';
                        if (in_array($path, $excludedSlugs, true) || in_array($path, $inactiveServiceSlugs, true)) {
                            return '';
                        }
                    }
                    return $m[0];
                },
                $html
            ) ?? $html;
        }

        return $html;
    }

    /**
     * @param list<array<string, mixed>> $sections
     * @param list<array<string, mixed>> $settings
     */
    private function hasCustomInnerBannerConfig(array $sections, array $settings): bool
    {
        foreach ($sections as $sec) {
            if (!empty($sec['is_enabled']) && CmsComponentRegistry::normalizeType((string) ($sec['section_type'] ?? '')) === 'inner_banner') {
                return true;
            }
        }
        foreach ($settings as $setting) {
            $key = (string) ($setting['setting_key'] ?? '');
            if (str_starts_with($key, 'inner_banner_')) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param list<array<string, mixed>> $serviceCatalogue
     */
    private function synchronizeStaticServiceGrids(string $html, array $serviceCatalogue): string
    {
        $sorted = $serviceCatalogue;
        usort(
            $sorted,
            static fn (array $a, array $b): int => ((int) ($a['display_order'] ?? 0)) <=> ((int) ($b['display_order'] ?? 0))
        );
        $activeSlugs = [];
        foreach ($sorted as $svc) {
            if (($svc['is_active'] ?? true) === true || ($svc['is_active'] ?? 0) === 1) {
                $activeSlugs[] = (string) ($svc['slug'] ?? '');
            }
        }

        return preg_replace_callback(
            '/(<ul class="l-service-grid"[^>]*>)([\s\S]*?)(<\/ul>)/i',
            static function (array $m) use ($activeSlugs): string {
                if (!preg_match_all('/<li\b[^>]*data-service-slug="([^"]+)"[\s\S]*?<\/li>/i', $m[2], $cards, PREG_SET_ORDER)) {
                    return $m[0];
                }
                $bySlug = [];
                foreach ($cards as $card) {
                    $bySlug[$card[1]] = '          ' . ltrim($card[0]);
                }
                $rendered = [];
                foreach ($activeSlugs as $slug) {
                    if (isset($bySlug[$slug])) {
                        $rendered[] = $bySlug[$slug];
                    }
                }
                return $m[1] . "\n" . implode("\n", $rendered) . "\n        " . $m[3];
            },
            $html
        ) ?? $html;
    }

    /**
     * @param array<string, array<string, mixed>> $publishedDbByFilename
     * @param list<string> $excludedSlugs
     */
    private function writeReleaseSitemap(string $stagingDirectory, array $publishedDbByFilename, array $excludedSlugs): void
    {
        $urls = [];
        $seen = [];

        $addUrl = static function (string $loc) use (&$urls, &$seen): void {
            if (!isset($seen[$loc])) {
                $seen[$loc] = true;
                $urls[] = $loc;
            }
        };

        $indexFirst = $stagingDirectory . DIRECTORY_SEPARATOR . 'index.html';
        if (is_file($indexFirst) && !in_array('index', $excludedSlugs, true)) {
            $addUrl('https://dgmfacilityservices.com/');
        }

        $rootFilenames = [];
        foreach (new \DirectoryIterator($stagingDirectory) as $entry) {
            if ($entry->isFile() && strtolower($entry->getExtension()) === 'html') {
                $rootFilenames[] = $entry->getFilename();
            }
        }
        sort($rootFilenames, SORT_STRING);

        foreach ($rootFilenames as $filename) {
            if ($filename === '404.html' || $filename === 'foundation-preview.html') {
                continue;
            }
            $slug = $filename === 'index.html' ? 'index' : (string) preg_replace('/\.html$/i', '', $filename);
            if (in_array($slug, $excludedSlugs, true)) {
                continue;
            }
            $page = $publishedDbByFilename[$filename] ?? null;
            if (is_array($page)) {
                $template = (string) ($page['template'] ?? 'default');
                if (in_array($template, ['error', 'debug'], true)) {
                    continue;
                }
                $robots = strtolower((string) ($page['robots_meta'] ?? 'index, follow'));
                if (str_contains($robots, 'noindex')) {
                    continue;
                }
                $canonicalRaw = trim((string) ($page['canonical_url'] ?? ''));
                if ($canonicalRaw !== '' && CmsInnerBannerService::isSafeUrl($canonicalRaw)) {
                    if (str_starts_with($canonicalRaw, '/')) {
                        $addUrl('https://dgmfacilityservices.com' . $canonicalRaw);
                        continue;
                    }
                    if (preg_match('/^https:\/\/(?:www\.)?dgmfacilityservices\.com\//i', $canonicalRaw) === 1) {
                        $addUrl($canonicalRaw);
                        continue;
                    }
                }
            }

            if ($slug === 'index') {
                $addUrl('https://dgmfacilityservices.com/');
            } else {
                $addUrl('https://dgmfacilityservices.com/' . rawurlencode($slug) . '.html');
            }
        }

        $lines = [
            '<?xml version="1.0" encoding="UTF-8"?>',
            '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">',
        ];
        foreach ($urls as $loc) {
            $lines[] = '  <url><loc>' . htmlspecialchars($loc, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</loc></url>';
        }
        $lines[] = '</urlset>';

        $sitemapPath = $stagingDirectory . DIRECTORY_SEPARATOR . 'sitemap.xml';
        if (file_put_contents($sitemapPath, implode("\n", $lines) . "\n", LOCK_EX) === false) {
            throw new RuntimeException('Could not write dynamic sitemap.xml in staged release.');
        }
    }

    private function acquireLock()
    {
        if (!is_dir($this->lockDirectory) && !mkdir($this->lockDirectory, 0755, true) && !is_dir($this->lockDirectory)) {
            throw new RuntimeException('Could not create the CMS release lock directory.');
        }
        $lockPath = rtrim($this->lockDirectory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . '.cms-publish.lock';
        $handle = fopen($lockPath, 'c');
        if (!is_resource($handle)) {
            throw new RuntimeException('Could not open the CMS publish lock.');
        }
        if (!flock($handle, LOCK_EX | LOCK_NB)) {
            fclose($handle);
            throw new RuntimeException('Another CMS publish operation is already in progress.');
        }
        return $handle;
    }

    private function promoteStagingDirectory(string $stagingDirectory, string $rollbackDirectory): void
    {
        if (!is_dir($stagingDirectory)) {
            throw new RuntimeException('The staged release directory is missing.');
        }
        if (is_link($this->distDirectory) || (is_dir($this->distDirectory) && !$this->isDirectoryWritable($this->distDirectory))) {
            throw new RuntimeException('The existing dist release is not a writable regular directory.');
        }

        if (is_dir($this->distDirectory)) {
            if (!$this->moveDirectory($this->distDirectory, $rollbackDirectory)) {
                throw new RuntimeException('Could not prepare the existing dist release for rollback.');
            }
        } elseif (file_exists($this->distDirectory) || is_link($this->distDirectory)) {
            throw new RuntimeException('The dist release path is not a regular directory.');
        }

        if (!$this->moveDirectory($stagingDirectory, $this->distDirectory)) {
            if (is_dir($rollbackDirectory) && !is_dir($this->distDirectory)) {
                $this->moveDirectory($rollbackDirectory, $this->distDirectory);
            }
            throw new RuntimeException('Could not promote the staged release.');
        }
    }

    private function isDirectoryWritable(string $directory): bool
    {
        if (is_writable($directory)) {
            return true;
        }
        // PHP's is_writable() on Windows directories ignores NTFS ACL write access; verify safely with a temp file.
        if (DIRECTORY_SEPARATOR === '\\') {
            $probe = rtrim($directory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . '.cms-write-probe-' . bin2hex(random_bytes(4));
            if (@file_put_contents($probe, '') !== false) {
                @unlink($probe);
                return true;
            }
        }
        return false;
    }

    private function restoreDist(string $rollbackDirectory): void
    {
        if (!is_dir($rollbackDirectory)) {
            return;
        }
        $failedDirectory = dirname($this->distDirectory) . DIRECTORY_SEPARATOR . '.cms-release-failed-' . bin2hex(random_bytes(8));
        if (is_dir($this->distDirectory)) {
            $this->moveDirectory($this->distDirectory, $failedDirectory);
        }
        if ($this->moveDirectory($rollbackDirectory, $this->distDirectory)) {
            if (is_dir($failedDirectory)) {
                $this->deleteDirectory($failedDirectory);
            }
            return;
        }
        throw new RuntimeException('Published release could not be persisted and the previous dist release could not be restored.');
    }

    private function moveDirectory(string $source, string $destination): bool
    {
        if (@rename($source, $destination)) {
            return true;
        }
        $parent = dirname($destination);
        if (!is_dir($parent) && !@mkdir($parent, 0755, true) && !is_dir($parent)) {
            return false;
        }
        $tempTarget = $parent . DIRECTORY_SEPARATOR . '.cms-move-' . bin2hex(random_bytes(6));
        try {
            $this->copyDirectoryRecursive($source, $tempTarget);
            if (!@rename($tempTarget, $destination)) {
                $this->deleteDirectory($tempTarget);
                return false;
            }
            $this->deleteDirectory($source);
            return true;
        } catch (Throwable) {
            if (is_dir($tempTarget)) {
                try {
                    $this->deleteDirectory($tempTarget);
                } catch (Throwable) {
                }
            }
            return false;
        }
    }

    private function copyDirectoryRecursive(string $source, string $destination): void
    {
        if (!is_dir($destination) && !mkdir($destination, 0755, true) && !is_dir($destination)) {
            throw new RuntimeException("Could not create directory '{$destination}'.");
        }
        $files = [];
        $dirs = [];
        $it = new \DirectoryIterator($source);
        foreach ($it as $entry) {
            if ($entry->isDot()) {
                continue;
            }
            $name = $entry->getFilename();
            if ($entry->isDir()) {
                $dirs[] = $name;
            } elseif ($entry->isFile()) {
                $files[] = $name;
            }
        }
        unset($it);

        foreach ($files as $name) {
            $from = $source . DIRECTORY_SEPARATOR . $name;
            $to = $destination . DIRECTORY_SEPARATOR . $name;
            if (!copy($from, $to)) {
                throw new RuntimeException("Could not copy '{$from}' to '{$to}'.");
            }
        }
        foreach ($dirs as $name) {
            $this->copyDirectoryRecursive($source . DIRECTORY_SEPARATOR . $name, $destination . DIRECTORY_SEPARATOR . $name);
        }
    }

    private function deleteDirectory(string $directory): void
    {
        if (!is_dir($directory) || is_link($directory)) {
            if (file_exists($directory) || is_link($directory)) {
                @unlink($directory);
            }
            return;
        }
        $files = [];
        $dirs = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $entry) {
            $path = $entry->getPathname();
            if ($entry->isLink() || $entry->isFile()) {
                $files[] = $path;
            } elseif ($entry->isDir()) {
                $dirs[] = $path;
            }
        }
        unset($iterator);
        gc_collect_cycles();

        foreach ($files as $file) {
            if (!@unlink($file) && file_exists($file)) {
                throw new RuntimeException("Could not remove release staging file '{$file}'.");
            }
        }
        foreach ($dirs as $dir) {
            $this->removeSingleDirWithRetry($dir);
        }
        $this->removeSingleDirWithRetry($directory);
    }

    private function removeSingleDirWithRetry(string $dir): void
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            if (@rmdir($dir) || !is_dir($dir)) {
                return;
            }
            usleep(20000);
        }
        throw new RuntimeException("Could not remove release staging directory '{$dir}'.");
    }
}
