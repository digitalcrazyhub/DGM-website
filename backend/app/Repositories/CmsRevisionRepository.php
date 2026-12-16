<?php declare(strict_types=1);

namespace App\Repositories;

use App\Config\DatabaseConfig;
use App\Models\CmsPageRevision;
use PDO;

final class CmsRevisionRepository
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

    private function mapRowToModel(array $row): CmsPageRevision
    {
        $snapshot = json_decode((string) ($row['snapshot_json'] ?? ''), true);
        $page = is_array($snapshot) && is_array($snapshot['page'] ?? null) ? $snapshot['page'] : [];

        return new CmsPageRevision(
            id: (int) $row['id'],
            pageId: (int) $row['page_id'],
            // Migration 014 has no revision_number column; new revisions carry it in snapshot_json.
            revisionNumber: (int) ($snapshot['revision_number'] ?? $row['id']),
            title: (string) ($page['title'] ?? ''),
            slug: (string) ($page['slug'] ?? ''),
            template: (string) ($page['template'] ?? 'default'),
            contentJson: (string) $row['snapshot_json'],
            publishStatus: (string) ($snapshot['publish_status'] ?? $page['status'] ?? 'draft'),
            publishedBy: $row['published_by'] !== null ? (int) $row['published_by'] : null,
            createdAt: $row['published_at'] !== null ? (string) $row['published_at'] : null,
        );
    }

    /**
     * @return list<CmsPageRevision>
     */
    public function listByPageId(int $pageId): array
    {
        $pdo = $this->connection();
        $stmt = $pdo->prepare('SELECT * FROM `cms_page_revisions` WHERE `page_id` = :page_id ORDER BY `published_at` DESC, `id` DESC');
        $stmt->execute([':page_id' => $pageId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $revisions = [];
        foreach ($rows as $row) {
            $revisions[] = $this->mapRowToModel($row);
        }
        return $revisions;
    }

    /** @return list<string> */
    public function listAllContentJson(): array
    {
        $stmt = $this->connection()->query('SELECT `snapshot_json` FROM `cms_page_revisions`');
        $rows = $stmt->fetchAll(PDO::FETCH_COLUMN);

        return array_map(static fn (mixed $value): string => is_string($value) ? $value : '', $rows);
    }

    public function findById(int $id): ?CmsPageRevision
    {
        $pdo = $this->connection();
        $stmt = $pdo->prepare('SELECT * FROM `cms_page_revisions` WHERE `id` = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? $this->mapRowToModel($row) : null;
    }

    public function getLatestRevisionNumber(int $pageId): int
    {
        $pdo = $this->connection();
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM `cms_page_revisions` WHERE `page_id` = :page_id');
        $stmt->execute([':page_id' => $pageId]);
        $max = $stmt->fetchColumn();
        return $max !== false && $max !== null ? (int) $max : 0;
    }

    public function create(array $data): int
    {
        $pdo = $this->connection();
        $stmt = $pdo->prepare(
            'INSERT INTO `cms_page_revisions` (`page_id`, `snapshot_json`, `published_by`)
             VALUES (:page_id, :snapshot_json, :published_by)'
        );
        $stmt->execute([
            ':page_id' => $data['page_id'],
            ':snapshot_json' => is_string($data['content_json']) ? $data['content_json'] : json_encode($data['content_json']),
            ':published_by' => $data['published_by'] ?? null,
        ]);

        return (int) $pdo->lastInsertId();
    }
}
