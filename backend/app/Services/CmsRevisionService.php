<?php declare(strict_types=1);

namespace App\Services;

use App\Config\DatabaseConfig;
use App\Repositories\CmsPageRepository;
use App\Repositories\CmsSectionRepository;
use App\Repositories\CmsRevisionRepository;
use App\Repositories\CmsSettingsRepository;
use App\Repositories\CmsNavigationRepository;
use App\Repositories\CmsMediaRepository;
use App\Utils\TransactionRunner;
use InvalidArgumentException;
use JsonException;
use PDO;

final class CmsRevisionService
{
    public function __construct(
        private readonly CmsPageRepository $pageRepository,
        private readonly CmsSectionRepository $sectionRepository,
        private readonly CmsRevisionRepository $revisionRepository,
        private readonly DatabaseConfig $databaseConfig,
        private readonly ?CmsSettingsRepository $settingsRepository = null,
        private readonly ?PDO $pdo = null,
        private readonly ?CmsNavigationRepository $navigationRepository = null,
        private readonly ?CmsMediaRepository $mediaRepository = null,
    ) {
    }

    /**
     * Capture a complete CMS snapshot without creating a duplicate revision when the
     * relevant CMS state is unchanged. Snapshot JSON remains compatible with Migration 014.
     *
     * @return int|null Revision ID, or null when no state change was detected.
     */
    public function createSnapshotIfChanged(int $pageId, int $adminId, string $publishStatus = 'draft'): ?int
    {
        $revisions = $this->revisionRepository->listByPageId($pageId);
        $candidate = $this->buildCurrentSnapshot($pageId, count($revisions) + 1, $publishStatus);
        $candidateHash = (string) ($candidate['snapshot_hash'] ?? '');

        if ($revisions !== []) {
            $latestDecoded = json_decode($revisions[0]->contentJson, true);
            if (
                is_array($latestDecoded)
                && (string) ($latestDecoded['snapshot_hash'] ?? '') === $candidateHash
                && (string) ($latestDecoded['publish_status'] ?? 'draft') === $publishStatus
            ) {
                return null;
            }
        }

        return $this->createSnapshotWithPayload($pageId, $adminId, $publishStatus, $candidate);
    }

    public function captureGlobalState(int $adminId, string $publishStatus = 'draft'): ?int
    {
        $indexPage = $this->pageRepository->findBySlug('index');
        if ($indexPage === null || $indexPage->id === null) {
            throw new InvalidArgumentException('Cannot capture CMS revision: core index page is missing.');
        }
        return $this->createSnapshotIfChanged((int) $indexPage->id, $adminId, $publishStatus);
    }

    private function buildCurrentSnapshot(int $pageId, int $revisionNumber, string $publishStatus): array
    {
        $page = $this->pageRepository->findById($pageId);
        if ($page === null) {
            throw new InvalidArgumentException("Page ID {$pageId} not found.");
        }
        $sectionData = array_map(
            static fn ($section): array => $section->toArray(),
            $this->sectionRepository->listByPageId($pageId)
        );
        $pageSeo = $this->settingsRepository?->getPageSeoMetadata($pageId) ?? [
            'canonical_url' => null,
            'structured_data' => null,
        ];
        return $this->buildSnapshotPayload($page, $sectionData, $pageSeo, $revisionNumber, $publishStatus);
    }

