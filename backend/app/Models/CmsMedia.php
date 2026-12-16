<?php declare(strict_types=1);

namespace App\Models;

final readonly class CmsMedia
{
    public string $storedFilename;
    public string $storagePath;

    public function __construct(
        public ?int $id,
        public string $filename,
        public string $originalName,
        public string $mimeType,
        public int $fileSize,
        public ?int $width,
        public ?int $height,
        public ?string $altText,
        public string $folder,
        public ?int $uploadedBy,
        public ?string $createdAt,
    ) {
        $this->storedFilename = $filename;
        $this->storagePath = 'storage/' . ($folder !== '' ? $folder : 'uploads') . '/' . $filename;
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'filename' => $this->filename,
            'original_name' => $this->originalName,
            'mime_type' => $this->mimeType,
            'file_size' => $this->fileSize,
            'width' => $this->width,
            'height' => $this->height,
            'alt_text' => $this->altText,
            'folder' => $this->folder,
            'uploaded_by' => $this->uploadedBy,
            'created_at' => $this->createdAt,
            'storage_path' => $this->storagePath,
            'stored_filename' => $this->storedFilename,
        ];
    }
}
