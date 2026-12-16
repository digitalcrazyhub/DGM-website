<?php declare(strict_types=1);

namespace App\Models;

/**
 * Typed ActivityLog domain entity matching `activity_logs`.
 * Excludes raw IP addresses and sensitive metadata from public serialization.
 */
final readonly class ActivityLog
{
    /**
     * @param array<string, mixed>|null $details
     */
    public function __construct(
        public int $id,
        public ?int $adminUserId,
        public string $actionType,
        public ?string $entityType,
        public ?int $entityId,
        public ?array $details,
        public ?string $userAgent,
        public string $createdAt,
        public ?string $adminName = null,
        public ?string $adminEmail = null,
    ) {
    }

    /**
     * @return array{id: int, admin_user_id: int|null, admin_name: string|null, action_type: string, entity_type: string|null, entity_id: int|null, details: array<string, mixed>|null, created_at: string}
     */
    public function toSafeArray(): array
    {
        return [
            'id' => $this->id,
            'admin_user_id' => $this->adminUserId,
            'admin_name' => $this->adminName,
            'action_type' => $this->actionType,
            'entity_type' => $this->entityType,
            'entity_id' => $this->entityId,
            'details' => $this->details,
            'created_at' => $this->createdAt,
        ];
    }
}
