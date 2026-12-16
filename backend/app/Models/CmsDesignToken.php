<?php declare(strict_types=1);

namespace App\Models;

final readonly class CmsDesignToken
{
    public function __construct(
        public ?int $id,
        public string $tokenKey,
        public string $tokenValue,
        public string $category,
        public ?string $description,
        public ?string $updatedAt,
    ) {
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'token_key' => $this->tokenKey,
            'token_value' => $this->tokenValue,
            'category' => $this->category,
            'description' => $this->description,
            'updated_at' => $this->updatedAt,
        ];
    }
}
