<?php declare(strict_types=1);

namespace App\Models;

final readonly class CmsFooterColumn
{
    public function __construct(
        public ?int $id,
        public string $title,
        public int $displayOrder,
    ) {
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'display_order' => $this->displayOrder,
        ];
    }
}
