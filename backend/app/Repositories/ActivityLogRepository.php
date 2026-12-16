<?php declare(strict_types=1);

namespace App\Repositories;

use App\Config\DatabaseConfig;
use App\Models\ActivityLog;
use PDO;

/**
 * Parameterized PDO repository for `activity_logs`.
 */
final class ActivityLogRepository
{
    public function __construct(
        private readonly DatabaseConfig $databaseConfig,
        private readonly ?PDO $pdo = null,
    ) {
    }

    public function connection(): PDO
    {
        return $this->pdo ?? ConnectionFactory::getConnection($this->databaseConfig);
    }

    /**
     * @param array<string, mixed>|null $details
     */
    public function log(
        ?int $adminUserId,
        string $actionType,
        ?string $entityType = null,
        ?int $entityId = null,
        ?array $details = null,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): void {
        $detailsJson = $details !== null && $details !== [] ? json_encode($details, JSON_UNESCAPED_UNICODE) : null;

        $stmt = $this->connection()->prepare(
            'INSERT INTO `activity_logs` (`admin_user_id`, `action_type`, `entity_type`, `entity_id`, `details_json`, `ip_address`, `user_agent`)
             VALUES (:admin_user_id, :action_type, :entity_type, :entity_id, :details_json, :ip_address, :user_agent)'
        );
        $stmt->bindValue(':admin_user_id', $adminUserId, $adminUserId !== null ? PDO::PARAM_INT : PDO::PARAM_NULL);
        $stmt->bindValue(':action_type', mb_substr(trim($actionType), 0, 50, 'UTF-8'), PDO::PARAM_STR);
        $stmt->bindValue(':entity_type', $entityType !== null ? mb_substr(trim($entityType), 0, 40, 'UTF-8') : null, $entityType !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $stmt->bindValue(':entity_id', $entityId, $entityId !== null ? PDO::PARAM_INT : PDO::PARAM_NULL);
        $stmt->bindValue(':details_json', $detailsJson, $detailsJson !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $stmt->bindValue(':ip_address', $ipAddress !== null ? mb_substr($ipAddress, 0, 45, 'UTF-8') : null, $ipAddress !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $stmt->bindValue(':user_agent', $userAgent !== null ? mb_substr($userAgent, 0, 255, 'UTF-8') : null, $userAgent !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $stmt->execute();
    }

    /**
     * @return array{items: list<ActivityLog>, total: int, page: int, per_page: int, total_pages: int}
     */
    public function listPaginated(
        int $page = 1,
        int $perPage = 25,
        ?int $actorId = null,
        ?string $actionType = null,
        ?string $dateFrom = null,
        ?string $dateTo = null,
    ): array {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $offset = ($page - 1) * $perPage;

        $conditions = ['1=1'];
        $params = [];

        if ($actorId !== null && $actorId > 0) {
            $conditions[] = 'a.`admin_user_id` = :actor_id';
            $params[':actor_id'] = $actorId;
        }

        if ($actionType !== null && trim($actionType) !== '') {
            $conditions[] = 'a.`action_type` = :action_type';
            $params[':action_type'] = trim($actionType);
        }

        if ($dateFrom !== null && trim($dateFrom) !== '') {
            $conditions[] = 'a.`created_at` >= :date_from';
            $params[':date_from'] = trim($dateFrom) . ' 00:00:00';
        }

        if ($dateTo !== null && trim($dateTo) !== '') {
            $conditions[] = 'a.`created_at` <= :date_to';
            $params[':date_to'] = trim($dateTo) . ' 23:59:59';
        }

        $whereClause = implode(' AND ', $conditions);
        $pdo = $this->connection();

        $countStmt = $pdo->prepare("SELECT COUNT(*) FROM `activity_logs` a WHERE {$whereClause}");
        foreach ($params as $k => $v) {
            $countStmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $countStmt->execute();
        $total = (int) $countStmt->fetchColumn();
        $totalPages = $total > 0 ? (int) ceil($total / $perPage) : 0;

        $sql = "SELECT a.*, u.`full_name` AS `admin_name`, u.`email` AS `admin_email`
                FROM `activity_logs` a
                LEFT JOIN `admin_users` u ON u.`id` = a.`admin_user_id`
                WHERE {$whereClause}
                ORDER BY a.`created_at` DESC, a.`id` DESC
                LIMIT :offset, :per_page";

        $stmt = $pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->bindValue(':per_page', $perPage, PDO::PARAM_INT);
        $stmt->execute();

        /** @var list<array<string, mixed>> $rows */
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $items = [];

        foreach ($rows as $row) {
            $details = null;
            if (!empty($row['details_json'])) {
                $decoded = json_decode((string) $row['details_json'], true);
                if (is_array($decoded)) {
                    $details = $decoded;
                }
            }

            $items[] = new ActivityLog(
                id: (int) $row['id'],
                adminUserId: $row['admin_user_id'] !== null ? (int) $row['admin_user_id'] : null,
                actionType: (string) $row['action_type'],
                entityType: $row['entity_type'] !== null ? (string) $row['entity_type'] : null,
                entityId: $row['entity_id'] !== null ? (int) $row['entity_id'] : null,
                details: $details,
                userAgent: $row['user_agent'] !== null ? (string) $row['user_agent'] : null,
                createdAt: (string) $row['created_at'],
                adminName: $row['admin_name'] !== null ? (string) $row['admin_name'] : null,
                adminEmail: $row['admin_email'] !== null ? (string) $row['admin_email'] : null,
            );
        }

        return [
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => max(1, $totalPages),
        ];
    }
}
