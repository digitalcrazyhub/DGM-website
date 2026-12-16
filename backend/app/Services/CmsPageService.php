<?php declare(strict_types=1);

namespace App\Services;

use App\Config\DatabaseConfig;
use App\Models\CmsSection;
use App\Repositories\ActivityLogRepository;
use App\Repositories\CmsPageRepository;
use App\Repositories\CmsSectionRepository;
use App\Repositories\CmsSettingsRepository;
use App\Utils\TransactionRunner;
use InvalidArgumentException;
use JsonException;
use PDO;

final class CmsPageService
{
    /** @var list<string> */
    public const CORE_PUBLIC_SLUGS = [
        'index',
        'about',
        'services',
        'residential',
        'commercial',
        'maintenance-contracts',
        'gallery',
        'contact',
        'electrical-services',
        'plumbing-services',
        'ac-services',
        'deep-cleaning',
        'pest-control-services',
        'painting-services',
        'carpentry-services',
        'structural-repairs',
        'waterproofing-services',
        'privacy-policy',
        'terms',
        '404',
    ];

    public function __construct(
        private readonly CmsPageRepository $pageRepository,
        private readonly CmsSectionRepository $sectionRepository,
        private readonly CmsRevisionService $revisionService,
        private readonly ActivityLogRepository $activityLogRepository,
        private readonly DatabaseConfig $databaseConfig,
        private readonly ?PDO $pdo = null,
        private readonly ?CmsSettingsRepository $settingsRepository = null,
    ) {
    }

    public function createPageWithSections(array $pageData, array $sections, int $adminId): int
    {
        $pageData += ['template' => 'default', 'nav_visible' => 0, 'nav_order' => 0, 'status' => 'draft'];
        self::validatePageFields($pageData);
        $slug = trim($pageData['slug']);
        if ($slug === '') {
            throw new InvalidArgumentException("Page slug cannot be empty.");
        }

        $existing = $this->pageRepository->findBySlug($slug);
        if ($existing !== null) {
            throw new InvalidArgumentException("Page slug '{$slug}' already exists.");
        }

        self::validateSectionList($sections);

        return TransactionRunner::run($this->databaseConfig, function () use ($pageData, $sections, $adminId): int {
            $pageData['created_by'] = $adminId;
            $pageData['updated_by'] = $adminId;
            $pageId = $this->pageRepository->create($pageData);

            foreach ($sections as $index => $section) {
                $normalized = self::normalizeSectionPayload($pageId, $section, $index);
                $this->sectionRepository->create($normalized);
            }

            $this->revisionService->createSnapshotIfChanged($pageId, $adminId, (string) ($pageData['status'] ?? 'draft'));
            $this->activityLogRepository->log($adminId, 'cms_page_created', 'cms_pages', $pageId, ['slug' => $pageData['slug']]);
            return $pageId;
        }, $this->pdo);
    }

    /**
     * @param list<array<string, mixed>>|null $sections Null preserves all existing sections (metadata-only update).
     */
    public function updatePageSections(int $pageId, array $pageData, ?array $sections, int $adminId): bool
    {
        $page = $this->pageRepository->findById($pageId);
        if ($page === null) {
            throw new InvalidArgumentException("Page ID {$pageId} not found.");
        }

        $slug = trim(is_string($pageData['slug'] ?? null) ? $pageData['slug'] : $page->slug);
        if (in_array($page->slug, self::CORE_PUBLIC_SLUGS, true) && $slug !== $page->slug) {
            throw new InvalidArgumentException("Approved public page slug '{$page->slug}' cannot be renamed.");
        }
        $existing = $this->pageRepository->findBySlug($slug);
        if ($existing !== null && $existing->id !== $pageId) {
            throw new InvalidArgumentException("Page slug '{$slug}' is already taken by another page.");
        }

        $mergedPageData = array_merge($page->toArray(), $pageData);
        self::validatePageFields($mergedPageData);

        if ($sections !== null) {
            self::validateSectionList($sections);
        }

        return TransactionRunner::run($this->databaseConfig, function () use ($pageId, $mergedPageData, $sections, $adminId): bool {
            $mergedPageData['updated_by'] = $adminId;
            if (!$this->pageRepository->update($pageId, $mergedPageData)) {
                return false;
            }

            if ($sections !== null) {
                self::syncSectionsForPage($this->sectionRepository, $pageId, $sections, false);
            }

            $this->revisionService->createSnapshotIfChanged($pageId, $adminId, (string) ($mergedPageData['status'] ?? 'draft'));
            $this->activityLogRepository->log($adminId, 'cms_page_updated', 'cms_pages', $pageId, ['slug' => $mergedPageData['slug']]);
            return true;
        }, $this->pdo);
    }

