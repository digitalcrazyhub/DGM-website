<?php declare(strict_types=1);

namespace App\Models;

final readonly class CmsNavigationItem
{
    public function __construct(
        public ?int $id,
        public int $menuId,
        public ?int $parentId,
        public string $label,
        public string $url,
        public ?int $pageId,
        public int $displayOrder,
        public bool $isActive,
        public bool $targetBlank,
    ) {
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'menu_id' => $this->menuId,
            'parent_id' => $this->parentId,
            'label' => $this->label,
            'url' => $this->url,
            'page_id' => $this->pageId,
            'display_order' => $this->displayOrder,
            'is_active' => $this->isActive,
            'target_blank' => $this->targetBlank,
        ];
    }
}
