<?php declare(strict_types=1);

namespace App\Models;

/**
 * Typed Notification domain entity matching `notifications`.
 */
final readonly class Notification
{
    public function __construct(
        public int $id,
        public ?int $adminUserId,
        public string $type,
        public string $title,
        public string $message,
        public ?string $entityType,
        public ?int $entityId,
        public bool $isRead,
        public ?string $readAt,
        public string $createdAt,
    ) {
    }

    /**
     * @return array{id: int, admin_user_id: int|null, type: string, title: string, message: string, entity_type: string|null, entity_id: int|null, is_read: bool, read_at: string|null, created_at: string}
     */
    public function toSafeArray(): array
    {
        return [
            'id' => $this->id,
            'admin_user_id' => $this->adminUserId,
            'type' => $this->type,
            'title' => $this->title,
            'message' => $this->message,
            'entity_type' => $this->entityType,
            'entity_id' => $this->entityId,
            'is_read' => $this->isRead,
            'read_at' => $this->readAt,
            'created_at' => $this->createdAt,
        ];
    }
}
