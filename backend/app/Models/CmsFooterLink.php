<?php declare(strict_types=1);

namespace App\Models;

final readonly class CmsFooterLink
{
    public function __construct(
        public ?int $id,
        public int $columnId,
        public string $label,
        public string $url,
        public int $displayOrder,
    ) {
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'column_id' => $this->columnId,
            'label' => $this->label,
            'url' => $this->url,
            'display_order' => $this->displayOrder,
        ];
    }
}
