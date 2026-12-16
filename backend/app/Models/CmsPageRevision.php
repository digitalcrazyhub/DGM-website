<?php declare(strict_types=1);

namespace App\Models;

final readonly class CmsPageRevision
{
    public function __construct(
        public ?int $id,
        public int $pageId,
        public int $revisionNumber,
        public string $title,
        public string $slug,
        public string $template,
        public string $contentJson,
        public string $publishStatus,
        public ?int $publishedBy,
        public ?string $createdAt,
    ) {
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'page_id' => $this->pageId,
            'revision_number' => $this->revisionNumber,
            'title' => $this->title,
            'slug' => $this->slug,
            'template' => $this->template,
            'content_json' => json_decode($this->contentJson, true) ?? $this->contentJson,
            'publish_status' => $this->publishStatus,
            'published_by' => $this->publishedBy,
            'created_at' => $this->createdAt,
        ];
    }
}