    public function deletePage(int $pageId, int $adminId): bool
    {
        $page = $this->pageRepository->findById($pageId);
        if ($page === null) {
            throw new InvalidArgumentException("Page ID {$pageId} not found.");
        }
        if (in_array($page->slug, self::CORE_PUBLIC_SLUGS, true)) {
            throw new InvalidArgumentException("Core public page '{$page->slug}' is protected and cannot be deleted.");
        }

        $deletedSlug = strtolower($page->slug);
        return TransactionRunner::run($this->databaseConfig, function (PDO $pdo) use ($pageId, $adminId, $deletedSlug): bool {
            $this->cleanupDeletedPageNavigationAndFooterLinks($pdo, $pageId, $deletedSlug);
            if ($this->settingsRepository !== null) {
                $this->settingsRepository->deletePageSeoMetadata($pageId);
            }
            $deleted = $this->pageRepository->delete($pageId);
            if ($deleted) {
                $this->activityLogRepository->log(
                    $adminId,
                    'cms_page_deleted',
                    'cms_pages',
                    $pageId,
                    ['slug' => $deletedSlug]
                );
            }
            return $deleted;
        }, $this->pdo);
    }

    /**
     * Remove stale navigation items and footer links pointing to a deleted custom CMS page
     * while strictly preserving external URLs and links to other active pages.
     */
    private function cleanupDeletedPageNavigationAndFooterLinks(PDO $pdo, int $pageId, string $deletedSlug): void
    {
        $navRows = $pdo->query('SELECT `id`, `parent_id`, `url`, `page_id` FROM `cms_navigation_items`')->fetchAll(PDO::FETCH_ASSOC);
        $idsToDelete = [];
        foreach ($navRows as $row) {
            $itemPageId = $row['page_id'] !== null ? (int) $row['page_id'] : null;
            if ($itemPageId === $pageId || self::urlTargetsPageSlug((string) ($row['url'] ?? ''), $deletedSlug)) {
                $idsToDelete[(int) $row['id']] = true;
            }
        }

        // Remove dependent child navigation items cleanly so SQLite and MySQL stay consistent.
        $added = true;
        while ($added) {
            $added = false;
            foreach ($navRows as $row) {
                $rowId = (int) $row['id'];
                $parentId = $row['parent_id'] !== null ? (int) $row['parent_id'] : null;
                if ($parentId !== null && isset($idsToDelete[$parentId]) && !isset($idsToDelete[$rowId])) {
                    $idsToDelete[$rowId] = true;
                    $added = true;
                }
            }
        }

        if ($idsToDelete !== []) {
            $deleteNavStmt = $pdo->prepare('DELETE FROM `cms_navigation_items` WHERE `id` = :id');
            foreach (array_keys($idsToDelete) as $navId) {
                $deleteNavStmt->execute([':id' => $navId]);
            }
        }

        $footerRows = $pdo->query('SELECT `id`, `url` FROM `cms_footer_links`')->fetchAll(PDO::FETCH_ASSOC);
        $deleteFooterStmt = $pdo->prepare('DELETE FROM `cms_footer_links` WHERE `id` = :id');
        foreach ($footerRows as $row) {
            if (self::urlTargetsPageSlug((string) ($row['url'] ?? ''), $deletedSlug)) {
                $deleteFooterStmt->execute([':id' => (int) $row['id']]);
            }
        }
    }

    private static function urlTargetsPageSlug(string $rawUrl, string $deletedSlug): bool
    {
        $trimmed = trim($rawUrl);
        if ($trimmed === '' || str_starts_with($trimmed, '#')) {
            return false;
        }
        $lower = strtolower($trimmed);
        if (str_starts_with($lower, 'mailto:') || str_starts_with($lower, 'tel:') || str_starts_with($lower, 'javascript:')) {
            return false;
        }
        $parts = @parse_url($trimmed);
        if (!is_array($parts)) {
            return false;
        }
        if (isset($parts['host'])) {
            $host = strtolower((string) $parts['host']);
            if (!in_array($host, ['dgmfacilityservices.com', 'www.dgmfacilityservices.com'], true)) {
                return false;
            }
        } elseif (isset($parts['scheme'])) {
            return false;
        }

        $path = '/' . ltrim(strtolower((string) ($parts['path'] ?? '')), '/');
        $targetCandidates = [
            '/' . $deletedSlug,
            '/' . $deletedSlug . '.html',
        ];
        return in_array($path, $targetCandidates, true);
    }

