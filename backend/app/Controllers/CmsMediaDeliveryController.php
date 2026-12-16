<?php declare(strict_types=1);

namespace App\Controllers;

use App\Repositories\CmsMediaRepository;
use App\Utils\Request;
use App\Utils\Response;
use Throwable;

final class CmsMediaDeliveryController
{
    /** @var array<string, string> */
    private const ALLOWED_MIME_TYPES = [
        'image/jpeg' => 'image/jpeg',
        'image/png' => 'image/png',
        'image/webp' => 'image/webp',
    ];

    public function __construct(
        private readonly CmsMediaRepository $mediaRepository,
        private readonly string $storageDir,
    ) {
    }

    public function serve(Request $request): Response
    {
        $rawId = trim((string) ($request->query('id') ?? ''));
        $rawFile = trim((string) ($request->query('file') ?? ''));

        $id = null;
        $safeFilename = null;

        if ($rawId !== '') {
            if (ctype_digit($rawId) && (int) $rawId > 0) {
                $id = (int) $rawId;
            } else {
                return Response::error('NOT_FOUND', 'Media file not found.', 404);
            }
        } elseif ($rawFile !== '') {
            $basename = basename($rawFile);
            if (
                $basename !== ''
                && $basename === $rawFile
                && !str_contains($rawFile, '..')
                && !str_contains($rawFile, "\0")
                && preg_match('/^[A-Za-z0-9._-]+$/', $basename) === 1
            ) {
                $safeFilename = $basename;
            } else {
                return Response::error('NOT_FOUND', 'Media file not found.', 404);
            }
        } else {
            return Response::error('NOT_FOUND', 'Media file not found.', 404);
        }

        $media = null;
        try {
            if ($id !== null) {
                $media = $this->mediaRepository->findById($id);
            } elseif ($safeFilename !== null) {
                $media = $this->mediaRepository->findByFilename($safeFilename);
            }
        } catch (Throwable $e) {
            return \App\Utils\InternalErrorResponder::respond($e, __METHOD__);
        }

        if ($media === null) {
            return Response::error('NOT_FOUND', 'Media file not found.', 404);
        }

        $storageRoot = realpath($this->storageDir);
        if ($storageRoot === false || !is_dir($storageRoot)) {
            return Response::error('NOT_FOUND', 'File missing from storage.', 404);
        }

        $safeStoredFilename = basename($media->storedFilename);
        if (
            $safeStoredFilename === ''
            || $safeStoredFilename !== $media->storedFilename
            || str_contains($safeStoredFilename, '..')
            || str_contains($safeStoredFilename, "\0")
        ) {
            return Response::error('NOT_FOUND', 'File missing from storage.', 404);
        }

        $resolvedPath = realpath($storageRoot . DIRECTORY_SEPARATOR . $safeStoredFilename);
        $normalizedRoot = rtrim($storageRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        if (
            $resolvedPath === false
            || !str_starts_with($resolvedPath, $normalizedRoot)
            || !is_file($resolvedPath)
        ) {
            return Response::error('NOT_FOUND', 'File missing from storage.', 404);
        }

        // Verify actual read capability (Windows ACLs can cause is_readable() false positives/negatives)
        $probeHandle = @fopen($resolvedPath, 'rb');
        if ($probeHandle === false) {
            return Response::error('NOT_FOUND', 'File missing from storage.', 404);
        }
        fclose($probeHandle);

        $mimeType = self::ALLOWED_MIME_TYPES[$media->mimeType] ?? null;
        if ($mimeType === null) {
            return Response::error('UNSUPPORTED_MEDIA_TYPE', 'Media format is not supported for delivery.', 403);
        }

        $fileMTime = filemtime($resolvedPath);
        if ($fileMTime === false) {
            $fileMTime = 0;
        }
        $etag = '"' . md5($safeStoredFilename . '-' . $fileMTime) . '"';
        $lastModified = gmdate('D, d M Y H:i:s', $fileMTime) . ' GMT';

        $cacheHeaders = [
            'Cache-Control' => 'public, max-age=86400, must-revalidate',
            'ETag' => $etag,
            'Last-Modified' => $lastModified,
        ];

        $ifNoneMatch = trim((string) ($request->header('if-none-match') ?? ''));
        $ifModifiedSince = trim((string) ($request->header('if-modified-since') ?? ''));
        $ifModifiedTs = $ifModifiedSince !== '' ? strtotime($ifModifiedSince) : false;

        if (
            ($ifNoneMatch !== '' && $ifNoneMatch === $etag)
            || ($ifModifiedTs !== false && $ifModifiedTs >= $fileMTime)
        ) {
            return Response::empty(304, $cacheHeaders);
        }

        return Response::file(
            filePath: $resolvedPath,
            contentType: $mimeType,
            statusCode: 200,
            headers: $cacheHeaders,
            inline: true,
            downloadFilename: $media->originalName,
        );
    }
}
