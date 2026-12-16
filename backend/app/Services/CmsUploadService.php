<?php declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;
use RuntimeException;

final class CmsUploadService
{
    private const ALLOWED_MIMES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    private const MAX_FILE_SIZE = 5 * 1024 * 1024; // 5MB

    public function __construct(
        private readonly string $storageDir,
    ) {
        if (!is_dir($this->storageDir)) {
            mkdir($this->storageDir, 0755, true);
        }
    }

    /**
     * @param array{name: string, type: string, tmp_name: string, error: int, size: int} $file
     * @return array{original_filename: string, stored_filename: string, mime_type: string, file_size_bytes: int, width: ?int, height: ?int, storage_path: string}
     * @throws InvalidArgumentException|RuntimeException
     */
    public function processUpload(array $file): array
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new InvalidArgumentException("File upload error code: " . ($file['error'] ?? 'unknown'));
        }

        $tmpName = $file['tmp_name'] ?? '';
        if ($tmpName === '' || !is_uploaded_file($tmpName)) {
            throw new InvalidArgumentException("Invalid uploaded file.");
        }

        $reportedSize = (int) ($file['size'] ?? 0);
        $actualSize = filesize($tmpName);
        if ($actualSize === false || $actualSize <= 0 || $actualSize > self::MAX_FILE_SIZE || $reportedSize !== $actualSize) {
            throw new InvalidArgumentException("File size exceeds maximum allowed limit of 5MB.");
        }

        // Inspect actual MIME type using finfo
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mimeType = $finfo->file($tmpName);
        if (!isset(self::ALLOWED_MIMES[$mimeType])) {
            throw new InvalidArgumentException("MIME type '{$mimeType}' is not allowed. Only JPEG, PNG, and WebP raster images are permitted.");
        }

        $extension = self::ALLOWED_MIMES[$mimeType];

        // Validate image dimensions using getimagesize
        $rawImage = file_get_contents($tmpName);
        if (!is_string($rawImage)) {
            throw new InvalidArgumentException('Uploaded image could not be read.');
        }
        $sanitizedImage = CmsImageSanitizer::stripMetadata($rawImage, $mimeType);
        $imageInfo = @getimagesizefromstring($sanitizedImage);
        if ($imageInfo === false) {
            throw new InvalidArgumentException("Uploaded file is not a valid, uncorrupted image.");
        }

        $width = $imageInfo[0] ?? null;
        $height = $imageInfo[1] ?? null;
        if (!is_int($width) || !is_int($height) || $width <= 0 || $height <= 0 || $width > 12000 || $height > 12000 || $width * $height > 40000000) {
            throw new InvalidArgumentException('Image dimensions exceed the allowed processing limits.');
        }
        if (($imageInfo['mime'] ?? null) !== $mimeType) {
            throw new InvalidArgumentException('Sanitized image type does not match the uploaded MIME type.');
        }

        // Generate unpredictable filename
        $storedFilename = bin2hex(random_bytes(16)) . '.' . $extension;
        $storagePath = rtrim($this->storageDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $storedFilename;

        $handle = @fopen($storagePath, 'xb');
        if ($handle === false) {
            throw new RuntimeException('Failed to create the media file in secure storage.');
        }
        try {
            $written = 0;
            $sanitizedLength = strlen($sanitizedImage);
            while ($written < $sanitizedLength) {
                $bytes = fwrite($handle, substr($sanitizedImage, $written));
                if ($bytes === false || $bytes === 0) {
                    throw new RuntimeException('Failed to write sanitized media to secure storage.');
                }
                $written += $bytes;
            }
            fflush($handle);
            @chmod($storagePath, 0640);
        } catch (\Throwable $exception) {
            fclose($handle);
            @unlink($storagePath);
            throw $exception;
        }
        fclose($handle);

        $safeOriginalName = basename(str_replace('\\', '/', (string) ($file['name'] ?? 'upload')));
        $safeOriginalName = preg_replace('/[\x00-\x1F\x7F]/', '', $safeOriginalName) ?: 'upload';
        $safeOriginalName = mb_substr($safeOriginalName, 0, 255, 'UTF-8');

        return [
            'original_filename' => $safeOriginalName,
            'stored_filename' => $storedFilename,
            'mime_type' => $mimeType,
            'file_size_bytes' => strlen($sanitizedImage),
            'width' => $width,
            'height' => $height,
            'storage_path' => 'storage/uploads/' . $storedFilename,
        ];
    }
}
