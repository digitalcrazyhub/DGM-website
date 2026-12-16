<?php declare(strict_types=1);

use App\Services\CmsImageSanitizer;

require dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'bootstrap' . DIRECTORY_SEPARATOR . 'autoload.php';

function sanitizerAssert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function findSample(string $extension): string
{
    $root = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'images';
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $file) {
        if ($file->isFile() && strtolower($file->getExtension()) === $extension && $file->getSize() <= 5 * 1024 * 1024) {
            return $file->getPathname();
        }
    }
    throw new RuntimeException('No supported image fixture found for .' . $extension . '.');
}

try {
    $png = file_get_contents(findSample('png'));
    $jpeg = file_get_contents(findSample('jpg'));
    $webp = file_get_contents(findSample('webp'));
    sanitizerAssert(is_string($png) && is_string($jpeg) && is_string($webp), 'Image fixtures could not be read.');

    $sentinel = 'DGM_PHASE2_PRIVATE_METADATA';
    $exifData = "Exif\0\0" . $sentinel;

    // Insert a synthetic PNG eXIf chunk immediately before IEND.
    $pngIend = strrpos($png, 'IEND');
    sanitizerAssert($pngIend !== false, 'PNG fixture has no IEND chunk.');
    $pngChunkType = 'eXIf';
    $pngChunk = pack('N', strlen($exifData)) . $pngChunkType . $exifData . hash('crc32b', $pngChunkType . $exifData, true);
    $pngChunkOffset = $pngIend - 4;
    $pngWithMetadata = substr($png, 0, $pngChunkOffset) . $pngChunk . substr($png, $pngChunkOffset);
    $cleanPng = CmsImageSanitizer::stripMetadata($pngWithMetadata, 'image/png');
    sanitizerAssert(!str_contains($cleanPng, $sentinel), 'PNG private metadata remained after sanitization.');
    sanitizerAssert((@getimagesizefromstring($cleanPng)['mime'] ?? null) === 'image/png', 'Sanitized PNG is not a valid PNG image.');

    // Insert a JPEG APP1/EXIF marker directly after SOI.
    $jpegSegment = "\xFF\xE1" . pack('n', strlen($exifData) + 2) . $exifData;
    $jpegWithMetadata = substr($jpeg, 0, 2) . $jpegSegment . substr($jpeg, 2);
    $cleanJpeg = CmsImageSanitizer::stripMetadata($jpegWithMetadata, 'image/jpeg');
    sanitizerAssert(!str_contains($cleanJpeg, $sentinel), 'JPEG EXIF metadata remained after sanitization.');
    sanitizerAssert((@getimagesizefromstring($cleanJpeg)['mime'] ?? null) === 'image/jpeg', 'Sanitized JPEG is not a valid JPEG image.');

    // Append a synthetic WebP XMP chunk and repair the RIFF length.
    $webpChunk = 'XMP ' . pack('V', strlen($sentinel)) . $sentinel;
    if ((strlen($sentinel) & 1) === 1) {
        $webpChunk .= "\0";
    }
    $webpWithMetadata = substr($webp, 0, 4) . pack('V', strlen($webp) - 8 + strlen($webpChunk)) . substr($webp, 8) . $webpChunk;
    $cleanWebp = CmsImageSanitizer::stripMetadata($webpWithMetadata, 'image/webp');
    sanitizerAssert(!str_contains($cleanWebp, $sentinel), 'WebP XMP metadata remained after sanitization.');
    sanitizerAssert((@getimagesizefromstring($cleanWebp)['mime'] ?? null) === 'image/webp', 'Sanitized WebP is not a valid WebP image.');

    fwrite(STDOUT, "[PASS] JPEG APP1, PNG eXIf, and WebP XMP metadata are removed while image decoding remains valid.\n");
} catch (Throwable $exception) {
    fwrite(STDERR, '[FAIL] Image sanitizer (' . $exception::class . ").\n");
    exit(1);
}
