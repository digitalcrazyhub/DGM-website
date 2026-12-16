<?php declare(strict_types=1);

namespace App\Services;

use App\Repositories\CmsMediaRepository;
use InvalidArgumentException;

final class CmsMediaMetadataService
{
    public function __construct(
        private readonly CmsMediaRepository $mediaRepository,
    ) {
    }

    public function registerMediaMetadata(array $data): int
    {
        $storedFilename = $data['stored_filename'] ?? null;
        $originalFilename = $data['original_filename'] ?? null;
        $mimeType = $data['mime_type'] ?? null;
        $fileSize = $data['file_size_bytes'] ?? null;
        if (!is_string($storedFilename) || !is_string($originalFilename) || !is_string($mimeType) || !is_int($fileSize)) {
            throw new InvalidArgumentException("Missing required media metadata fields.");
        }

        $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        if (!isset($extensions[$mimeType]) || !preg_match('/^[a-f0-9]{32}\.' . preg_quote($extensions[$mimeType], '/') . '$/D', $storedFilename)) {
            throw new InvalidArgumentException('Media metadata must describe a validated JPEG, PNG, or WebP upload.');
        }
        if ($fileSize <= 0 || $fileSize > 5 * 1024 * 1024 || mb_strlen($originalFilename) > 255) {
            throw new InvalidArgumentException('Media metadata exceeds the supported size or filename limits.');
        }

        return $this->mediaRepository->create([
            'filename' => $storedFilename,
            'original_name' => basename(str_replace('\\', '/', $originalFilename)),
            'mime_type' => $mimeType,
            'file_size' => $fileSize,
            'width' => $data['width'] ?? null,
            'height' => $data['height'] ?? null,
            'alt_text' => $data['alt_text'] ?? null,
            'folder' => 'uploads',
            'uploaded_by' => $data['uploaded_by'] ?? null,
        ]);
    }
}
