<?php declare(strict_types=1);

namespace App\Repositories;

use App\Config\DatabaseConfig;
use App\Config\DomainCatalog;
use App\Models\AdminUser;
use App\Utils\Sanitizer;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Parameterized PDO repository for `admin_users`.
 * Enforces normalized email lookups, strict role validation, and safe error handling.
 */
final class AdminUserRepository
{
    public function __construct(
        private readonly DatabaseConfig $databaseConfig,
    ) {
    }

    public function connection(): PDO
    {
        return ConnectionFactory::getConnection($this->databaseConfig);
    }

    public function findByEmail(string $email): ?AdminUser
    {
        $normalized = Sanitizer::normalizeEmail($email);
        if ($normalized === '') {
            return null;
        }

        $stmt = $this->connection()->prepare(
            'SELECT `id`, `full_name`, `email`, `password_hash`, `role`, `is_active`, `last_login_at`, `created_at`, `updated_at`
             FROM `admin_users`
             WHERE `email` = :email
             LIMIT 1'
        );
        $stmt->bindValue(':email', $normalized, PDO::PARAM_STR);
        $stmt->execute();

        /** @var array<string, mixed>|false $row */
        $row = $stmt->fetch();
        return $row !== false ? $this->hydrate($row) : null;
    }

    public function findById(int $id): ?AdminUser
    {
        if ($id <= 0) {
            return null;
        }

        $stmt = $this->connection()->prepare(
            'SELECT `id`, `full_name`, `email`, `password_hash`, `role`, `is_active`, `last_login_at`, `created_at`, `updated_at`
             FROM `admin_users`
             WHERE `id` = :id
             LIMIT 1'
        );
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->execute();

        /** @var array<string, mixed>|false $row */
        $row = $stmt->fetch();
        return $row !== false ? $this->hydrate($row) : null;
    }

    public function isActiveAdmin(int $id): bool
    {
        if ($id <= 0) {
            return false;
        }

        $stmt = $this->connection()->prepare(
            'SELECT `is_active`, `role` FROM `admin_users` WHERE `id` = :id LIMIT 1'
        );
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->execute();

        /** @var array{is_active: int|string, role: string}|false $row */
        $row = $stmt->fetch();
        if ($row === false) {
            return false;
        }

        return ((int) $row['is_active']) === 1 && DomainCatalog::isValidRole((string) $row['role']);
    }

    public function hasAnyAdmin(): bool
    {
        $stmt = $this->connection()->query('SELECT 1 FROM `admin_users` LIMIT 1');
        return $stmt !== false && $stmt->fetchColumn() !== false;
    }

    public function hasAnySuperAdmin(): bool
    {
        $stmt = $this->connection()->prepare(
            "SELECT 1 FROM `admin_users` WHERE `role` = 'super_admin' LIMIT 1"
        );
        $stmt->execute();
        return $stmt->fetchColumn() !== false;
    }

