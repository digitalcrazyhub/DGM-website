<?php declare(strict_types=1);

namespace App\Repositories;

use App\Config\DatabaseConfig;
use App\Models\Notification;
use PDO;

/**
 * Parameterized PDO repository for `notifications`.
 */
final class NotificationRepository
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

    public function create(
        ?int $adminUserId,
        string $type,
        string $title,
        string $message,
        ?string $entityType = null,
        ?int $entityId = null,
    ): void {
        $stmt = $this->connection()->prepare(
            'INSERT INTO `notifications` (`admin_user_id`, `type`, `title`, `message`, `entity_type`, `entity_id`)
             VALUES (:admin_user_id, :type, :title, :message, :entity_type, :entity_id)'
        );
        $stmt->bindValue(':admin_user_id', $adminUserId, $adminUserId !== null ? PDO::PARAM_INT : PDO::PARAM_NULL);
        $stmt->bindValue(':type', mb_substr(trim($type), 0, 40, 'UTF-8'), PDO::PARAM_STR);
        $stmt->bindValue(':title', mb_substr(trim($title), 0, 140, 'UTF-8'), PDO::PARAM_STR);
        $stmt->bindValue(':message', mb_substr(trim($message), 0, 500, 'UTF-8'), PDO::PARAM_STR);
        $stmt->bindValue(':entity_type', $entityType !== null ? mb_substr(trim($entityType), 0, 40, 'UTF-8') : null, $entityType !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $stmt->bindValue(':entity_id', $entityId, $entityId !== null ? PDO::PARAM_INT : PDO::PARAM_NULL);
        $stmt->execute();
    }

    /**
     * @return array{items: list<Notification>, total: int, unread_count: int, page: int, per_page: int, total_pages: int}
     */
    public function listForAdmin(int $adminId, bool $unreadOnly = false, int $page = 1, int $perPage = 25): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $offset = ($page - 1) * $perPage;

        $pdo = $this->connection();

        // Broadcast notifications are stored once (`admin_user_id IS NULL`). Hidden
        // read-receipt rows provide independent read state for each administrator.
        $baseWhere = '`type` <> :receipt_type AND (`admin_user_id` = :admin_id OR `admin_user_id` IS NULL)';
        $unreadCondition = '(
            (`admin_user_id` IS NOT NULL AND `is_read` = 0)
            OR (
                `admin_user_id` IS NULL
                AND NOT EXISTS (
                    SELECT 1 FROM `notifications` nr
                    WHERE nr.`type` = :nr_receipt_type
                      AND nr.`admin_user_id` = :receipt_admin_id
                      AND nr.`entity_type` = :receipt_entity_type
                      AND nr.`entity_id` = `notifications`.`id`
                )
            )
        )';

        $baseParams = [
            ':receipt_type' => '__broadcast_read_receipt',
            ':admin_id' => $adminId,
        ];
        $unreadParams = [
            ':nr_receipt_type' => '__broadcast_read_receipt',
            ':receipt_admin_id' => $adminId,
            ':receipt_entity_type' => 'notification',
        ];

        $listWhere = $unreadOnly ? "{$baseWhere} AND {$unreadCondition}" : $baseWhere;
        $listFilterParams = $unreadOnly ? ($baseParams + $unreadParams) : $baseParams;

        $countStmt = $pdo->prepare("SELECT COUNT(*) FROM `notifications` WHERE {$listWhere}");
        foreach ($listFilterParams as $k => $v) {
            $countStmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $countStmt->execute();
        $total = (int) $countStmt->fetchColumn();
        $totalPages = $total > 0 ? (int) ceil($total / $perPage) : 0;

        $unreadStmt = $pdo->prepare(
            "SELECT COUNT(*) FROM `notifications` WHERE {$baseWhere} AND {$unreadCondition}"
        );
        foreach (($baseParams + $unreadParams) as $k => $v) {
            $unreadStmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $unreadStmt->execute();
        $unreadCount = (int) $unreadStmt->fetchColumn();

        $sql = "SELECT `notifications`.*,
                       CASE
                           WHEN `notifications`.`admin_user_id` IS NULL THEN (
                               SELECT MAX(nr.`read_at`)
                               FROM `notifications` nr
                               WHERE nr.`type` = :select_receipt_type
                                 AND nr.`admin_user_id` = :select_receipt_admin_id
                                 AND nr.`entity_type` = :select_receipt_entity_type
                                 AND nr.`entity_id` = `notifications`.`id`
                           )
                           ELSE `notifications`.`read_at`
                       END AS `effective_read_at`,
                       CASE
                           WHEN `notifications`.`admin_user_id` IS NULL THEN (
                               CASE
                                   WHEN EXISTS (
                                       SELECT 1
                                       FROM `notifications` nr
                                       WHERE nr.`type` = :flag_receipt_type
                                         AND nr.`admin_user_id` = :flag_receipt_admin_id
                                         AND nr.`entity_type` = :flag_receipt_entity_type
                                         AND nr.`entity_id` = `notifications`.`id`
                                   ) THEN 1
                                   ELSE 0
                               END
                           )
                           ELSE `notifications`.`is_read`
                       END AS `effective_is_read`
                FROM `notifications`
                WHERE {$listWhere}
                ORDER BY `notifications`.`created_at` DESC, `notifications`.`id` DESC
                LIMIT :offset, :per_page";

        $listParams = $listFilterParams + [
            ':select_receipt_type' => '__broadcast_read_receipt',
            ':select_receipt_admin_id' => $adminId,
            ':select_receipt_entity_type' => 'notification',
            ':flag_receipt_type' => '__broadcast_read_receipt',
            ':flag_receipt_admin_id' => $adminId,
            ':flag_receipt_entity_type' => 'notification',
        ];

        $stmt = $pdo->prepare($sql);
        foreach ($listParams as $k => $v) {
            $stmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->bindValue(':per_page', $perPage, PDO::PARAM_INT);
        $stmt->execute();

        /** @var list<array<string, mixed>> $rows */
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $items = [];

        foreach ($rows as $row) {
            $items[] = new Notification(
                id: (int) $row['id'],
                adminUserId: $row['admin_user_id'] !== null ? (int) $row['admin_user_id'] : null,
                type: (string) $row['type'],
                title: (string) $row['title'],
                message: (string) $row['message'],
                entityType: $row['entity_type'] !== null ? (string) $row['entity_type'] : null,
                entityId: $row['entity_id'] !== null ? (int) $row['entity_id'] : null,
                isRead: ((int) $row['effective_is_read']) === 1,
                readAt: $row['effective_read_at'] !== null ? (string) $row['effective_read_at'] : null,
                createdAt: (string) $row['created_at'],
            );
        }

        return [
            'items' => $items,
            'total' => $total,
            'unread_count' => $unreadCount,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => max(1, $totalPages),
        ];
    }

    public function markAsRead(int $notificationId, int $adminId): bool
    {
        $pdo = $this->connection();
        $startedTransaction = !$pdo->inTransaction();
        if ($startedTransaction) {
            $pdo->beginTransaction();
        }

        try {
            $find = $pdo->prepare(
                'SELECT `id`, `admin_user_id`, `is_read`
                 FROM `notifications`
                 WHERE `id` = :id
                   AND `type` <> :receipt_type
                   AND (`admin_user_id` = :admin_id OR `admin_user_id` IS NULL)
                 LIMIT 1'
            );
            $find->bindValue(':id', $notificationId, PDO::PARAM_INT);
            $find->bindValue(':receipt_type', '__broadcast_read_receipt', PDO::PARAM_STR);
            $find->bindValue(':admin_id', $adminId, PDO::PARAM_INT);
            $find->execute();
            $row = $find->fetch(PDO::FETCH_ASSOC);
            if ($row === false) {
                if ($startedTransaction && $pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                return false;
            }

            if ($row['admin_user_id'] === null) {
                $receipt = $pdo->prepare(
                    'SELECT `id` FROM `notifications`
                     WHERE `type` = :receipt_type
                       AND `admin_user_id` = :admin_id
                       AND `entity_type` = :entity_type
                       AND `entity_id` = :entity_id
                     LIMIT 1'
                );
                $receipt->bindValue(':receipt_type', '__broadcast_read_receipt', PDO::PARAM_STR);
                $receipt->bindValue(':admin_id', $adminId, PDO::PARAM_INT);
                $receipt->bindValue(':entity_type', 'notification', PDO::PARAM_STR);
                $receipt->bindValue(':entity_id', $notificationId, PDO::PARAM_INT);
                $receipt->execute();
                if ($receipt->fetchColumn() !== false) {
                    if ($startedTransaction && $pdo->inTransaction()) {
                        $pdo->commit();
                    }
                    return false;
                }

                $insert = $pdo->prepare(
                    'INSERT INTO `notifications`
                     (`admin_user_id`, `type`, `title`, `message`, `entity_type`, `entity_id`, `is_read`, `read_at`)
                     VALUES (:admin_id, :receipt_type, :title, :message, :entity_type, :entity_id, 1, :read_at)'
                );
                $insert->bindValue(':admin_id', $adminId, PDO::PARAM_INT);
                $insert->bindValue(':receipt_type', '__broadcast_read_receipt', PDO::PARAM_STR);
                $insert->bindValue(':title', 'Broadcast read receipt', PDO::PARAM_STR);
                $insert->bindValue(':message', 'Read by administrator.', PDO::PARAM_STR);
                $insert->bindValue(':entity_type', 'notification', PDO::PARAM_STR);
                $insert->bindValue(':entity_id', $notificationId, PDO::PARAM_INT);
                $insert->bindValue(':read_at', gmdate('Y-m-d H:i:s'), PDO::PARAM_STR);
                $insert->execute();
            } else {
                if ((int) $row['is_read'] === 1) {
                    if ($startedTransaction && $pdo->inTransaction()) {
                        $pdo->commit();
                    }
                    return false;
                }
                $update = $pdo->prepare(
                    'UPDATE `notifications`
                     SET `is_read` = 1, `read_at` = :read_at
                     WHERE `id` = :id
                       AND `admin_user_id` = :admin_id
                       AND `is_read` = 0'
                );
                $update->bindValue(':id', $notificationId, PDO::PARAM_INT);
                $update->bindValue(':admin_id', $adminId, PDO::PARAM_INT);
                $update->bindValue(':read_at', gmdate('Y-m-d H:i:s'), PDO::PARAM_STR);
                $update->execute();
                if ($update->rowCount() <= 0) {
                    if ($startedTransaction && $pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    return false;
                }
            }

            if ($startedTransaction) {
                $pdo->commit();
            }
            return true;
        } catch (\Throwable $exception) {
            if ($startedTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }
}
