<?php declare(strict_types=1);

namespace App\Models;

final readonly class CmsSection
{
    public function __construct(
        public ?int $id,
        public int $pageId,
        public ?int $reusableSectionId,
        public string $sectionType,
        public string $contentJson,
        public int $sortOrder,
        public bool $isEnabled,
        public string $backgroundVariant,
        public ?string $layoutConfig,
        public ?string $createdAt,
        public ?string $updatedAt,
    ) {
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'page_id' => $this->pageId,
            'reusable_section_id' => $this->reusableSectionId,
            'section_type' => $this->sectionType,
            'content_json' => json_decode($this->contentJson, true) ?? $this->contentJson,
            'sort_order' => $this->sortOrder,
            'is_enabled' => $this->isEnabled,
            'background_variant' => $this->backgroundVariant,
            'layout_config' => $this->layoutConfig ? (json_decode($this->layoutConfig, true) ?? $this->layoutConfig) : null,
            'created_at' => $this->createdAt,
            'updated_at' => $this->updatedAt,
        ];
    }
}
