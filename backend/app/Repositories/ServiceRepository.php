<?php declare(strict_types=1);

namespace App\Repositories;

use App\Config\DatabaseConfig;
use PDO;
use RuntimeException;

final class ServiceRepository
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

    /** @return list<array{id:int,slug:string,name:string,display_order:int,is_active:bool,created_at:?string}> */
    public function listAll(): array
    {
        $stmt = $this->connection()->query(
            'SELECT `id`, `slug`, `name`, `display_order`, `is_active`, `created_at`
             FROM `services`
             ORDER BY `display_order` ASC, `id` ASC'
        );
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'slug' => (string) $row['slug'],
            'name' => (string) $row['name'],
            'display_order' => (int) $row['display_order'],
            'is_active' => ((int) $row['is_active']) === 1,
            'created_at' => $row['created_at'] !== null ? (string) $row['created_at'] : null,
        ], $rows);
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->connection()->prepare(
            'SELECT `id`, `slug`, `name`, `display_order`, `is_active`, `created_at`
             FROM `services` WHERE `id` = :id LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            return null;
        }
        return [
            'id' => (int) $row['id'],
            'slug' => (string) $row['slug'],
            'name' => (string) $row['name'],
            'display_order' => (int) $row['display_order'],
            'is_active' => ((int) $row['is_active']) === 1,
            'created_at' => $row['created_at'] !== null ? (string) $row['created_at'] : null,
        ];
    }

    public function findBySlug(string $slug): ?array
    {
        $stmt = $this->connection()->prepare(
            'SELECT `id`, `slug`, `name`, `display_order`, `is_active`, `created_at`
             FROM `services` WHERE `slug` = :slug LIMIT 1'
        );
        $stmt->execute([':slug' => $slug]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            return null;
        }
        return [
            'id' => (int) $row['id'],
            'slug' => (string) $row['slug'],
            'name' => (string) $row['name'],
            'display_order' => (int) $row['display_order'],
            'is_active' => ((int) $row['is_active']) === 1,
            'created_at' => $row['created_at'] !== null ? (string) $row['created_at'] : null,
        ];
    }

    public function update(int $id, string $name, int $displayOrder, bool $isActive): bool
    {
        $pdo = $this->connection();
        $existing = $this->findById($id);
        if ($existing === null) {
            return false;
        }
        $stmt = $pdo->prepare(
            'UPDATE `services`
             SET `name` = :name, `display_order` = :display_order, `is_active` = :is_active
             WHERE `id` = :id'
        );
        return $stmt->execute([
            ':id' => $id,
            ':name' => $name,
            ':display_order' => $displayOrder,
            ':is_active' => $isActive ? 1 : 0,
        ]);
    }
}
