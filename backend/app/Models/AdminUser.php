<?php declare(strict_types=1);

namespace App\Models;

use App\Config\DomainCatalog;

/**
 * Typed AdminUser domain entity mapped to `admin_users`.
 * Strictly prevents password_hash disclosure in debug output and API projections.
 */
final readonly class AdminUser
{
    public function __construct(
        public int $id,
        public string $fullName,
        public string $email,
        private string $passwordHash,
        public string $role,
        public bool $isActive,
        public ?string $lastLoginAt,
        public string $createdAt = '',
        public string $updatedAt = '',
    ) {
    }

    public function passwordHash(): string
    {
        return $this->passwordHash;
    }

    public function isActiveAdmin(): bool
    {
        return $this->id > 0 && $this->isActive && DomainCatalog::isValidRole($this->role);
    }

    /**
     * Safe API profile projection — never includes password_hash or internal diagnostics.
     *
     * @return array{
     *   id: int,
     *   full_name: string,
     *   email: string,
     *   role: string,
     *   is_active: bool,
     *   last_login_at: ?string
     * }
     */
    public function toSafeProfile(): array
    {
        return [
            'id' => $this->id,
            'full_name' => $this->fullName,
            'email' => $this->email,
            'role' => $this->role,
            'is_active' => $this->isActive,
            'last_login_at' => $this->lastLoginAt,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'id' => $this->id,
            'fullName' => $this->fullName,
            'email' => $this->email,
            'passwordHash' => '[REDACTED]',
            'role' => $this->role,
            'isActive' => $this->isActive,
            'lastLoginAt' => $this->lastLoginAt,
        ];
    }
}
