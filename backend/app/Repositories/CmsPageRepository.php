<?php declare(strict_types=1);

namespace App\Repositories;

use App\Config\DatabaseConfig;
use App\Models\CmsPage;
use PDO;

final class CmsPageRepository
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

    private function mapRowToModel(array $row): CmsPage
    {
        return new CmsPage(
            id: (int) $row['id'],
            title: (string) $row['title'],
            slug: (string) $row['slug'],
            template: (string) $row['template'],
            navVisible: (bool) $row['nav_visible'],
            navOrder: (int) $row['nav_order'],
            status: (string) $row['status'],
            seoTitle: $row['seo_title'] !== null ? (string) $row['seo_title'] : null,
            seoDescription: $row['seo_description'] !== null ? (string) $row['seo_description'] : null,
            ogImageId: $row['og_image_id'] !== null ? (int) $row['og_image_id'] : null,
            // Migration 011 does not store a published timestamp.
            publishedAt: null,
            createdBy: $row['created_by'] !== null ? (int) $row['created_by'] : null,
            updatedBy: $row['updated_by'] !== null ? (int) $row['updated_by'] : null,
            createdAt: $row['created_at'] !== null ? (string) $row['created_at'] : null,
            updatedAt: $row['updated_at'] !== null ? (string) $row['updated_at'] : null,
        );
    }

    public function findById(int $id): ?CmsPage
    {
        $pdo = $this->connection();
        $stmt = $pdo->prepare('SELECT * FROM `cms_pages` WHERE `id` = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? $this->mapRowToModel($row) : null;
    }

    public function findBySlug(string $slug): ?CmsPage
    {
        $pdo = $this->connection();
        $stmt = $pdo->prepare('SELECT * FROM `cms_pages` WHERE `slug` = :slug LIMIT 1');
        $stmt->execute([':slug' => $slug]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? $this->mapRowToModel($row) : null;
    }

    /**
     * @return list<CmsPage>
     */
    public function listAll(): array
    {
        $pdo = $this->connection();
        $stmt = $pdo->query('SELECT * FROM `cms_pages` ORDER BY `nav_order` ASC, `title` ASC');
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $pages = [];
        foreach ($rows as $row) {
            $pages[] = $this->mapRowToModel($row);
        }
        return $pages;
    }

    /** @return list<int> */
    public function listOgImageIds(): array
    {
        $stmt = $this->connection()->query('SELECT `og_image_id` FROM `cms_pages` WHERE `og_image_id` IS NOT NULL');
        $values = $stmt->fetchAll(PDO::FETCH_COLUMN);

        return array_values(array_map('intval', $values));
    }

    public function create(array $data): int
    {
        $pdo = $this->connection();
        $stmt = $pdo->prepare(
            'INSERT INTO `cms_pages` (`title`, `slug`, `template`, `nav_visible`, `nav_order`, `status`, `seo_title`, `seo_description`, `og_image_id`, `created_by`, `updated_by`)
             VALUES (:title, :slug, :template, :nav_visible, :nav_order, :status, :seo_title, :seo_description, :og_image_id, :created_by, :updated_by)'
        );
        $status = (string) ($data['status'] ?? 'draft');
        $stmt->execute([
            ':title' => $data['title'],
            ':slug' => $data['slug'],
            ':template' => $data['template'] ?? 'default',
            ':nav_visible' => $data['nav_visible'] ?? 0,
            ':nav_order' => $data['nav_order'] ?? 0,
            ':status' => $status,
            ':seo_title' => $data['seo_title'] ?? null,
            ':seo_description' => $data['seo_description'] ?? null,
            ':og_image_id' => $data['og_image_id'] ?? null,
            ':created_by' => $data['created_by'] ?? null,
            ':updated_by' => $data['updated_by'] ?? null,
        ]);

        return (int) $pdo->lastInsertId();
    }

    public function update(int $id, array $data): bool
    {
        $pdo = $this->connection();
        $stmt = $pdo->prepare(
            'UPDATE `cms_pages` SET 
                `title` = :title,
                `slug` = :slug,
                `template` = :template,
                `nav_visible` = :nav_visible,
                `nav_order` = :nav_order,
                `status` = :status,
                `seo_title` = :seo_title,
                `seo_description` = :seo_description,
                `og_image_id` = :og_image_id,
                `updated_by` = :updated_by
             WHERE `id` = :id'
        );
        return $stmt->execute([
            ':id' => $id,
            ':title' => $data['title'],
            ':slug' => $data['slug'],
            ':template' => $data['template'],
            ':nav_visible' => $data['nav_visible'],
            ':nav_order' => $data['nav_order'],
            ':status' => $data['status'],
            ':seo_title' => $data['seo_title'] ?? null,
            ':seo_description' => $data['seo_description'] ?? null,
            ':og_image_id' => $data['og_image_id'] ?? null,
            ':updated_by' => $data['updated_by'] ?? null,
        ]);
    }

    public function delete(int $id): bool
    {
        $stmt = $this->connection()->prepare('DELETE FROM `cms_pages` WHERE `id` = :id');
        $stmt->execute([':id' => $id]);
        return $stmt->rowCount() > 0;
    }
}
