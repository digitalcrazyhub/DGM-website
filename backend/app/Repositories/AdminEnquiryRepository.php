<?php declare(strict_types=1);

namespace App\Repositories;

use App\Config\DatabaseConfig;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Parameterized PDO repository for admin dashboard aggregation, enquiry search, filtering,
 * pagination, status updates, internal notes, and assignment management.
 */
final class AdminEnquiryRepository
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
     * @return array{total: int, new: int, in_progress: int, converted: int, closed: int, by_status: array<string, int>, recent_enquiries: list<array<string, mixed>>}
     */
    public function getDashboardSummary(): array
    {
        $pdo = $this->connection();

        $totalsStmt = $pdo->query(
            'SELECT 
                COUNT(*) AS `total`,
                SUM(CASE WHEN `status` = "new" THEN 1 ELSE 0 END) AS `new_count`,
                SUM(CASE WHEN `status` IN ("contacted", "follow_up", "quoted") THEN 1 ELSE 0 END) AS `in_progress_count`,
                SUM(CASE WHEN `status` = "converted" THEN 1 ELSE 0 END) AS `converted_count`,
                SUM(CASE WHEN `status` = "closed" THEN 1 ELSE 0 END) AS `closed_count`
             FROM `enquiries`'
        );
        /** @var array{total: string|null, new_count: string|null, in_progress_count: string|null, converted_count: string|null, closed_count: string|null}|false $totalsRow */
        $totalsRow = $totalsStmt->fetch(PDO::FETCH_ASSOC);

        $total = $totalsRow ? (int) $totalsRow['total'] : 0;
        $newCount = $totalsRow ? (int) $totalsRow['new_count'] : 0;
        $inProgressCount = $totalsRow ? (int) $totalsRow['in_progress_count'] : 0;
        $convertedCount = $totalsRow ? (int) $totalsRow['converted_count'] : 0;
        $closedCount = $totalsRow ? (int) $totalsRow['closed_count'] : 0;

        $statusGroupStmt = $pdo->query('SELECT `status`, COUNT(*) AS `cnt` FROM `enquiries` GROUP BY `status`');
        /** @var list<array{status: string, cnt: string|int}> $statusRows */
        $statusRows = $statusGroupStmt->fetchAll(PDO::FETCH_ASSOC);
        $byStatus = [
            'new' => 0,
            'contacted' => 0,
            'follow_up' => 0,
            'quoted' => 0,
            'converted' => 0,
            'closed' => 0,
        ];
        foreach ($statusRows as $row) {
            $byStatus[(string) $row['status']] = (int) $row['cnt'];
        }

        $recentStmt = $pdo->query(
            'SELECT e.`id`, e.`reference_code`, e.`full_name`, e.`email`, e.`phone`, e.`property_type`, e.`enquiry_type`, 
                    e.`status`, e.`created_at`, s.`slug` AS `service_slug`, s.`name` AS `service_name`,
                    a.`full_name` AS `assigned_admin_name`
             FROM `enquiries` e
             LEFT JOIN `services` s ON s.`id` = e.`service_id`
             LEFT JOIN `admin_users` a ON a.`id` = e.`assigned_admin_id`
             ORDER BY e.`created_at` DESC, e.`id` DESC
             LIMIT 10'
        );
        /** @var list<array<string, mixed>> $recentEnquiries */
        $recentEnquiries = $recentStmt->fetchAll(PDO::FETCH_ASSOC);

        return [
            'total' => $total,
            'new' => $newCount,
            'in_progress' => $inProgressCount,
            'converted' => $convertedCount,
            'closed' => $closedCount,
            'by_status' => $byStatus,
            'recent_enquiries' => $recentEnquiries,
        ];
    }

    /**
     * @param array{page?: int, per_page?: int, q?: string, status?: string, enquiry_type?: string, service_slug?: string, property_type?: string, date_from?: string, date_to?: string, assigned_admin_id?: int, sort?: string, order?: string} $filters
     * @return array{items: list<array<string, mixed>>, total: int, page: int, per_page: int, total_pages: int}
     */
    public function listPaginated(array $filters): array
    {
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = max(1, min(100, (int) ($filters['per_page'] ?? 25)));
        $offset = ($page - 1) * $perPage;

        $conditions = ['1=1'];
        $params = [];

        if (!empty($filters['q'])) {
            $searchTerm = '%' . trim((string) $filters['q']) . '%';
            $conditions[] = '(e.`reference_code` LIKE :q1 OR e.`full_name` LIKE :q2 OR e.`email` LIKE :q3 OR e.`phone` LIKE :q4 OR e.`phone_digits` LIKE :q5)';
            $params[':q1'] = $searchTerm;
            $params[':q2'] = $searchTerm;
            $params[':q3'] = $searchTerm;
            $params[':q4'] = $searchTerm;
            $params[':q5'] = $searchTerm;
        }

        if (!empty($filters['status'])) {
            $conditions[] = 'e.`status` = :status';
            $params[':status'] = trim((string) $filters['status']);
        }

        if (!empty($filters['enquiry_type'])) {
            $conditions[] = 'e.`enquiry_type` = :enquiry_type';
            $params[':enquiry_type'] = trim((string) $filters['enquiry_type']);
        }

        if (!empty($filters['service_slug'])) {
            $conditions[] = 's.`slug` = :service_slug';
            $params[':service_slug'] = trim((string) $filters['service_slug']);
        }

        if (!empty($filters['property_type'])) {
            $conditions[] = 'e.`property_type` = :property_type';
            $params[':property_type'] = trim((string) $filters['property_type']);
        }

        if (!empty($filters['date_from'])) {
            $conditions[] = 'e.`created_at` >= :date_from';
            $params[':date_from'] = trim((string) $filters['date_from']) . ' 00:00:00';
        }

        if (!empty($filters['date_to'])) {
            $conditions[] = 'e.`created_at` <= :date_to';
            $params[':date_to'] = trim((string) $filters['date_to']) . ' 23:59:59';
        }

        if (!empty($filters['assigned_admin_id'])) {
            $conditions[] = 'e.`assigned_admin_id` = :assigned_admin_id';
            $params[':assigned_admin_id'] = (int) $filters['assigned_admin_id'];
        }

        $allowedSorts = [
            'created_at' => 'e.`created_at`',
            'reference_code' => 'e.`reference_code`',
            'full_name' => 'e.`full_name`',
            'status' => 'e.`status`',
            'enquiry_type' => 'e.`enquiry_type`',
        ];
        $sortKey = (string) ($filters['sort'] ?? 'created_at');
        $orderByCol = $allowedSorts[$sortKey] ?? 'e.`created_at`';
        $orderDir = strtoupper((string) ($filters['order'] ?? 'DESC')) === 'ASC' ? 'ASC' : 'DESC';

        $whereClause = implode(' AND ', $conditions);
        $pdo = $this->connection();

        $countStmt = $pdo->prepare(
            "SELECT COUNT(*) 
             FROM `enquiries` e 
             LEFT JOIN `services` s ON s.`id` = e.`service_id` 
             WHERE {$whereClause}"
        );
        foreach ($params as $k => $v) {
            $countStmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $countStmt->execute();
        $total = (int) $countStmt->fetchColumn();
        $totalPages = $total > 0 ? (int) ceil($total / $perPage) : 0;

        $sql = "SELECT e.*, s.`slug` AS `service_slug`, s.`name` AS `service_name`,
                       a.`full_name` AS `assigned_admin_name`, a.`email` AS `assigned_admin_email`
                FROM `enquiries` e
                LEFT JOIN `services` s ON s.`id` = e.`service_id`
                LEFT JOIN `admin_users` a ON a.`id` = e.`assigned_admin_id`
                WHERE {$whereClause}
                ORDER BY {$orderByCol} {$orderDir}, e.`id` DESC
                LIMIT :offset, :per_page";

        $stmt = $pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->bindValue(':per_page', $perPage, PDO::PARAM_INT);
        $stmt->execute();

        /** @var list<array<string, mixed>> $items */
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return [
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => max(1, $totalPages),
        ];
    }

    /**
     * @return array{enquiry: array<string, mixed>, history: list<array<string, mixed>>}|null
     */
    public function findByIdWithHistory(int $enquiryId): ?array
    {
        if ($enquiryId <= 0) {
            return null;
        }

        $pdo = $this->connection();
        $enquiryStmt = $pdo->prepare(
            'SELECT e.*, s.`slug` AS `service_slug`, s.`name` AS `service_name`,
                    a.`full_name` AS `assigned_admin_name`, a.`email` AS `assigned_admin_email`
             FROM `enquiries` e
             LEFT JOIN `services` s ON s.`id` = e.`service_id`
             LEFT JOIN `admin_users` a ON a.`id` = e.`assigned_admin_id`
             WHERE e.`id` = :id
             LIMIT 1'
        );
        $enquiryStmt->bindValue(':id', $enquiryId, PDO::PARAM_INT);
        $enquiryStmt->execute();

        /** @var array<string, mixed>|false $enquiryRow */
        $enquiryRow = $enquiryStmt->fetch(PDO::FETCH_ASSOC);
        if ($enquiryRow === false) {
            return null;
        }

        $historyStmt = $pdo->prepare(
            'SELECT h.*, u.`full_name` AS `admin_name`, u.`email` AS `admin_email`
             FROM `enquiry_status_history` h
             LEFT JOIN `admin_users` u ON u.`id` = h.`changed_by_admin_id`
             WHERE h.`enquiry_id` = :enquiry_id
             ORDER BY h.`created_at` ASC, h.`id` ASC'
        );
        $historyStmt->bindValue(':enquiry_id', $enquiryId, PDO::PARAM_INT);
        $historyStmt->execute();

        /** @var list<array<string, mixed>> $historyRows */
        $historyRows = $historyStmt->fetchAll(PDO::FETCH_ASSOC);

        return [
            'enquiry' => $enquiryRow,
            'history' => $historyRows,
        ];
    }

    /**
     * @return array{found: bool, changed: bool, old_status: string|null, new_status: string}
     */
    public function updateStatus(int $enquiryId, string $newStatus, int $adminId, ?string $remark = null): array
    {
        $pdo = $this->connection();
        $startedTransaction = !$pdo->inTransaction();
        if ($startedTransaction) {
            $pdo->beginTransaction();
        }

        try {
            $getStmt = $pdo->prepare('SELECT `status` FROM `enquiries` WHERE `id` = :id FOR UPDATE');
            $getStmt->bindValue(':id', $enquiryId, PDO::PARAM_INT);
            $getStmt->execute();
            $oldStatus = $getStmt->fetchColumn();
            if ($oldStatus === false) {
                if ($startedTransaction && $pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                return [
                    'found' => false,
                    'changed' => false,
                    'old_status' => null,
                    'new_status' => $newStatus,
                ];
            }

            if ((string) $oldStatus === $newStatus) {
                if ($startedTransaction && $pdo->inTransaction()) {
                    $pdo->commit();
                }
                return [
                    'found' => true,
                    'changed' => false,
                    'old_status' => (string) $oldStatus,
                    'new_status' => $newStatus,
                ];
            }

            $updateStmt = $pdo->prepare('UPDATE `enquiries` SET `status` = :status WHERE `id` = :id LIMIT 1');
            $updateStmt->bindValue(':status', $newStatus, PDO::PARAM_STR);
            $updateStmt->bindValue(':id', $enquiryId, PDO::PARAM_INT);
            $updateStmt->execute();

            $historyStmt = $pdo->prepare(
                'INSERT INTO `enquiry_status_history` (
                    `enquiry_id`, `entry_type`, `old_status`, `new_status`, `changed_by_admin_id`, `remark`
                 ) VALUES (
                    :enquiry_id, "status_change", :old_status, :new_status, :changed_by_admin_id, :remark
                 )'
            );
            $historyStmt->bindValue(':enquiry_id', $enquiryId, PDO::PARAM_INT);
            $historyStmt->bindValue(':old_status', (string) $oldStatus, PDO::PARAM_STR);
            $historyStmt->bindValue(':new_status', $newStatus, PDO::PARAM_STR);
            $historyStmt->bindValue(':changed_by_admin_id', $adminId, PDO::PARAM_INT);
            $historyStmt->bindValue(':remark', $remark !== null && trim($remark) !== '' ? mb_substr(trim($remark), 0, 1000, 'UTF-8') : 'Status updated by admin.', PDO::PARAM_STR);
            $historyStmt->execute();

            if ($startedTransaction) {
                $pdo->commit();
            }

            return [
                'found' => true,
                'changed' => true,
                'old_status' => (string) $oldStatus,
                'new_status' => $newStatus,
            ];
        } catch (Throwable $e) {
            if ($startedTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public function addNote(int $enquiryId, string $noteContent, int $adminId, ?string $followUpAt = null): int
    {
        $pdo = $this->connection();
        $startedTransaction = !$pdo->inTransaction();
        if ($startedTransaction) {
            $pdo->beginTransaction();
        }

        try {
            // Check enquiry exists
            $chk = $pdo->prepare('SELECT `status` FROM `enquiries` WHERE `id` = :id LIMIT 1');
            $chk->bindValue(':id', $enquiryId, PDO::PARAM_INT);
            $chk->execute();
            $currentStatus = $chk->fetchColumn();
            if ($currentStatus === false) {
                throw new RuntimeException('Enquiry not found.');
            }

            $stmt = $pdo->prepare(
                'INSERT INTO `enquiry_status_history` (
                    `enquiry_id`, `entry_type`, `old_status`, `new_status`, `changed_by_admin_id`, `remark`, `follow_up_at`
                 ) VALUES (
                    :enquiry_id, "note", NULL, :current_status, :changed_by_admin_id, :remark, :follow_up_at
                 )'
            );
            $stmt->bindValue(':enquiry_id', $enquiryId, PDO::PARAM_INT);
            $stmt->bindValue(':current_status', (string) $currentStatus, PDO::PARAM_STR);
            $stmt->bindValue(':changed_by_admin_id', $adminId, PDO::PARAM_INT);
            $stmt->bindValue(':remark', mb_substr(trim($noteContent), 0, 1000, 'UTF-8'), PDO::PARAM_STR);
            $stmt->bindValue(':follow_up_at', $followUpAt !== null && trim($followUpAt) !== '' ? trim($followUpAt) : null, $followUpAt !== null && trim($followUpAt) !== '' ? PDO::PARAM_STR : PDO::PARAM_NULL);
            $stmt->execute();

            $noteId = (int) $pdo->lastInsertId();

            if ($startedTransaction) {
                $pdo->commit();
            }

            return $noteId;
        } catch (Throwable $e) {
            if ($startedTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @return array{found: bool, changed: bool, old_assigned_admin_id: int|null, new_assigned_admin_id: int|null}
     */
    public function updateAssignment(int $enquiryId, ?int $assignedAdminId, int $actingAdminId): array
    {
        $pdo = $this->connection();
        $startedTransaction = !$pdo->inTransaction();
        if ($startedTransaction) {
            $pdo->beginTransaction();
        }

        try {
            $isMySql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
            $chk = $pdo->prepare(
                'SELECT `assigned_admin_id`, `status` FROM `enquiries` WHERE `id` = :id' . ($isMySql ? ' FOR UPDATE' : '')
            );
            $chk->bindValue(':id', $enquiryId, PDO::PARAM_INT);
            $chk->execute();
            $row = $chk->fetch(PDO::FETCH_ASSOC);
            if ($row === false) {
                if ($startedTransaction && $pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                return [
                    'found' => false,
                    'changed' => false,
                    'old_assigned_admin_id' => null,
                    'new_assigned_admin_id' => $assignedAdminId,
                ];
            }

            $oldAssignedAdminId = $row['assigned_admin_id'] !== null ? (int) $row['assigned_admin_id'] : null;
            if ($oldAssignedAdminId === $assignedAdminId) {
                if ($startedTransaction && $pdo->inTransaction()) {
                    $pdo->commit();
                }
                return [
                    'found' => true,
                    'changed' => false,
                    'old_assigned_admin_id' => $oldAssignedAdminId,
                    'new_assigned_admin_id' => $assignedAdminId,
                ];
            }

            $stmt = $pdo->prepare(
                'UPDATE `enquiries` SET `assigned_admin_id` = :admin_id WHERE `id` = :id' . ($isMySql ? ' LIMIT 1' : '')
            );
            $stmt->bindValue(':admin_id', $assignedAdminId, $assignedAdminId !== null ? PDO::PARAM_INT : PDO::PARAM_NULL);
            $stmt->bindValue(':id', $enquiryId, PDO::PARAM_INT);
            $stmt->execute();

            if ($startedTransaction) {
                $pdo->commit();
            }

            return [
                'found' => true,
                'changed' => true,
                'old_assigned_admin_id' => $oldAssignedAdminId,
                'new_assigned_admin_id' => $assignedAdminId,
            ];
        } catch (Throwable $e) {
            if ($startedTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}
