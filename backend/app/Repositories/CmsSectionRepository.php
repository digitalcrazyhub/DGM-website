<?php declare(strict_types=1);

namespace App\Repositories;

use App\Config\DatabaseConfig;
use App\Models\CmsSection;
use PDO;

final class CmsSectionRepository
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

    private function mapRowToModel(array $row): CmsSection
    {
        return new CmsSection(
            id: (int) $row['id'],
            pageId: (int) $row['page_id'],
            reusableSectionId: null,
            sectionType: (string) $row['component_type'],
            contentJson: (string) $row['content_json'],
            sortOrder: (int) $row['display_order'],
            isEnabled: (bool) $row['is_active'],
            backgroundVariant: (string) $row['background_style'],
            layoutConfig: null,
            createdAt: $row['created_at'] !== null ? (string) $row['created_at'] : null,
            updatedAt: $row['updated_at'] !== null ? (string) $row['updated_at'] : null,
        );
    }

    /**
     * @return list<CmsSection>
     */
    public function listByPageId(int $pageId): array
    {
        $pdo = $this->connection();
        $stmt = $pdo->prepare('SELECT * FROM `cms_sections` WHERE `page_id` = :page_id ORDER BY `display_order` ASC, `id` ASC');
        $stmt->execute([':page_id' => $pageId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $sections = [];
        foreach ($rows as $row) {
            $sections[] = $this->mapRowToModel($row);
        }
        return $sections;
    }

    /** @return list<string> */
    public function listAllContentJson(): array
    {
        $stmt = $this->connection()->query('SELECT `content_json` FROM `cms_sections`');
        $rows = $stmt->fetchAll(PDO::FETCH_COLUMN);

        return array_map(static fn (mixed $value): string => is_string($value) ? $value : '', $rows);
    }

    public function findById(int $id): ?CmsSection
    {
        $pdo = $this->connection();
        $stmt = $pdo->prepare('SELECT * FROM `cms_sections` WHERE `id` = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? $this->mapRowToModel($row) : null;
    }

    public function create(array $data): int
    {
        $pdo = $this->connection();
        $stmt = $pdo->prepare(
            'INSERT INTO `cms_sections` (`page_id`, `component_type`, `content_json`, `display_order`, `is_active`, `background_style`)
             VALUES (:page_id, :section_type, :content_json, :sort_order, :is_enabled, :background_variant)'
        );
        $stmt->execute([
            ':page_id' => $data['page_id'],
            ':section_type' => $data['section_type'],
            ':content_json' => is_string($data['content_json']) ? $data['content_json'] : json_encode($data['content_json'], JSON_THROW_ON_ERROR),
            ':sort_order' => $data['sort_order'] ?? 0,
            ':is_enabled' => $data['is_enabled'] ?? 1,
            ':background_variant' => $data['background_variant'] ?? 'default',
        ]);

        return (int) $pdo->lastInsertId();
    }

    public function update(int $id, array $data): bool
    {
        $pdo = $this->connection();
        $stmt = $pdo->prepare(
            'UPDATE `cms_sections` SET 
                `component_type` = :section_type,
                `content_json` = :content_json,
                `display_order` = :sort_order,
                `is_active` = :is_enabled,
                `background_style` = :background_variant
             WHERE `id` = :id'
        );
        return $stmt->execute([
            ':id' => $id,
            ':section_type' => $data['section_type'],
            ':content_json' => is_string($data['content_json']) ? $data['content_json'] : json_encode($data['content_json'], JSON_THROW_ON_ERROR),
            ':sort_order' => $data['sort_order'] ?? 0,
            ':is_enabled' => $data['is_enabled'] ?? 1,
            ':background_variant' => $data['background_variant'] ?? 'default',
        ]);
    }

    public function delete(int $id): bool
    {
        $pdo = $this->connection();
        $stmt = $pdo->prepare('DELETE FROM `cms_sections` WHERE `id` = :id');
        return $stmt->execute([':id' => $id]);
    }

    public function deleteByPageId(int $pageId): bool
    {
        $pdo = $this->connection();
        $stmt = $pdo->prepare('DELETE FROM `cms_sections` WHERE `page_id` = :page_id');
        return $stmt->execute([':page_id' => $pageId]);
    }

    /**
     * @param list<array{id: int, sort_order: int}> $items
     */
    public function reorderForPage(int $pageId, array $items): void
    {
        $pdo = $this->connection();
        $stmt = $pdo->prepare('UPDATE `cms_sections` SET `display_order` = :sort_order WHERE `id` = :id AND `page_id` = :page_id');
        foreach ($items as $item) {
            $stmt->execute([
                ':sort_order' => $item['sort_order'],
                ':id' => $item['id'],
                ':page_id' => $pageId,
            ]);
        }
    }
}
