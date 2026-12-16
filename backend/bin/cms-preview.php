<?php declare(strict_types=1);

use App\Repositories\CmsMediaRepository;
use App\Repositories\CmsNavigationRepository;
use App\Repositories\CmsPageRepository;
use App\Repositories\CmsSectionRepository;
use App\Repositories\CmsSettingsRepository;
use App\Services\CmsPublishingPreviewService;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$bootstrap = require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'bootstrap' . DIRECTORY_SEPARATOR . 'app.php';
$backendRoot = $bootstrap['root'];
$database = $bootstrap['database'];
$previewDirectory = $backendRoot . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'cms-preview';

$publisher = new CmsPublishingPreviewService(
    new CmsPageRepository($database),
    new CmsSectionRepository($database),
    new CmsNavigationRepository($database),
    new CmsMediaRepository($database),
    new CmsSettingsRepository($database),
    $previewDirectory,
);

try {
    $result = $publisher->generatePreview();
    fwrite(STDOUT, json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL);
} catch (Throwable $error) {
    fwrite(STDERR, 'CMS preview generation failed: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
