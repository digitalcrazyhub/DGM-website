<?php declare(strict_types=1);

namespace App\Services;

use App\Repositories\CmsSectionRepository;
use App\Repositories\CmsPageRepository;
use App\Repositories\CmsRevisionRepository;
use App\Repositories\CmsSettingsRepository;
use App\Models\CmsMedia;

final class CmsMediaReferenceService
{
    /** @var list<string> */
    private const MEDIA_REFERENCE_KEYS = [
        'media_id',
        'image_id',
        'background_image_id',
        'og_image_id',
        'default_image_id',
    ];

    public function __construct(
        private readonly CmsSectionRepository $sectionRepository,
        private readonly CmsPageRepository $pageRepository,
        private readonly CmsSettingsRepository $settingsRepository,
        private readonly CmsRevisionRepository $revisionRepository,
    ) {
    }

    /**
     * Check current page content, settings, and restorable revision content for media references.
     * Passive catalog dumps stored under revision envelope `media` keys are excluded from
     * active-usage matching while their historical filenames for this ID remain checked
     * across actual content payloads.
     */
    public function isMediaReferenced(CmsMedia $media): bool
    {
        if ($media->id === null || $media->id <= 0) {
            return false;
        }

        $exactPathValues = self::buildExactPathsForMedia($media->id, [
            $media->storagePath,
            $media->storedFilename,
        ]);
        $historicalFilenames = [$media->storedFilename];

        foreach ($this->pageRepository->listOgImageIds() as $imageId) {
            if ($imageId === $media->id) {
                return true;
            }
        }

        foreach ($this->settingsRepository->getAllSettings() as $setting) {
            if (
                $setting->settingKey === 'inner_banner_default_image_id'
                && is_numeric($setting->settingValue)
                && (int) $setting->settingValue === $media->id
            ) {
                return true;
            }
            if (
                $setting->settingValue !== null
                && self::stringMatchesMedia($setting->settingValue, $media->id, $exactPathValues, $historicalFilenames)
            ) {
                return true;
            }
        }

        foreach ($this->sectionRepository->listAllContentJson() as $json) {
            $content = json_decode($json, true);
            if (is_array($content) && self::contentTreeReferencesMedia($content, $media->id, $exactPathValues, $historicalFilenames)) {
                return true;
            }
        }

        $revisionSnapshots = [];
        foreach ($this->revisionRepository->listAllContentJson() as $json) {
            $decoded = json_decode($json, true);
            if (!is_array($decoded)) {
                continue;
            }
            if (self::isRevisionSnapshotEnvelope($decoded)) {
                foreach (self::extractMediaCatalogEntriesForId($decoded['media'] ?? null, $media->id) as $entry) {
                    foreach (self::buildExactPathsFromMediaRecord($media->id, $entry) as $path) {
                        $exactPathValues[] = $path;
                    }
                    $histFile = $entry['stored_filename'] ?? $entry['filename'] ?? null;
                    if (is_string($histFile) && $histFile !== '') {
                        $historicalFilenames[] = $histFile;
                    }
                }
                unset($decoded['media']);
            }
            $revisionSnapshots[] = $decoded;
        }

        $exactPathValues = array_values(array_unique($exactPathValues));
        $historicalFilenames = array_values(array_unique($historicalFilenames));

        foreach ($revisionSnapshots as $snapshotContent) {
            if (self::contentTreeReferencesMedia($snapshotContent, $media->id, $exactPathValues, $historicalFilenames)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Determine whether a snapshot's non-catalog content tree references a given media ID or asset record.
     *
     * @param array<mixed> $snapshotContent
     * @param array<string, mixed> $mediaRecord
     */
    public static function isMediaReferencedInSnapshotPayload(array $snapshotContent, int $mediaId, array $mediaRecord): bool
    {
        if ($mediaId <= 0) {
            return false;
        }

        unset($snapshotContent['media']);
        $exactPaths = self::buildExactPathsFromMediaRecord($mediaId, $mediaRecord);
        $historicalFilenames = [];
        foreach (['stored_filename', 'filename'] as $key) {
            $name = $mediaRecord[$key] ?? null;
            if (is_string($name) && $name !== '') {
                $historicalFilenames[] = $name;
            }
        }

        return self::contentTreeReferencesMedia(
            $snapshotContent,
            $mediaId,
            $exactPaths,
            array_values(array_unique($historicalFilenames)),
        );
    }

    /**
     * Collect distinct historical filenames recorded across revision snapshots for a media ID.
     *
     * @return list<string>
     */
    public function listHistoricalFilenamesForId(int $mediaId): array
    {
        if ($mediaId <= 0) {
            return [];
        }

        $filenames = [];
        foreach ($this->revisionRepository->listAllContentJson() as $json) {
            $decoded = json_decode($json, true);
            if (!is_array($decoded) || !self::isRevisionSnapshotEnvelope($decoded)) {
                continue;
            }
            foreach (self::extractMediaCatalogEntriesForId($decoded['media'] ?? null, $mediaId) as $entry) {
                $name = $entry['stored_filename'] ?? $entry['filename'] ?? null;
                if (is_string($name) && $name !== '' && basename($name) === $name) {
                    $filenames[$name] = true;
                }
            }
        }

        return array_keys($filenames);
    }

    /**
     * @param list<string> $rawPaths
     * @return list<string>
     */
    private static function buildExactPathsForMedia(int $mediaId, array $rawPaths): array
    {
        $paths = [
            '/api/v1/media/serve.php?id=' . $mediaId,
            '/api/v1/media/serve?id=' . $mediaId,
        ];
        foreach ($rawPaths as $raw) {
            if ($raw !== '') {
                $paths[] = $raw;
                $paths[] = '/' . ltrim($raw, '/');
            }
        }

        return array_values(array_unique($paths));
    }

    /**
     * @param array<string, mixed> $entry
     * @return list<string>
     */
    private static function buildExactPathsFromMediaRecord(int $mediaId, array $entry): array
    {
        $candidates = [];
        foreach (['storage_path', 'stored_filename', 'filename'] as $field) {
            $val = $entry[$field] ?? null;
            if (is_string($val) && $val !== '') {
                $candidates[] = $val;
            }
        }
        $stored = $entry['stored_filename'] ?? $entry['filename'] ?? null;
        if (is_string($stored) && $stored !== '') {
            $candidates[] = 'storage/uploads/' . ltrim($stored, '/');
        }

        return self::buildExactPathsForMedia($mediaId, $candidates);
    }

    /** @param array<string, mixed> $decoded */
    private static function isRevisionSnapshotEnvelope(array $decoded): bool
    {
        if (!array_key_exists('media', $decoded)) {
            return false;
        }

        return isset($decoded['schema_version'])
            || (array_key_exists('page', $decoded) && array_key_exists('sections', $decoded));
    }

    /** @return list<array<string, mixed>> */
    private static function extractMediaCatalogEntriesForId(mixed $mediaList, int $mediaId): array
    {
        if (!is_array($mediaList)) {
            return [];
        }

        $matches = [];
        foreach ($mediaList as $entry) {
            if (is_array($entry) && (int) ($entry['id'] ?? 0) === $mediaId) {
                $matches[] = $entry;
            }
        }

        return $matches;
    }

    /**
     * @param array<mixed> $root
     * @param list<string> $exactPathValues
     * @param list<string> $historicalFilenames
     */
    private static function contentTreeReferencesMedia(
        array $root,
        int $mediaId,
        array $exactPathValues,
        array $historicalFilenames,
    ): bool {
        $pending = [$root];
        while ($pending !== []) {
            $node = array_pop($pending);
            if (!is_array($node)) {
                continue;
            }

            if (
                ($node['setting_key'] ?? null) === 'inner_banner_default_image_id'
                && is_numeric($node['setting_value'] ?? null)
                && (int) $node['setting_value'] === $mediaId
            ) {
                return true;
            }

            foreach ($node as $key => $value) {
                if (is_array($value)) {
                    $pending[] = $value;
                    continue;
                }

                if (in_array((string) $key, self::MEDIA_REFERENCE_KEYS, true) && is_numeric($value) && (int) $value === $mediaId) {
                    return true;
                }

                if (is_string($value) && self::stringMatchesMedia($value, $mediaId, $exactPathValues, $historicalFilenames)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param list<string> $exactPathValues
     * @param list<string> $historicalFilenames
     */
    private static function stringMatchesMedia(
        string $value,
        int $mediaId,
        array $exactPathValues,
        array $historicalFilenames,
    ): bool {
        if (in_array($value, $exactPathValues, true)) {
            return true;
        }

        $query = parse_url($value, PHP_URL_QUERY);
        if (is_string($query)) {
            parse_str($query, $queryParams);
            if (isset($queryParams['id']) && is_numeric($queryParams['id']) && (int) $queryParams['id'] === $mediaId) {
                return true;
            }
            if (isset($queryParams['file']) && is_string($queryParams['file']) && in_array($queryParams['file'], $historicalFilenames, true)) {
                return true;
            }
        }

        return false;
    }
}