    public function create(
        string $fullName,
        string $email,
        string $passwordHash,
        string $role = 'staff',
        bool $isActive = true,
    ): AdminUser {
        $cleanName = Sanitizer::cleanSingleLine($fullName);
        $normalizedEmail = Sanitizer::normalizeEmail($email);

        if ($cleanName === '' || mb_strlen($cleanName, 'UTF-8') > 120) {
            throw new InvalidArgumentException('Administrator full name must be between 1 and 120 characters.');
        }

        if ($normalizedEmail === '' || mb_strlen($normalizedEmail, 'UTF-8') > 190 || filter_var($normalizedEmail, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException('Administrator email address is invalid.');
        }

        if (!DomainCatalog::isValidRole($role)) {
            throw new InvalidArgumentException('Unsupported administrator role specified.');
        }

        if ($passwordHash === '') {
            throw new InvalidArgumentException('Password hash cannot be empty.');
        }

        $pdo = $this->connection();
        $startedTransaction = !$pdo->inTransaction();
        if ($startedTransaction) {
            $pdo->beginTransaction();
        }

        try {
            $dupStmt = $pdo->prepare('SELECT 1 FROM `admin_users` WHERE `email` = :email LIMIT 1 FOR UPDATE');
            $dupStmt->bindValue(':email', $normalizedEmail, PDO::PARAM_STR);
            $dupStmt->execute();
            if ($dupStmt->fetchColumn() !== false) {
                throw new RuntimeException('An administrator account with this email address already exists.');
            }

            $insert = $pdo->prepare(
                'INSERT INTO `admin_users` (`full_name`, `email`, `password_hash`, `role`, `is_active`)
                 VALUES (:full_name, :email, :password_hash, :role, :is_active)'
            );
            $insert->bindValue(':full_name', $cleanName, PDO::PARAM_STR);
            $insert->bindValue(':email', $normalizedEmail, PDO::PARAM_STR);
            $insert->bindValue(':password_hash', $passwordHash, PDO::PARAM_STR);
            $insert->bindValue(':role', $role, PDO::PARAM_STR);
            $insert->bindValue(':is_active', $isActive ? 1 : 0, PDO::PARAM_INT);
            $insert->execute();

            $createdId = (int) $pdo->lastInsertId();
            if ($startedTransaction) {
                $pdo->commit();
            }

            $created = $this->findById($createdId);
            if ($created === null) {
                throw new RuntimeException('Unable to load newly created administrator account.');
            }

            return $created;
        } catch (Throwable $exception) {
            if ($startedTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($exception instanceof InvalidArgumentException || $exception instanceof RuntimeException) {
                throw $exception;
            }
            throw new RuntimeException('Unable to persist administrator record.');
        }
    }

    public function updateLastLogin(int $adminId, string $utcTimestamp): void
    {
        if ($adminId <= 0) {
            return;
        }

        $stmt = $this->connection()->prepare(
            'UPDATE `admin_users` SET `last_login_at` = :last_login_at WHERE `id` = :id LIMIT 1'
        );
        $stmt->bindValue(':last_login_at', $utcTimestamp, PDO::PARAM_STR);
        $stmt->bindValue(':id', $adminId, PDO::PARAM_INT);
        $stmt->execute();
    }

    /**
     * List active administrators eligible for enquiry assignment (excludes credential fields).
     *
     * @return list<array{id: int, full_name: string, role: string}>
     */
    public function listActiveAssignees(): array
    {
        $stmt = $this->connection()->query(
            "SELECT `id`, `full_name`, `role`
             FROM `admin_users`
             WHERE `is_active` = 1 AND `role` IN ('super_admin', 'manager', 'staff')
             ORDER BY `full_name` ASC, `id` ASC"
        );
        /** @var list<array{id: int|string, full_name: string, role: string}> $rows */
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $assignees = [];
        foreach ($rows as $row) {
            $assignees[] = [
                'id' => (int) $row['id'],
                'full_name' => (string) $row['full_name'],
                'role' => (string) $row['role'],
            ];
        }

        return $assignees;
    }

    public function updatePasswordHash(int $adminId, string $newPasswordHash): void
    {
        if ($adminId <= 0 || $newPasswordHash === '') {
            return;
        }

        $stmt = $this->connection()->prepare(
            'UPDATE `admin_users` SET `password_hash` = :password_hash WHERE `id` = :id LIMIT 1'
        );
        $stmt->bindValue(':password_hash', $newPasswordHash, PDO::PARAM_STR);
        $stmt->bindValue(':id', $adminId, PDO::PARAM_INT);
        $stmt->execute();
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrate(array $row): AdminUser
    {
        return new AdminUser(
            id: (int) $row['id'],
            fullName: (string) $row['full_name'],
            email: (string) $row['email'],
            passwordHash: (string) $row['password_hash'],
            role: (string) $row['role'],
            isActive: ((int) $row['is_active']) === 1,
            lastLoginAt: $row['last_login_at'] !== null ? (string) $row['last_login_at'] : null,
            createdAt: (string) ($row['created_at'] ?? ''),
            updatedAt: (string) ($row['updated_at'] ?? ''),
        );
    }
}