    private function buildSnapshotPayload(
        \App\Models\CmsPage $page,
        array $sectionData,
        array $pageSeo,
        int $revisionNumber,
        string $publishStatus
    ): array {
        $navigation = [
            'menus' => [],
            'items' => [],
        ];
        if ($this->navigationRepository !== null) {
            foreach ($this->navigationRepository->listMenus() as $menu) {
                $menuRow = $menu->toArray();
                $navigation['menus'][] = $menuRow;
                $items = $menu->id !== null
                    ? $this->navigationRepository->getNavigationItemsForMenu((int) $menu->id)
                    : [];
                foreach ($items as $item) {
                    $navigation['items'][] = $item->toArray();
                }
            }
        }

        $footer = [
            'columns' => [],
            'links' => [],
        ];
        if ($this->navigationRepository !== null) {
            foreach ($this->navigationRepository->getFooterStructure() as $group) {
                $footer['columns'][] = $group['column']->toArray();
                foreach ($group['links'] as $link) {
                    $footer['links'][] = $link->toArray();
                }
            }
        }

        $settings = [];
        $designTokens = [];
        if ($this->settingsRepository !== null) {
            foreach ($this->settingsRepository->getAllSettings() as $setting) {
                $settings[] = $setting->toArray();
            }
            foreach ($this->settingsRepository->getAllDesignTokens() as $token) {
                $designTokens[] = $token->toArray();
            }
        }

        $media = [];
        if ($this->mediaRepository !== null) {
            foreach ($this->mediaRepository->listAll() as $item) {
                $media[] = $item->toArray();
            }
        }

        $payload = [
            'schema_version' => 2,
            'revision_number' => $revisionNumber,
            'publish_status' => $publishStatus,
            'page' => $page->toArray(),
            'page_seo' => [
                'canonical_url' => $pageSeo['canonical_url'] ?? null,
                'structured_data' => $pageSeo['structured_data'] ?? null,
            ],
            'sections' => $sectionData,
            'navigation' => $navigation,
            'footer' => $footer,
            'settings' => $settings,
            'design_tokens' => $designTokens,
            'media' => $media,
        ];
        $hashPayload = $payload;
        unset($hashPayload['revision_number'], $hashPayload['publish_status']);
        if (is_array($hashPayload['page'] ?? null)) {
            unset($hashPayload['page']['created_at'], $hashPayload['page']['updated_at'], $hashPayload['page']['updated_by']);
        }
        if (is_array($hashPayload['sections'] ?? null)) {
            foreach ($hashPayload['sections'] as $idx => $secRow) {
                if (is_array($secRow)) {
                    unset($hashPayload['sections'][$idx]['created_at'], $hashPayload['sections'][$idx]['updated_at']);
                }
            }
        }
        foreach (['settings', 'design_tokens'] as $metaKey) {
            if (is_array($hashPayload[$metaKey] ?? null)) {
                foreach ($hashPayload[$metaKey] as $idx => $metaRow) {
                    if (is_array($metaRow)) {
                        unset($hashPayload[$metaKey][$idx]['updated_at'], $hashPayload[$metaKey][$idx]['updated_by']);
                    }
                }
            }
        }
        $normalized = json_encode($hashPayload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $payload['snapshot_hash'] = hash('sha256', $normalized);
        return $payload;
    }

    private function createSnapshotWithPayload(int $pageId, int $adminId, string $publishStatus, array $payload): int
    {
        $pagePayload = $payload['page'] ?? [];
        $revisionNumber = (int) ($payload['revision_number'] ?? 1);
        return $this->revisionRepository->create([
            'page_id' => $pageId,
            'revision_number' => $revisionNumber,
            'content_json' => json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'publish_status' => $publishStatus,
            'published_by' => $adminId,
        ]);
    }

    /**
     * @param list<int>|null $onlyMediaIds Restrict media insertion to specific missing media IDs during page-only restore.
     */
    private function restoreSnapshotMediaRecords(array $decoded, PDO $pdo, ?array $onlyMediaIds = null): void
    {
        if ((int) ($decoded['schema_version'] ?? 1) < 2) {
            return;
        }

        $media = $decoded['media'] ?? null;
        if (!is_array($media)) {
            return;
        }

        $mediaSql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql'
            ? 'INSERT INTO `cms_media`
               (`id`, `filename`, `original_name`, `mime_type`, `file_size`, `width`, `height`, `alt_text`, `folder`, `uploaded_by`)
               VALUES (:id, :filename, :original_name, :mime_type, :file_size, :width, :height, :alt_text, :folder, :uploaded_by)
               ON DUPLICATE KEY UPDATE `filename` = VALUES(`filename`),
                  `original_name` = VALUES(`original_name`),
                  `mime_type` = VALUES(`mime_type`),
                  `file_size` = VALUES(`file_size`),
                  `width` = VALUES(`width`),
                  `height` = VALUES(`height`),
                  `alt_text` = VALUES(`alt_text`),
                  `folder` = VALUES(`folder`),
                  `uploaded_by` = VALUES(`uploaded_by`)'
            : 'INSERT INTO `cms_media`
               (`id`, `filename`, `original_name`, `mime_type`, `file_size`, `width`, `height`, `alt_text`, `folder`, `uploaded_by`)
               VALUES (:id, :filename, :original_name, :mime_type, :file_size, :width, :height, :alt_text, :folder, :uploaded_by)
               ON CONFLICT(`id`) DO UPDATE SET
                  `filename` = excluded.`filename`,
                  `original_name` = excluded.`original_name`,
                  `mime_type` = excluded.`mime_type`,
                  `file_size` = excluded.`file_size`,
                  `width` = excluded.`width`,
                  `height` = excluded.`height`,
                  `alt_text` = excluded.`alt_text`,
                  `folder` = excluded.`folder`,
                  `uploaded_by` = excluded.`uploaded_by`';
        $mediaStmt = $pdo->prepare($mediaSql);
        $existsMediaStmt = $pdo->prepare('SELECT 1 FROM `cms_media` WHERE `id` = :id LIMIT 1');
        $existsFilenameStmt = $pdo->prepare('SELECT `id` FROM `cms_media` WHERE `filename` = :filename LIMIT 1');
        $existsAdminStmt = $pdo->prepare('SELECT 1 FROM `admin_users` WHERE `id` = :id LIMIT 1');

        foreach ($media as $item) {
            if (!is_array($item)) {
                if ($onlyMediaIds === null) {
                    throw new InvalidArgumentException('Media snapshot contains an invalid media record.');
                }
                continue;
            }
            $id = (int) ($item['id'] ?? 0);
            if ($id <= 0) {
                if ($onlyMediaIds === null) {
                    throw new InvalidArgumentException('Media snapshot contains an invalid media identity.');
                }
                continue;
            }
            if ($onlyMediaIds !== null && !in_array($id, $onlyMediaIds, true)) {
                continue;
            }

            $existsMediaStmt->execute([':id' => $id]);
            $mediaRowExists = $existsMediaStmt->fetchColumn() !== false;
            if ($onlyMediaIds !== null && $mediaRowExists) {
                // During page-only restore, preserve active site-wide media metadata when the record already exists.
                continue;
            }
            if ($onlyMediaIds === null && !$mediaRowExists && !CmsMediaReferenceService::isMediaReferencedInSnapshotPayload($decoded, $id, $item)) {
                // Skip resurrecting media deleted as unreferenced after this snapshot was saved.
                continue;
            }

            $filename = (string) ($item['stored_filename'] ?? $item['filename'] ?? '');
            if (!$mediaRowExists && $filename !== '') {
                $existsFilenameStmt->execute([':filename' => $filename]);
                $conflictingId = $existsFilenameStmt->fetchColumn();
                if ($conflictingId !== false && (int) $conflictingId !== $id) {
                    continue;
                }
            }

            $uploadedBy = isset($item['uploaded_by']) && is_numeric($item['uploaded_by']) ? (int) $item['uploaded_by'] : null;
            if ($uploadedBy !== null) {
                $existsAdminStmt->execute([':id' => $uploadedBy]);
                if ($existsAdminStmt->fetchColumn() === false) {
                    $uploadedBy = null;
                }
            }

            $mediaStmt->execute([
                ':id' => $id,
                ':filename' => $filename,
                ':original_name' => (string) ($item['original_name'] ?? ''),
                ':mime_type' => (string) ($item['mime_type'] ?? ''),
                ':file_size' => (int) ($item['file_size'] ?? 0),
                ':width' => $item['width'] ?? null,
                ':height' => $item['height'] ?? null,
                ':alt_text' => $item['alt_text'] ?? null,
                ':folder' => (string) ($item['folder'] ?? 'uploads'),
                ':uploaded_by' => $uploadedBy,
            ]);
        }
    }

    /**
     * Collect positive integer media IDs directly referenced by a single page payload and its sections.
     *
     * @param array<string, mixed> $pageData
     * @param list<array<string, mixed>> $sections
     * @return list<int>
     */
    private static function collectReferencedMediaIdsForPage(array $pageData, array $sections): array
    {
        $ids = [];
        $ogId = $pageData['og_image_id'] ?? null;
        if ($ogId !== null && $ogId !== '' && is_numeric($ogId) && (int) $ogId > 0) {
            $ids[(int) $ogId] = true;
        }
        $walker = static function (mixed $node) use (&$walker, &$ids): void {
            if (!is_array($node)) {
                return;
            }
            foreach ($node as $key => $val) {
                if (in_array((string) $key, ['media_id', 'image_id', 'background_image_id', 'og_image_id', 'default_image_id'], true)
                    && $val !== null && $val !== '' && is_numeric($val) && (int) $val > 0) {
                    $ids[(int) $val] = true;
                } elseif (is_array($val)) {
                    $walker($val);
                }
            }
        };
        $walker($sections);
        return array_keys($ids);
    }

    /**
     * Normalize an internal URL path so deleted page links can be matched accurately without touching external URLs.
     */
    private static function normalizeInternalPagePath(string $url): ?string
    {
        $trimmed = trim($url);
        if ($trimmed === '' || str_starts_with($trimmed, '#')) {
            return null;
        }
        $lower = strtolower($trimmed);
        if (str_starts_with($lower, 'mailto:') || str_starts_with($lower, 'tel:') || str_starts_with($lower, 'javascript:')) {
            return null;
        }
        $parts = @parse_url($trimmed);
        if (!is_array($parts)) {
            return null;
        }
        if (isset($parts['host'])) {
            $host = strtolower((string) $parts['host']);
            if (!in_array($host, ['dgmfacilityservices.com', 'www.dgmfacilityservices.com'], true)) {
                return null;
            }
        } elseif (isset($parts['scheme'])) {
            return null;
        }
        $path = '/' . ltrim(strtolower((string) ($parts['path'] ?? '')), '/');
        if ($path === '/' || $path === '/index.html') {
            return '/';
        }
        return preg_replace('/\.html$/', '', $path) ?: $path;
    }

    private function restoreGlobalSnapshotState(array $decoded, int $adminId, PDO $pdo, bool $skipMediaRestore = false): int
    {
        if ((int) ($decoded['schema_version'] ?? 1) < 2) {
            return 0;
        }

        if (!$skipMediaRestore) {
            $this->restoreSnapshotMediaRecords($decoded, $pdo, null);
        }

        $skippedDeletedPageLinks = 0;
        $skippedInternalPaths = [];

        $navigation = $decoded['navigation'] ?? null;
        if (is_array($navigation)) {
            $pdo->exec('DELETE FROM `cms_navigation_items`');
            $pdo->exec('DELETE FROM `cms_navigation_menus`');

            $menus = is_array($navigation['menus'] ?? null) ? $navigation['menus'] : [];
            $menuStmt = $pdo->prepare(
                'INSERT INTO `cms_navigation_menus` (`id`, `name`, `slug`) VALUES (:id, :name, :slug)'
            );
            $restoredMenuIds = [];
            foreach ($menus as $menu) {
                if (!is_array($menu)) {
                    throw new InvalidArgumentException('Navigation snapshot contains an invalid menu.');
                }
                $menuId = (int) ($menu['id'] ?? 0);
                $name = trim((string) ($menu['name'] ?? ''));
                $slug = trim((string) ($menu['slug'] ?? ''));
                if ($menuId <= 0 || $name === '' || $slug === '') {
                    throw new InvalidArgumentException('Navigation snapshot contains invalid menu identities.');
                }
                $menuStmt->execute([':id' => $menuId, ':name' => $name, ':slug' => $slug]);
                $restoredMenuIds[$menuId] = true;
            }

            $items = is_array($navigation['items'] ?? null) ? $navigation['items'] : [];
            $itemStmt = $pdo->prepare(
                'INSERT INTO `cms_navigation_items`
                 (`id`, `menu_id`, `parent_id`, `label`, `url`, `page_id`, `display_order`, `is_active`, `target_blank`)
                 VALUES (:id, :menu_id, :parent_id, :label, :url, :page_id, :display_order, :is_active, :target_blank)'
            );
            $pageExistsStmt = $pdo->prepare('SELECT 1 FROM `cms_pages` WHERE `id` = :id');
            $itemParentUpdates = [];
            $restoredItemIds = [];
            foreach ($items as $item) {
                if (!is_array($item)) {
                    throw new InvalidArgumentException('Navigation snapshot contains an invalid item.');
                }
                $itemId = (int) ($item['id'] ?? 0);
                $menuId = (int) ($item['menu_id'] ?? 0);
                $parentId = $item['parent_id'] !== null ? (int) $item['parent_id'] : null;
                $pageId = $item['page_id'] !== null ? (int) $item['page_id'] : null;
                if ($itemId <= 0 || $menuId <= 0) {
                    throw new InvalidArgumentException('Navigation snapshot contains invalid item identities.');
                }
                if (!isset($restoredMenuIds[$menuId])) {
                    continue;
                }
                if ($pageId !== null) {
                    $pageExistsStmt->execute([':id' => $pageId]);
                    if ($pageExistsStmt->fetchColumn() === false) {
                        // Referenced custom page was deleted after this snapshot; skip stale nav link without inventing replacement pages.
                        $skippedDeletedPageLinks++;
                        $normalizedUrl = self::normalizeInternalPagePath((string) ($item['url'] ?? ''));
                        if ($normalizedUrl !== null && $normalizedUrl !== '/') {
                            $skippedInternalPaths[$normalizedUrl] = true;
                        }
                        continue;
                    }
                }
                $itemStmt->execute([
                    ':id' => $itemId,
                    ':menu_id' => $menuId,
                    ':parent_id' => null,
                    ':label' => (string) ($item['label'] ?? ''),
                    ':url' => (string) ($item['url'] ?? ''),
                    ':page_id' => $pageId,
                    ':display_order' => (int) ($item['display_order'] ?? 0),
                    ':is_active' => !empty($item['is_active']) ? 1 : 0,
                    ':target_blank' => !empty($item['target_blank']) ? 1 : 0,
                ]);
                $restoredItemIds[$itemId] = true;
                $itemParentUpdates[] = ['id' => $itemId, 'parent_id' => $parentId];
            }
            $parentStmt = $pdo->prepare('UPDATE `cms_navigation_items` SET `parent_id` = :parent_id WHERE `id` = :id');
            foreach ($itemParentUpdates as $parentUpdate) {
                $parentId = $parentUpdate['parent_id'];
                if ($parentId !== null && !isset($restoredItemIds[$parentId])) {
                    $parentId = null;
                }
                $parentStmt->execute([
                    ':id' => $parentUpdate['id'],
                    ':parent_id' => $parentId,
                ]);
            }
        }

        $footer = $decoded['footer'] ?? null;
        if (is_array($footer)) {
            $pdo->exec('DELETE FROM `cms_footer_links`');
            $pdo->exec('DELETE FROM `cms_footer_columns`');

            $columnStmt = $pdo->prepare(
                'INSERT INTO `cms_footer_columns` (`id`, `title`, `display_order`) VALUES (:id, :title, :display_order)'
            );
            $columns = is_array($footer['columns'] ?? null) ? $footer['columns'] : [];
            foreach ($columns as $column) {
                if (!is_array($column)) {
                    throw new InvalidArgumentException('Footer snapshot contains an invalid column.');
                }
                $columnId = (int) ($column['id'] ?? 0);
                if ($columnId <= 0) {
                    throw new InvalidArgumentException('Footer snapshot contains an invalid column identity.');
                }
                $columnStmt->execute([
                    ':id' => $columnId,
                    ':title' => (string) ($column['title'] ?? ''),
                    ':display_order' => (int) ($column['display_order'] ?? 0),
                ]);
            }

            $linkStmt = $pdo->prepare(
                'INSERT INTO `cms_footer_links` (`id`, `column_id`, `label`, `url`, `display_order`)
                 VALUES (:id, :column_id, :label, :url, :display_order)'
            );
            $links = is_array($footer['links'] ?? null) ? $footer['links'] : [];
            foreach ($links as $link) {
                if (!is_array($link)) {
                    throw new InvalidArgumentException('Footer snapshot contains an invalid link.');
                }
                $linkId = (int) ($link['id'] ?? 0);
                $columnId = (int) ($link['column_id'] ?? 0);
                if ($linkId <= 0 || $columnId <= 0) {
                    throw new InvalidArgumentException('Footer snapshot contains invalid link identities.');
                }
                $linkUrl = (string) ($link['url'] ?? '');
                $normalizedFooterPath = self::normalizeInternalPagePath($linkUrl);
                if ($normalizedFooterPath !== null && isset($skippedInternalPaths[$normalizedFooterPath])) {
                    $skippedDeletedPageLinks++;
                    continue;
                }
                $columnExists = $pdo->prepare('SELECT 1 FROM `cms_footer_columns` WHERE `id` = :id');
                $columnExists->execute([':id' => $columnId]);
                if ($columnExists->fetchColumn() === false) {
                    throw new InvalidArgumentException('Footer snapshot link references a missing column.');
                }
                $linkStmt->execute([
                    ':id' => $linkId,
                    ':column_id' => $columnId,
                    ':label' => (string) ($link['label'] ?? ''),
                    ':url' => $linkUrl,
                    ':display_order' => (int) ($link['display_order'] ?? 0),
                ]);
            }
        }

        $settings = $decoded['settings'] ?? null;
        if (is_array($settings)) {
            $settingSql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql'
                ? 'INSERT INTO `cms_settings` (`setting_key`, `setting_value`, `category`, `updated_by`)
                   VALUES (:key, :value, :category, :admin)
                   ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`),
                      `category` = VALUES(`category`),
                      `updated_by` = VALUES(`updated_by`)'
                : 'INSERT INTO `cms_settings` (`setting_key`, `setting_value`, `category`, `updated_by`)
                   VALUES (:key, :value, :category, :admin)
                   ON CONFLICT(`setting_key`) DO UPDATE SET
                      `setting_value` = excluded.`setting_value`,
                      `category` = excluded.`category`,
                      `updated_by` = excluded.`updated_by`';
            $settingStmt = $pdo->prepare($settingSql);
            foreach ($settings as $setting) {
                if (!is_array($setting)) {
                    throw new InvalidArgumentException('Settings snapshot contains an invalid setting.');
                }
                $key = trim((string) ($setting['setting_key'] ?? ''));
                if ($key === '') {
                    throw new InvalidArgumentException('Settings snapshot contains an invalid key.');
                }
                $value = $setting['setting_value'] ?? null;
                $settingStmt->execute([
                    ':key' => $key,
                    ':value' => $value,
                    ':category' => (string) ($setting['category'] ?? 'general'),
                    ':admin' => $adminId,
                ]);
            }
        }

        $tokens = $decoded['design_tokens'] ?? null;
        if (is_array($tokens)) {
            $tokenSql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql'
                ? 'INSERT INTO `cms_design_tokens` (`token_key`, `token_value`, `category`, `updated_by`)
                   VALUES (:key, :value, :category, :admin)
                   ON DUPLICATE KEY UPDATE `token_value` = VALUES(`token_value`),
                      `category` = VALUES(`category`),
                      `updated_by` = VALUES(`updated_by`)'
                : 'INSERT INTO `cms_design_tokens` (`token_key`, `token_value`, `category`, `updated_by`)
                   VALUES (:key, :value, :category, :admin)
                   ON CONFLICT(`token_key`) DO UPDATE SET
                      `token_value` = excluded.`token_value`,
                      `category` = excluded.`category`,
                      `updated_by` = excluded.`updated_by`';
            $tokenStmt = $pdo->prepare($tokenSql);
            foreach ($tokens as $token) {
                if (!is_array($token)) {
                    throw new InvalidArgumentException('Design-token snapshot contains an invalid token.');
                }
                $key = trim((string) ($token['token_key'] ?? ''));
                if ($key === '') {
                    throw new InvalidArgumentException('Design-token snapshot contains an invalid key.');
                }
                $tokenStmt->execute([
                    ':key' => $key,
                    ':value' => (string) ($token['token_value'] ?? ''),
                    ':category' => (string) ($token['category'] ?? 'color'),
                    ':admin' => $adminId,
                ]);
            }
        }

        return $skippedDeletedPageLinks;
    }

    public function createSnapshot(int $pageId, int $adminId, string $publishStatus = 'draft'): int
    {
        return TransactionRunner::run($this->databaseConfig, function (PDO $pdo) use ($pageId, $adminId, $publishStatus): int {
            $lockSql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql'
                ? 'SELECT `id` FROM `cms_pages` WHERE `id` = :id FOR UPDATE'
                : 'SELECT `id` FROM `cms_pages` WHERE `id` = :id';
            $lock = $pdo->prepare($lockSql);
            $lock->execute([':id' => $pageId]);
            if ($lock->fetchColumn() === false) {
                throw new InvalidArgumentException("Page ID {$pageId} not found.");
            }

            $page = $this->pageRepository->findById($pageId);
            if ($page === null) {
                throw new InvalidArgumentException("Page ID {$pageId} not found.");
            }

            $sectionData = array_map(
                static fn ($section): array => $section->toArray(),
                $this->sectionRepository->listByPageId($pageId)
            );
            $pageSeo = $this->settingsRepository?->getPageSeoMetadata($pageId) ?? [
                'canonical_url' => null,
                'structured_data' => null,
            ];
            $revisionNumber = $this->revisionRepository->getLatestRevisionNumber($pageId) + 1;
            $snapshotPayload = $this->buildSnapshotPayload(
                $page,
                $sectionData,
                $pageSeo,
                $revisionNumber,
                $publishStatus
            );

            return $this->revisionRepository->create([
                'page_id' => $pageId,
                'revision_number' => $revisionNumber,
                'content_json' => json_encode($snapshotPayload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                'publish_status' => $publishStatus,
                'published_by' => $adminId,
            ]);
        }, $this->pdo);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listRevisions(int $pageId): array
    {
        $revisions = $this->revisionRepository->listByPageId($pageId);
        $result = [];
        foreach ($revisions as $rev) {
            $result[] = $rev->toArray();
        }
        return $result;
    }

    /**
     * Restores a page, its supported page SEO settings (when present in the snapshot),
     * and all of its sections from a saved revision snapshot, recording a new snapshot.
     * Site-wide global state (navigation, footer, global settings, design tokens, media catalogue)
     * is NOT overwritten unless `$restoreGlobalState` is explicitly true.
     *
     * @return array{restored_revision_id: int, new_revision_id: int, restored_sections_count: int, restored_global_state: bool, cleared_missing_og_image: bool, skipped_deleted_page_links: int}
     */
    public function restoreRevision(int $pageId, int $revisionId, int $adminId, bool $restoreGlobalState = false): array
    {
        return TransactionRunner::run($this->databaseConfig, function (PDO $pdo) use ($pageId, $revisionId, $adminId, $restoreGlobalState): array {
            $currentPage = $this->pageRepository->findById($pageId);
            if ($currentPage === null) {
                throw new InvalidArgumentException("Page ID {$pageId} not found.");
            }

            $revision = $this->revisionRepository->findById($revisionId);
            if ($revision === null || $revision->pageId !== $pageId) {
                throw new InvalidArgumentException("Revision ID {$revisionId} not found for page ID {$pageId}.");
            }

            $decoded = json_decode($revision->contentJson, true);
            if (!is_array($decoded) || !isset($decoded['page']) || !is_array($decoded['page'])) {
                throw new InvalidArgumentException("Revision ID {$revisionId} contains invalid snapshot payload.");
            }

            $pageData = $decoded['page'];
            $restoredSlug = trim((string) ($pageData['slug'] ?? $revision->slug));
            if (in_array($currentPage->slug, CmsPageService::CORE_PUBLIC_SLUGS, true) && $restoredSlug !== $currentPage->slug) {
                throw new InvalidArgumentException("Approved public page slug '{$currentPage->slug}' cannot be changed during restore.");
            }
            $existingBySlug = $this->pageRepository->findBySlug($restoredSlug);
            if ($existingBySlug !== null && $existingBySlug->id !== $pageId) {
                throw new InvalidArgumentException("Restored slug '{$restoredSlug}' conflicts with another page.");
            }

            $restoredPagePayload = [
                'title' => (string) ($pageData['title'] ?? $revision->title),
                'slug' => $restoredSlug,
                'template' => (string) ($pageData['template'] ?? ($revision->template !== '' ? $revision->template : 'default')),
                'nav_visible' => array_key_exists('nav_visible', $pageData) ? (!empty($pageData['nav_visible']) ? 1 : 0) : ($currentPage->navVisible ? 1 : 0),
                'nav_order' => array_key_exists('nav_order', $pageData) ? (int) $pageData['nav_order'] : $currentPage->navOrder,
                'status' => (string) ($pageData['status'] ?? ($revision->publishStatus !== '' ? $revision->publishStatus : $currentPage->status)),
                'seo_title' => $pageData['seo_title'] ?? null,
                'seo_description' => $pageData['seo_description'] ?? null,
                'og_image_id' => $pageData['og_image_id'] ?? null,
                'updated_by' => $adminId,
            ];
            CmsPageService::validatePageFields($restoredPagePayload);

            // Older revisions created before Phase 2D omitted page_seo; preserve current SEO rows in that case.
            $hasPageSeoBlock = false;
            $canonicalValue = null;
            $structuredJson = null;
            if (array_key_exists('page_seo', $decoded)) {
                if (!is_array($decoded['page_seo'])) {
                    throw new InvalidArgumentException("Revision ID {$revisionId} contains invalid page_seo payload.");
                }
                $hasPageSeoBlock = true;
                $canonicalRaw = $decoded['page_seo']['canonical_url'] ?? null;
                $structuredRaw = $decoded['page_seo']['structured_data'] ?? null;
            } elseif (array_key_exists('canonical_url', $pageData) || array_key_exists('structured_data', $pageData)) {
                $hasPageSeoBlock = true;
                $canonicalRaw = $pageData['canonical_url'] ?? null;
                $structuredRaw = $pageData['structured_data'] ?? null;
            } else {
                $canonicalRaw = null;
                $structuredRaw = null;
            }

            if ($hasPageSeoBlock) {
                if ($canonicalRaw !== null && !is_string($canonicalRaw)) {
                    throw new InvalidArgumentException('Restored canonical_url must be a string or null.');
                }
                $canonicalValue = is_string($canonicalRaw) && trim($canonicalRaw) !== '' ? trim($canonicalRaw) : null;

                $structuredForValidation = $structuredRaw;
                if (is_string($structuredRaw)) {
                    $trimmedStructured = trim($structuredRaw);
                    if ($trimmedStructured === '') {
                        $structuredForValidation = null;
                        $structuredJson = null;
                    } else {
                        try {
                            $decodedStructured = json_decode($trimmedStructured, true, 512, JSON_THROW_ON_ERROR);
                        } catch (JsonException) {
                            throw new InvalidArgumentException('Restored structured_data contains invalid JSON.');
                        }
                        if (!is_array($decodedStructured)) {
                            throw new InvalidArgumentException('Restored structured_data must be a JSON object.');
                        }
                        $structuredForValidation = $decodedStructured;
                        $structuredJson = json_encode($decodedStructured, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                    }
                } elseif (is_array($structuredRaw)) {
                    $structuredJson = json_encode($structuredRaw, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                } elseif ($structuredRaw !== null) {
                    throw new InvalidArgumentException('Restored structured_data must be a JSON object or null.');
                }

                $seoErrors = CmsSeoValidationService::validateSeoMetadataFields($canonicalValue, $structuredForValidation);
                if ($seoErrors !== []) {
                    throw new InvalidArgumentException(implode(' ', $seoErrors));
                }
            }

            $rawSectionsInput = $decoded['sections'] ?? [];
            if (!is_array($rawSectionsInput)) {
                throw new InvalidArgumentException("Revision ID {$revisionId} contains invalid sections payload.");
            }
            $rawSections = [];
            foreach ($rawSectionsInput as $idx => $sec) {
                if (!is_array($sec)) {
                    throw new InvalidArgumentException("Revision ID {$revisionId} contains an invalid section item.");
                }
                if (!array_key_exists('section_type', $sec) && isset($sec['component_type'])) {
                    $sec['section_type'] = $sec['component_type'];
                }
                if (!array_key_exists('sort_order', $sec) && array_key_exists('display_order', $sec)) {
                    $sec['sort_order'] = $sec['display_order'];
                }
                if (!array_key_exists('is_enabled', $sec) && array_key_exists('is_active', $sec)) {
                    $sec['is_enabled'] = $sec['is_active'];
                }
                if (!array_key_exists('background_variant', $sec) && array_key_exists('background_style', $sec)) {
                    $sec['background_variant'] = $sec['background_style'];
                }
                $rawSections[$idx] = $sec;
            }
            CmsPageService::validateSectionList($rawSections);

            // Restore referenced media rows BEFORE updating cms_pages so og_image_id foreign keys always resolve in dependency order.
            $referencedMediaIds = $restoreGlobalState
                ? null
                : self::collectReferencedMediaIdsForPage($restoredPagePayload, $rawSections);
            if ($referencedMediaIds === null || $referencedMediaIds !== []) {
                $this->restoreSnapshotMediaRecords($decoded, $pdo, $referencedMediaIds);
            }

            $clearedMissingOgImage = false;
            if ($restoredPagePayload['og_image_id'] !== null && $restoredPagePayload['og_image_id'] !== '') {
                $ogCheck = $pdo->prepare('SELECT 1 FROM `cms_media` WHERE `id` = :id LIMIT 1');
                $ogCheck->execute([':id' => (int) $restoredPagePayload['og_image_id']]);
                if ($ogCheck->fetchColumn() === false) {
                    $restoredPagePayload['og_image_id'] = null;
                    $clearedMissingOgImage = true;
                }
            }

            $this->pageRepository->update($pageId, $restoredPagePayload);
            $restoredCount = CmsPageService::syncSectionsForPage($this->sectionRepository, $pageId, $rawSections, true);

            if ($hasPageSeoBlock && $this->settingsRepository !== null) {
                $this->settingsRepository->savePageSeoMetadata($pageId, $canonicalValue, $structuredJson, $adminId);
            }

            $skippedDeletedPageLinks = 0;
            if ($restoreGlobalState) {
                $skippedDeletedPageLinks = $this->restoreGlobalSnapshotState($decoded, $adminId, $pdo, true);
            }

            $newRevId = $this->createSnapshot($pageId, $adminId, (string) ($restoredPagePayload['status'] ?? 'draft'));

            return [
                'restored_revision_id' => $revisionId,
                'new_revision_id' => $newRevId,
                'restored_sections_count' => $restoredCount,
                'restored_global_state' => $restoreGlobalState,
                'cleared_missing_og_image' => $clearedMissingOgImage,
                'skipped_deleted_page_links' => $skippedDeletedPageLinks,
            ];
        }, $this->pdo);
    }

    /**
     * Explicit global state revision restore (restores page + global nav/footer/settings/design tokens/media).
     *
     * @return array{restored_revision_id: int, new_revision_id: int, restored_sections_count: int, restored_global_state: bool, cleared_missing_og_image: bool, skipped_deleted_page_links: int}
     */
    public function restoreGlobalSnapshotRevision(int $pageId, int $revisionId, int $adminId): array
    {
        return $this->restoreRevision($pageId, $revisionId, $adminId, true);
    }
}
