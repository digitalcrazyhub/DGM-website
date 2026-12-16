<?php declare(strict_types=1);

namespace App\Controllers;

use App\Repositories\CmsMediaRepository;
use App\Repositories\ActivityLogRepository;
use App\Services\CmsUploadService;
use App\Services\CmsMediaReferenceService;
use App\Services\CmsRevisionService;
use App\Utils\Request;
use App\Utils\Response;
use App\Utils\Logger;
use InvalidArgumentException;
use Throwable;

final class CmsMediaController
{
    public function __construct(
        private readonly CmsMediaRepository $mediaRepository,
        private readonly CmsUploadService $uploadService,
        private readonly CmsMediaReferenceService $referenceService,
        private readonly string $storageDir,
        private readonly ActivityLogRepository $activityLogRepository,
        private readonly ?Logger $logger = null,
        private readonly ?CmsRevisionService $revisionService = null,
    ) {
    }

    private function getPublicUrl(\App\Models\CmsMedia $media): string
    {
        return '/api/v1/media/serve.php?id=' . $media->id . '&v=' . rawurlencode($media->storedFilename);
    }

    private function storedFilePath(string $filename): ?string
    {
        $safeFilename = basename($filename);
        if ($safeFilename === '' || $safeFilename !== $filename) {
            return null;
        }

        return rtrim($this->storageDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $safeFilename;
    }

    /** @param array<string, mixed>|null $upload */
    private function removeUploadedFile(?array $upload): void
    {
        $filename = $upload['stored_filename'] ?? null;
        if (!is_string($filename)) {
            return;
        }

        $fullPath = $this->storedFilePath($filename);
        if ($fullPath !== null && is_file($fullPath)) {
            @unlink($fullPath);
        }
    }

    private function rollbackCreatedMedia(?int $mediaId, ?array $upload): void
    {
        if ($mediaId !== null && $mediaId > 0) {
            try {
                $this->mediaRepository->deleteById($mediaId);
            } catch (Throwable) {
                // Preserve the original request error; the private application log records it.
            }
        }
        $this->removeUploadedFile($upload);
    }

    private function internalError(Throwable $exception, string $context): Response
    {
        return \App\Utils\InternalErrorResponder::respond($exception, $context);
    }

    /** @param array<string, mixed> $details */
    private function logMutation(Request $request, string $action, int $mediaId, array $details = []): void
    {
        $adminId = $request->attribute('admin_id');
        if (is_int($adminId)) {
            $this->activityLogRepository->log($adminId, $action, 'cms_media', $mediaId, $details);
        }
    }

    private function captureRevision(Request $request): void
    {
        $adminId = $request->attribute('admin_id');
        if ($this->revisionService !== null && is_int($adminId)) {
            $this->revisionService->captureGlobalState($adminId, 'draft');
        }
    }

    public function listMedia(Request $request): Response
    {
        try {
            $mediaList = $this->mediaRepository->listAll();
            $data = [];
            foreach ($mediaList as $media) {
                $item = $media->toArray();
                $item['public_url'] = $this->getPublicUrl($media);
                $data[] = $item;
            }
            return Response::json(['success' => true, 'data' => ['media' => $data]]);
        } catch (Throwable $e) {
            return $this->internalError($e, 'Media listing failed');
        }
    }

    public function getMediaDetail(Request $request): Response
    {
        $id = (int) ($request->query('id') ?? 0);
        if ($id <= 0) {
            return Response::json(['success' => false, 'error' => ['code' => 'INVALID_ID', 'message' => 'Valid media ID is required.']], 422);
        }

        try {
            $media = $this->mediaRepository->findById($id);
            if ($media === null) {
                return Response::json(['success' => false, 'error' => ['code' => 'NOT_FOUND', 'message' => 'Media not found.']], 404);
            }

            $isReferenced = $this->referenceService->isMediaReferenced($media);
            $payload = $media->toArray();
            $payload['public_url'] = $this->getPublicUrl($media);
            $payload['is_referenced'] = $isReferenced;

            return Response::json(['success' => true, 'data' => ['media' => $payload]]);
        } catch (Throwable $e) {
            return $this->internalError($e, 'Media lookup failed');
        }
    }

    public function uploadMedia(Request $request): Response
    {
        $files = $_FILES['file'] ?? null;
        $adminId = $request->attribute('admin_id');
        if (!is_array($files) || !is_int($adminId)) {
            return Response::json(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR', 'message' => 'Valid file upload and admin context are required.']], 422);
        }

        $uploadResult = null;
        $mediaId = null;
        try {
            $uploadResult = $this->uploadService->processUpload($files);
            $altText = trim((string) ($_POST['alt_text'] ?? ''));
            if (mb_strlen($altText) > 255) {
                throw new InvalidArgumentException('Alt text must be 255 characters or fewer.');
            }

            $mediaId = $this->mediaRepository->create([
                'filename' => $uploadResult['stored_filename'],
                'original_name' => $uploadResult['original_filename'],
                'mime_type' => $uploadResult['mime_type'],
                'file_size' => $uploadResult['file_size_bytes'],
                'width' => $uploadResult['width'],
                'height' => $uploadResult['height'],
                'alt_text' => $altText !== '' ? $altText : null,
                'folder' => 'uploads',
                'uploaded_by' => $adminId,
            ]);
            $this->logMutation($request, 'cms_media_uploaded', $mediaId, ['mime_type' => $uploadResult['mime_type']]);

            $media = $this->mediaRepository->findById($mediaId);
            if ($media === null) {
                throw new \RuntimeException('Uploaded media record could not be loaded after creation.');
            }
            $payload = $media?->toArray();
            if ($payload && $media) {
                $payload['public_url'] = $this->getPublicUrl($media);
            }

            return Response::json(['success' => true, 'data' => ['media' => $payload]], 201);
        } catch (InvalidArgumentException $e) {
            $this->rollbackCreatedMedia($mediaId, $uploadResult);
            return Response::json(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR', 'message' => $e->getMessage()]], 422);
        } catch (Throwable $e) {
            $this->rollbackCreatedMedia($mediaId, $uploadResult);
            return $this->internalError($e, 'Media upload failed');
        }
    }

    public function replaceMedia(Request $request): Response
    {
        $id = (int) ($_POST['id'] ?? 0);
        $files = $_FILES['file'] ?? null;
        if ($id <= 0 || !is_array($files)) {
            return Response::json(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR', 'message' => 'Valid media ID and replacement file are required.']], 422);
        }

        $existingMedia = $this->mediaRepository->findById($id);
        if ($existingMedia === null) {
            return Response::json(['success' => false, 'error' => ['code' => 'NOT_FOUND', 'message' => 'Media record not found.']], 404);
        }

        $newUpload = null;
        $databaseUpdated = false;
        try {
            $newUpload = $this->uploadService->processUpload($files);

            $success = $this->mediaRepository->replaceFile($id, [
                'filename' => $newUpload['stored_filename'],
                'original_name' => $newUpload['original_filename'],
                'mime_type' => $newUpload['mime_type'],
                'file_size' => $newUpload['file_size_bytes'],
                'width' => $newUpload['width'],
                'height' => $newUpload['height'],
            ]);

            if (!$success) {
                $this->removeUploadedFile($newUpload);
                return Response::json(['success' => false, 'error' => ['code' => 'DB_ERROR', 'message' => 'Database update failed during media replacement.']], 500);
            }
            $databaseUpdated = true;
            $this->logMutation($request, 'cms_media_replaced', $id, ['mime_type' => $newUpload['mime_type']]);
            $this->captureRevision($request);

            // Preserve the old private binary. CMS replacements update the media
            // record in place, while revisions and restores may still reference
            // the previous stored filename.

            $updatedMedia = $this->mediaRepository->findById($id);
            $payload = $updatedMedia?->toArray();
            if ($payload && $updatedMedia) {
                $payload['public_url'] = $this->getPublicUrl($updatedMedia);
            }

            return Response::json(['success' => true, 'data' => ['media' => $payload]]);
        } catch (InvalidArgumentException $e) {
            if (!$databaseUpdated) {
                $this->removeUploadedFile($newUpload);
            }
            return Response::json(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR', 'message' => $e->getMessage()]], 422);
        } catch (Throwable $e) {
            if (!$databaseUpdated) {
                $this->removeUploadedFile($newUpload);
            }
            return $this->internalError($e, 'Media replacement failed');
        }
    }

    public function updateMedia(Request $request): Response
    {
        $body = $request->jsonBody();
        $id = (int) ($body['id'] ?? 0);
        if ($id <= 0) {
            return Response::json(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR', 'message' => 'Valid media ID is required.']], 422);
        }

        try {
            $media = $this->mediaRepository->findById($id);
            if ($media === null) {
                return Response::json(['success' => false, 'error' => ['code' => 'NOT_FOUND', 'message' => 'Media not found.']], 404);
            }

            $rawAltText = $body['alt_text'] ?? $media->altText ?? '';
            if (!is_string($rawAltText) || mb_strlen($rawAltText) > 255) {
                return Response::error('VALIDATION_ERROR', 'Alt text must be a string of 255 characters or fewer.', 422);
            }
            $altText = trim($rawAltText);
            $this->mediaRepository->updateAltText($id, $altText !== '' ? $altText : null);
            $this->logMutation($request, 'cms_media_updated', $id, ['alt_text_changed' => true]);
            $this->captureRevision($request);

            $updated = $this->mediaRepository->findById($id);
            $payload = $updated?->toArray();
            if ($payload && $updated) {
                $payload['public_url'] = $this->getPublicUrl($updated);
            }

            return Response::json(['success' => true, 'data' => ['media' => $payload]]);
        } catch (Throwable $e) {
            return $this->internalError($e, 'Media update failed');
        }
    }

    public function deleteMedia(Request $request): Response
    {
        $body = $request->jsonBody();
        $id = (int) ($body['id'] ?? 0);
        if ($id <= 0) {
            return Response::json(['success' => false, 'error' => ['code' => 'VALIDATION_ERROR', 'message' => 'Valid media ID is required.']], 422);
        }

        try {
            $media = $this->mediaRepository->findById($id);
            if ($media === null) {
                return Response::json(['success' => false, 'error' => ['code' => 'NOT_FOUND', 'message' => 'Media not found.']], 404);
            }

            if ($this->referenceService->isMediaReferenced($media)) {
                return Response::json([
                    'success' => false,
                    'error' => [
                        'code' => 'MEDIA_IN_USE',
                        'message' => 'Cannot delete media item because it is currently referenced by website content.',
                    ],
                ], 409);
            }

            $historicalFiles = $this->referenceService->listHistoricalFilenamesForId($id);

            if (!$this->mediaRepository->deleteById($id)) {
                return Response::error('MEDIA_DELETE_FAILED', 'Media record could not be deleted.', 500);
            }
            $this->logMutation($request, 'cms_media_deleted', $id, ['filename' => $media->storedFilename]);

            $filesToDelete = array_values(array_unique(array_merge([$media->storedFilename], $historicalFiles)));
            foreach ($filesToDelete as $candidateFilename) {
                if ($candidateFilename !== $media->storedFilename && $this->mediaRepository->findByFilename($candidateFilename) !== null) {
                    continue;
                }
                $fullPath = $this->storedFilePath($candidateFilename);
                if ($fullPath !== null && is_file($fullPath) && !@unlink($fullPath)) {
                    if ($this->logger !== null) {
                        $this->logger->warning('Failed to delete media file from private storage', [
                            'media_id' => $id,
                            'stored_filename' => $candidateFilename,
                        ], 'app');
                    }
                }
            }

            return Response::json(['success' => true, 'data' => ['deleted' => true]]);
        } catch (Throwable $e) {
            return $this->internalError($e, 'Media deletion failed');
        }
    }
}
