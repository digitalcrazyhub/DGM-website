<?php declare(strict_types=1);

namespace App\Repositories;

use App\Config\DatabaseConfig;
use App\Models\CmsDesignToken;
use App\Models\CmsWebsiteSetting;
use PDO;

final class CmsSettingsRepository
{
    public function __construct(
        private readonly DatabaseConfig $databaseConfig,
        private readonly ?PDO $pdo = null,
    ) {
    }

    private function connection(): PDO
    {
        return $this->pdo ?? ConnectionFactory::getConnection($this->databaseConfig);
    }

    /**
     * @return list<CmsDesignToken>
     */
    public function getAllDesignTokens(): array
    {
        $pdo = $this->connection();
        $stmt = $pdo->query('SELECT * FROM `cms_design_tokens` ORDER BY `category` ASC, `token_key` ASC');
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $tokens = [];
        foreach ($rows as $row) {
            $tokens[] = new CmsDesignToken(
                id: null,
                tokenKey: (string) $row['token_key'],
                tokenValue: (string) $row['token_value'],
                category: (string) $row['category'],
                description: null,
                updatedAt: $row['updated_at'] !== null ? (string) $row['updated_at'] : null,
            );
        }
        return $tokens;
    }

    public function updateDesignToken(string $tokenKey, string $tokenValue): bool
    {
        $pdo = $this->connection();
        $stmt = $pdo->prepare('UPDATE `cms_design_tokens` SET `token_value` = :val WHERE `token_key` = :key');
        return $stmt->execute([':val' => $tokenValue, ':key' => $tokenKey]);
    }

    /**
     * @return list<CmsWebsiteSetting>
     */
    public function getAllSettings(): array
    {
        $pdo = $this->connection();
        $stmt = $pdo->query('SELECT * FROM `cms_settings` ORDER BY `category` ASC, `setting_key` ASC');
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $settings = [];
        foreach ($rows as $row) {
            $settings[] = new CmsWebsiteSetting(
                id: null,
                settingKey: (string) $row['setting_key'],
                settingValue: $row['setting_value'] !== null ? (string) $row['setting_value'] : null,
                category: (string) $row['category'],
                description: null,
                updatedAt: $row['updated_at'] !== null ? (string) $row['updated_at'] : null,
            );
        }
        return $settings;
    }

    /**
     * @return array<string, ?string>
     */
    public function getSettingsMapByCategory(string $category): array
    {
        $pdo = $this->connection();
        $stmt = $pdo->prepare('SELECT `setting_key`, `setting_value` FROM `cms_settings` WHERE `category` = :category');
        $stmt->execute([':category' => $category]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $map = [];
        foreach ($rows as $row) {
            $map[(string) $row['setting_key']] = $row['setting_value'] !== null ? (string) $row['setting_value'] : null;
        }
        return $map;
    }

    public function updateSetting(string $settingKey, ?string $settingValue): bool
    {
        $pdo = $this->connection();
        $stmt = $pdo->prepare('UPDATE `cms_settings` SET `setting_value` = :val WHERE `setting_key` = :key');
        return $stmt->execute([':val' => $settingValue, ':key' => $settingKey]);
    }

    public function upsertSetting(
        string $settingKey,
        ?string $settingValue,
        string $category = 'general',
        ?int $updatedBy = null,
    ): bool {
        $pdo = $this->connection();
        $sql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
            ? 'INSERT INTO `cms_settings` (`setting_key`, `setting_value`, `category`, `updated_by`)
               VALUES (:key, :val, :category, :updated_by)
               ON CONFLICT(`setting_key`) DO UPDATE SET
                 `setting_value` = excluded.`setting_value`,
                 `category` = excluded.`category`,
                 `updated_by` = excluded.`updated_by`'
            : 'INSERT INTO `cms_settings` (`setting_key`, `setting_value`, `category`, `updated_by`)
               VALUES (:key, :val, :category, :updated_by)
               ON DUPLICATE KEY UPDATE
                 `setting_value` = VALUES(`setting_value`),
                 `category` = VALUES(`category`),
                 `updated_by` = VALUES(`updated_by`)';
        $stmt = $pdo->prepare($sql);
        return $stmt->execute([
            ':key' => $settingKey,
            ':val' => $settingValue,
            ':category' => $category,
            ':updated_by' => $updatedBy,
        ]);
    }

    /** @return array{canonical_url: ?string, structured_data: mixed} */
    public function getPageSeoMetadata(int $pageId): array
    {
        $stmt = $this->connection()->prepare(
            'SELECT `setting_key`, `setting_value` FROM `cms_settings`
             WHERE `category` = :category AND `setting_key` IN (:canonical_key, :structured_key)'
        );
        $stmt->execute([
            ':category' => 'page_seo',
            ':canonical_key' => self::pageSeoKey($pageId, 'canonical_url'),
            ':structured_key' => self::pageSeoKey($pageId, 'structured_data'),
        ]);
        $settings = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $settings[(string) $row['setting_key']] = $row['setting_value'] !== null ? (string) $row['setting_value'] : null;
        }
        $canonical = $settings[self::pageSeoKey($pageId, 'canonical_url')] ?? null;
        $structuredJson = $settings[self::pageSeoKey($pageId, 'structured_data')] ?? null;
        $structured = null;
        if (is_string($structuredJson) && $structuredJson !== '') {
            $structured = json_decode($structuredJson, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                $structured = null;
            }
        }

        return ['canonical_url' => $canonical, 'structured_data' => $structured];
    }

    public function savePageSeoMetadata(int $pageId, ?string $canonicalUrl, ?string $structuredData, ?int $updatedBy): void
    {
        $this->upsertSetting(self::pageSeoKey($pageId, 'canonical_url'), $canonicalUrl, 'page_seo', $updatedBy);
        $this->upsertSetting(self::pageSeoKey($pageId, 'structured_data'), $structuredData, 'page_seo', $updatedBy);
    }

    public function deletePageSeoMetadata(int $pageId): void
    {
        $pdo = $this->connection();
        $stmt = $pdo->prepare(
            'DELETE FROM `cms_settings`
             WHERE `category` = :category
               AND `setting_key` IN (:canonical_key, :structured_key)'
        );
        $stmt->execute([
            ':category' => 'page_seo',
            ':canonical_key' => self::pageSeoKey($pageId, 'canonical_url'),
            ':structured_key' => self::pageSeoKey($pageId, 'structured_data'),
        ]);
    }

    private static function pageSeoKey(int $pageId, string $field): string
    {
        return 'seo_page_' . $pageId . '_' . $field;
    }
}
