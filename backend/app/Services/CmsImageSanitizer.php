<?php declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;

final class CmsImageSanitizer
{
    public static function stripMetadata(string $image, string $mimeType): string
    {
        return match ($mimeType) {
            'image/jpeg' => self::stripJpegMetadata($image),
            'image/png' => self::stripPngMetadata($image),
            'image/webp' => self::stripWebpMetadata($image),
            default => throw new InvalidArgumentException('Unsupported image format.'),
        };
    }

    private static function stripJpegMetadata(string $image): string
    {
        $length = strlen($image);
        if ($length < 4 || substr($image, 0, 2) !== "\xFF\xD8") {
            throw new InvalidArgumentException('Uploaded JPEG is malformed.');
        }

        $output = substr($image, 0, 2);
        $offset = 2;
        while ($offset < $length) {
            $segmentStart = $offset;
            if (ord($image[$offset]) !== 0xFF) {
                throw new InvalidArgumentException('Uploaded JPEG has an invalid marker sequence.');
            }
            while ($offset < $length && ord($image[$offset]) === 0xFF) {
                $offset++;
            }
            if ($offset >= $length) {
                throw new InvalidArgumentException('Uploaded JPEG ended inside a marker.');
            }

            $marker = ord($image[$offset++]);
            if ($marker === 0xDA) {
                $output .= substr($image, $segmentStart);
                return $output;
            }
            if ($marker === 0xD9) {
                $output .= substr($image, $segmentStart, $offset - $segmentStart);
                return $output;
            }
            if ($marker === 0x01 || ($marker >= 0xD0 && $marker <= 0xD7)) {
                $output .= substr($image, $segmentStart, $offset - $segmentStart);
                continue;
            }
            if ($offset + 2 > $length) {
                throw new InvalidArgumentException('Uploaded JPEG has a truncated segment length.');
            }
            $segmentLength = unpack('nlength', substr($image, $offset, 2))['length'];
            if ($segmentLength < 2 || $offset + $segmentLength > $length) {
                throw new InvalidArgumentException('Uploaded JPEG has an invalid segment length.');
            }

            $segmentEnd = $offset + $segmentLength;
            if (!in_array($marker, [0xE1, 0xED, 0xFE], true)) {
                $output .= substr($image, $segmentStart, $segmentEnd - $segmentStart);
            }
            $offset = $segmentEnd;
        }

        throw new InvalidArgumentException('Uploaded JPEG is missing its image data.');
    }

    private static function stripPngMetadata(string $image): string
    {
        $signature = "\x89PNG\r\n\x1A\n";
        $length = strlen($image);
        if ($length < 20 || substr($image, 0, 8) !== $signature) {
            throw new InvalidArgumentException('Uploaded PNG is malformed.');
        }

        $output = $signature;
        $offset = 8;
        $foundEnd = false;
        while ($offset + 12 <= $length) {
            $chunkLength = unpack('Nlength', substr($image, $offset, 4))['length'];
            $chunkEnd = $offset + 12 + $chunkLength;
            if ($chunkEnd > $length) {
                throw new InvalidArgumentException('Uploaded PNG has a truncated chunk.');
            }
            $type = substr($image, $offset + 4, 4);
            if (!in_array($type, ['eXIf', 'tEXt', 'zTXt', 'iTXt'], true)) {
                $output .= substr($image, $offset, $chunkEnd - $offset);
            }
            $offset = $chunkEnd;
            if ($type === 'IEND') {
                $foundEnd = true;
                break;
            }
        }

        if (!$foundEnd || $offset !== $length) {
            throw new InvalidArgumentException('Uploaded PNG has an incomplete or trailing chunk sequence.');
        }
        return $output;
    }

    private static function stripWebpMetadata(string $image): string
    {
        $length = strlen($image);
        if ($length < 20 || substr($image, 0, 4) !== 'RIFF' || substr($image, 8, 4) !== 'WEBP') {
            throw new InvalidArgumentException('Uploaded WebP is malformed.');
        }

        $riffLength = unpack('Vlength', substr($image, 4, 4))['length'];
        if ($riffLength !== $length - 8) {
            throw new InvalidArgumentException('Uploaded WebP has an invalid RIFF length.');
        }

        $chunks = [];
        $offset = 12;
        while ($offset + 8 <= $length) {
            $chunkStart = $offset;
            $type = substr($image, $offset, 4);
            $chunkLength = unpack('Vlength', substr($image, $offset + 4, 4))['length'];
            $chunkEnd = $offset + 8 + $chunkLength + ($chunkLength & 1);
            if ($chunkEnd > $length) {
                throw new InvalidArgumentException('Uploaded WebP has a truncated chunk.');
            }
            if (!in_array($type, ['EXIF', 'XMP '], true)) {
                $chunk = substr($image, $chunkStart, $chunkEnd - $chunkStart);
                if ($type === 'VP8X' && $chunkLength >= 10) {
                    // Clear the EXIF and XMP feature flags after dropping those chunks.
                    $chunk[8] = chr(ord($chunk[8]) & ~0x0C);
                }
                $chunks[] = $chunk;
            }
            $offset = $chunkEnd;
        }
        if ($offset !== $length) {
            throw new InvalidArgumentException('Uploaded WebP has trailing data.');
        }

        $body = 'WEBP' . implode('', $chunks);
        return 'RIFF' . pack('V', strlen($body)) . $body;
    }
}
