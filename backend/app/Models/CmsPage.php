<?php declare(strict_types=1);

namespace App\Models;

final readonly class CmsPage
{
    public function __construct(
        public ?int $id,
        public string $title,
        public string $slug,
        public string $template,
        public bool $navVisible,
        public int $navOrder,
        public string $status,
        public ?string $seoTitle,
        public ?string $seoDescription,
        public ?int $ogImageId,
        public ?string $publishedAt,
        public ?int $createdBy,
        public ?int $updatedBy,
        public ?string $createdAt,
        public ?string $updatedAt,
    ) {
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'slug' => $this->slug,
            'template' => $this->template,
            'nav_visible' => $this->navVisible,
            'nav_order' => $this->navOrder,
            'status' => $this->status,
            'seo_title' => $this->seoTitle,
            'seo_description' => $this->seoDescription,
            'og_image_id' => $this->ogImageId,
            'published_at' => $this->publishedAt,
            'created_by' => $this->createdBy,
            'updated_by' => $this->updatedBy,
            'created_at' => $this->createdAt,
            'updated_at' => $this->updatedAt,
        ];
    }
}