    public static function validatePageFields(array $data): void
    {
        if (!is_string($data['title'] ?? null) || trim($data['title']) === '' || mb_strlen($data['title']) > 160) {
            throw new InvalidArgumentException('Page title must be between 1 and 160 characters.');
        }
        if (!is_string($data['slug'] ?? null) || mb_strlen($data['slug']) > 160 || preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $data['slug']) !== 1) {
            throw new InvalidArgumentException('Page slug must use lowercase letters, numbers, and single hyphens.');
        }
        if (!in_array($data['template'] ?? null, ['default', 'service', 'legal', 'error', 'debug'], true)) {
            throw new InvalidArgumentException('Unsupported page template.');
        }
        if (!in_array($data['status'] ?? null, ['draft', 'published', 'archived'], true)) {
            throw new InvalidArgumentException('Page status must be draft, published, or archived.');
        }
        if (!in_array($data['nav_visible'] ?? null, [true, false, 0, 1, '0', '1'], true)) {
            throw new InvalidArgumentException('nav_visible must be a boolean value.');
        }
        if (is_bool($data['nav_order'] ?? 0) || filter_var($data['nav_order'] ?? 0, FILTER_VALIDATE_INT) === false || (int) ($data['nav_order'] ?? 0) < 0 || (int) ($data['nav_order'] ?? 0) > 255) {
            throw new InvalidArgumentException('nav_order must be an integer from 0 to 255.');
        }
        if (isset($data['og_image_id']) && (is_bool($data['og_image_id']) || filter_var($data['og_image_id'], FILTER_VALIDATE_INT) === false || (int) $data['og_image_id'] <= 0)) {
            throw new InvalidArgumentException('og_image_id must be a positive media ID or null.');
        }
        foreach (['seo_title' => 160, 'seo_description' => 300] as $field => $limit) {
            if (isset($data[$field]) && (!is_string($data[$field]) || mb_strlen($data[$field]) > $limit)) {
                throw new InvalidArgumentException($field . ' exceeds its allowed length or has an invalid type.');
            }
        }
    }

    /** @param list<array<string, mixed>> $sections */
    public static function validateSectionList(array $sections): void
    {
        if (!array_is_list($sections) || count($sections) > 256) {
            throw new InvalidArgumentException('Sections must be a list containing no more than 256 items.');
        }
        $seenIds = [];
        foreach ($sections as $index => $section) {
            if (!is_array($section)) {
                throw new InvalidArgumentException('Each page section must be an object.');
            }
            if (array_key_exists('id', $section) && $section['id'] !== null && $section['id'] !== '') {
                $rawId = $section['id'];
                $isPositiveInt = is_int($rawId)
                    ? $rawId > 0
                    : (is_string($rawId) && preg_match('/^[1-9]\d*$/', trim($rawId)) === 1);
                if (!$isPositiveInt) {
                    throw new InvalidArgumentException('Section id must be a positive integer or null.');
                }
                $sectionId = (int) $rawId;
                if (isset($seenIds[$sectionId])) {
                    throw new InvalidArgumentException("Duplicate section ID {$sectionId} in submission.");
                }
                $seenIds[$sectionId] = true;
            }
            $type = $section['section_type'] ?? '';
            $content = $section['content_json'] ?? [];
            if (!is_string($type) || (!is_array($content) && !is_string($content))) {
                throw new InvalidArgumentException('Section type or content_json has an invalid type.');
            }
            if (is_string($content)) {
                try {
                    $decodedContent = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
                } catch (JsonException) {
                    throw new InvalidArgumentException('Section content_json contains invalid JSON.');
                }
                if (!is_array($decodedContent)) {
                    throw new InvalidArgumentException('Section content_json must decode to an object or array.');
                }
                $content = $decodedContent;
            }
            $hasSortOrder = array_key_exists('sort_order', $section) && $section['sort_order'] !== null && $section['sort_order'] !== '';
            $sortOrder = $hasSortOrder ? $section['sort_order'] : $index;
            if (is_bool($sortOrder) || filter_var($sortOrder, FILTER_VALIDATE_INT) === false || (int) $sortOrder < 0 || (int) $sortOrder > 255) {
                throw new InvalidArgumentException('Section sort_order must be an integer from 0 to 255.');
            }
            $background = $section['background_variant'] ?? 'default';
            if (!is_string($background) || !CmsComponentRegistry::isAllowedBackground($type, $background)) {
                throw new InvalidArgumentException('Section background_variant is not allowed for its component type.');
            }
            if (isset($section['is_enabled']) && !in_array($section['is_enabled'], [true, false, 0, 1, '0', '1'], true)) {
                throw new InvalidArgumentException('Section is_enabled must be a boolean value.');
            }
            CmsContentValidator::validate($type, $content);
        }
    }

    /**
     * Synchronize sections in place for a page: preserves unchanged section IDs, updates modified
     * sections in place, inserts genuinely new sections, and deletes only explicitly removed sections.
     * Must be executed inside an active transaction.
     *
     * @param list<array<string, mixed>> $sections
     */
    public static function syncSectionsForPage(
        CmsSectionRepository $sectionRepository,
        int $pageId,
        array $sections,
        bool $allowMissingIdsAsNew = false,
    ): int {
        $existingRows = $sectionRepository->listByPageId($pageId);
        /** @var array<int, CmsSection> $existingById */
        $existingById = [];
        foreach ($existingRows as $row) {
            if ($row->id !== null) {
                $existingById[$row->id] = $row;
            }
        }

        $operations = [];
        $retainedIds = [];

        foreach ($sections as $index => $section) {
            if (
                array_key_exists('page_id', $section)
                && $section['page_id'] !== null
                && $section['page_id'] !== ''
                && (int) $section['page_id'] !== $pageId
            ) {
                throw new InvalidArgumentException('Section payload references another page and cannot be applied.');
            }

            $payload = self::normalizeSectionPayload($pageId, $section, $index);
            $rawId = $section['id'] ?? null;

            if ($rawId !== null && $rawId !== '') {
                $sectionId = (int) $rawId;
                if (isset($existingById[$sectionId])) {
                    $existing = $existingById[$sectionId];
                    $retainedIds[$sectionId] = true;
                    if (self::sectionMatchesExisting($existing, $payload)) {
                        $operations[] = ['action' => 'keep'];
                    } else {
                        $operations[] = ['action' => 'update', 'id' => $sectionId, 'payload' => $payload];
                    }
                } else {
                    $otherSection = $sectionRepository->findById($sectionId);
                    if ($otherSection !== null && $otherSection->pageId !== $pageId) {
                        throw new InvalidArgumentException("Section ID {$sectionId} belongs to another page and cannot be modified.");
                    }
                    if ($allowMissingIdsAsNew) {
                        $operations[] = ['action' => 'insert', 'payload' => $payload];
                    } else {
                        throw new InvalidArgumentException("Section ID {$sectionId} does not exist on page ID {$pageId}.");
                    }
                }
            } else {
                $operations[] = ['action' => 'insert', 'payload' => $payload];
            }
        }

        foreach (array_keys($existingById) as $existingId) {
            if (!isset($retainedIds[$existingId])) {
                $sectionRepository->delete($existingId);
            }
        }

        foreach ($operations as $op) {
            if ($op['action'] === 'update') {
                $sectionRepository->update($op['id'], $op['payload']);
            } elseif ($op['action'] === 'insert') {
                $sectionRepository->create($op['payload']);
            }
        }

        return count($sections);
    }

    /**
     * @param array<string, mixed> $section
     * @return array<string, mixed>
     */
    private static function normalizeSectionPayload(int $pageId, array $section, int $index): array
    {
        $content = $section['content_json'] ?? [];
        if (is_string($content)) {
            $decoded = json_decode($content, true);
            $content = is_array($decoded) ? $decoded : [];
        }
        $hasSortOrder = array_key_exists('sort_order', $section) && $section['sort_order'] !== null && $section['sort_order'] !== '';
        $sortOrder = $hasSortOrder ? (int) $section['sort_order'] : $index;
        $isEnabled = !array_key_exists('is_enabled', $section)
            || ($section['is_enabled'] === true || $section['is_enabled'] === 1 || $section['is_enabled'] === '1');

        return [
            'page_id' => $pageId,
            'reusable_section_id' => $section['reusable_section_id'] ?? null,
            'section_type' => (string) ($section['section_type'] ?? 'text_block'),
            'content_json' => is_array($content) ? $content : [],
            'sort_order' => $sortOrder,
            'is_enabled' => $isEnabled ? 1 : 0,
            'background_variant' => (string) ($section['background_variant'] ?? 'default'),
            'layout_config' => $section['layout_config'] ?? null,
        ];
    }

    /**
     * @param array<string, mixed> $payload
     */
    private static function sectionMatchesExisting(CmsSection $existing, array $payload): bool
    {
        if (
            $existing->sectionType !== $payload['section_type']
            || $existing->sortOrder !== $payload['sort_order']
            || $existing->isEnabled !== ($payload['is_enabled'] === 1)
            || $existing->backgroundVariant !== $payload['background_variant']
        ) {
            return false;
        }

        $existingContent = json_decode($existing->contentJson, true);
        if (!is_array($existingContent)) {
            return false;
        }

        return self::canonicalizeValue($existingContent) === self::canonicalizeValue($payload['content_json']);
    }

    private static function canonicalizeValue(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }
        if (array_is_list($value)) {
            return array_map([self::class, 'canonicalizeValue'], $value);
        }
        $normalized = [];
        $keys = array_keys($value);
        sort($keys, SORT_STRING);
        foreach ($keys as $k) {
            $normalized[(string) $k] = self::canonicalizeValue($value[$k]);
        }
        return $normalized;
    }
}
