<?php declare(strict_types=1);

namespace App\Models;

final readonly class CmsNavigationMenu
{
    public function __construct(
        public ?int $id,
        public string $name,
        public string $slug,
    ) {
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
        ];
    }
}
