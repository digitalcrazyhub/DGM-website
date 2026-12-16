<?php declare(strict_types=1);

namespace App\Repositories;

use App\Config\DatabaseConfig;
use App\Models\CmsMedia;
use PDO;

final class CmsMediaRepository
{
    public function __construct(
        private readonly DatabaseConfig $databaseConfig,
        private readonly ?PDO $pdo = null,
    ) {
    }

    private function connection(): PDO
    {
        if ($this->pdo !== null) {
            return $this->pdo;
        }

        return ConnectionFactory::getConnection($this->databaseConfig);
    }

    private function mapRowToModel(array $row): CmsMedia
    {
        return new CmsMedia(
            id: (int) $row['id'],
            filename: (string) $row['filename'],
            originalName: (string) $row['original_name'],
            mimeType: (string) $row['mime_type'],
            fileSize: (int) $row['file_size'],
            width: $row['width'] !== null ? (int) $row['width'] : null,
            height: $row['height'] !== null ? (int) $row['height'] : null,
            altText: $row['alt_text'] !== null ? (string) $row['alt_text'] : null,
            folder: (string) ($row['folder'] ?? 'uploads'),
            uploadedBy: $row['uploaded_by'] !== null ? (int) $row['uploaded_by'] : null,
            createdAt: $row['created_at'] !== null ? (string) $row['created_at'] : null,
        );
    }

    /**
     * @return list<CmsMedia>
     */
    public function listAll(): array
    {
        $pdo = $this->connection();
        $stmt = $pdo->query('SELECT * FROM `cms_media` ORDER BY `created_at` DESC');
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $mediaList = [];
        foreach ($rows as $row) {
            $mediaList[] = $this->mapRowToModel($row);
        }
        return $mediaList;
    }

    public function findById(int $id): ?CmsMedia
    {
        $pdo = $this->connection();
        $stmt = $pdo->prepare('SELECT * FROM `cms_media` WHERE `id` = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? $this->mapRowToModel($row) : null;
    }

    public function findByFilename(string $filename): ?CmsMedia
    {
        $pdo = $this->connection();
        $stmt = $pdo->prepare('SELECT * FROM `cms_media` WHERE `filename` = :filename LIMIT 1');
        $stmt->execute([':filename' => $filename]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? $this->mapRowToModel($row) : null;
    }

    /** @param array{filename: string, original_name: string, mime_type: string, file_size: int, width: ?int, height: ?int} $data */
    public function replaceFile(int $id, array $data): bool
    {
        $pdo = $this->connection();
        $stmt = $pdo->prepare(
            'UPDATE `cms_media` SET
                `filename` = :filename,
                `original_name` = :original_name,
                `mime_type` = :mime_type,
                `file_size` = :file_size,
                `width` = :width,
                `height` = :height
             WHERE `id` = :id'
        );

        return $stmt->execute([
            ':filename' => $data['filename'],
            ':original_name' => $data['original_name'],
            ':mime_type' => $data['mime_type'],
            ':file_size' => $data['file_size'],
            ':width' => $data['width'],
            ':height' => $data['height'],
            ':id' => $id,
        ]);
    }

    public function updateAltText(int $id, ?string $altText): bool
    {
        $pdo = $this->connection();
        $stmt = $pdo->prepare('UPDATE `cms_media` SET `alt_text` = :alt_text WHERE `id` = :id');

        return $stmt->execute([':alt_text' => $altText, ':id' => $id]);
    }

    public function deleteById(int $id): bool
    {
        $pdo = $this->connection();
        $stmt = $pdo->prepare('DELETE FROM `cms_media` WHERE `id` = :id');

        return $stmt->execute([':id' => $id]);
    }

    public function create(array $data): int
    {
        $pdo = $this->connection();
        $stmt = $pdo->prepare(
            'INSERT INTO `cms_media` (`filename`, `original_name`, `mime_type`, `file_size`, `width`, `height`, `alt_text`, `folder`, `uploaded_by`)
             VALUES (:filename, :original_name, :mime_type, :file_size, :width, :height, :alt_text, :folder, :uploaded_by)'
        );
        $stmt->execute([
            ':filename' => $data['filename'],
            ':original_name' => $data['original_name'],
            ':mime_type' => $data['mime_type'],
            ':file_size' => $data['file_size'],
            ':width' => $data['width'] ?? null,
            ':height' => $data['height'] ?? null,
            ':alt_text' => $data['alt_text'] ?? null,
            ':folder' => $data['folder'] ?? 'uploads',
            ':uploaded_by' => $data['uploaded_by'] ?? null,
        ]);

        return (int) $pdo->lastInsertId();
    }
}
