<?php declare(strict_types=1);

namespace App\Models;

final readonly class CmsWebsiteSetting
{
    public function __construct(
        public ?int $id,
        public string $settingKey,
        public ?string $settingValue,
        public string $category,
        public ?string $description,
        public ?string $updatedAt,
    ) {
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'setting_key' => $this->settingKey,
            'setting_value' => $this->settingValue,
            'category' => $this->category,
            'description' => $this->description,
            'updated_at' => $this->updatedAt,
        ];
    }
}
