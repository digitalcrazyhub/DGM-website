<?php declare(strict_types=1);

use App\Config\DatabaseConfig;
use App\Config\SecurityConfig;
use App\Repositories\ActivityLogRepository;
use App\Repositories\AdminEnquiryRepository;
use App\Repositories\AdminUserRepository;
use App\Repositories\CmsMediaRepository;
use App\Repositories\CmsPageRepository;
use App\Repositories\CmsRevisionRepository;
use App\Repositories\CmsSectionRepository;
use App\Repositories\CmsSettingsRepository;
use App\Repositories\ConnectionFactory;
use App\Repositories\NotificationRepository;
use App\Services\AuthService;
use App\Services\AuthorizationService;
use App\Services\CmsPageService;
use App\Services\CmsRevisionService;
use App\Services\CmsSeoValidationService;
use App\Utils\CsrfToken;
use App\Utils\PasswordHasher;
use App\Utils\SessionManager;

require dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'bootstrap' . DIRECTORY_SEPARATOR . 'autoload.php';

function integrationAssert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$host = getenv('DGM_TEST_DB_HOST') ?: '';
$port = (int) (getenv('DGM_TEST_DB_PORT') ?: '3306');
$database = getenv('DGM_TEST_DB_NAME') ?: '';
$username = getenv('DGM_TEST_DB_USERNAME') ?: '';
$password = getenv('DGM_TEST_DB_PASSWORD') ?: '';
if ($host === '' || $database === '' || $username === '') {
    fwrite(STDERR, "[BLOCKED] Set DGM_TEST_DB_HOST, DGM_TEST_DB_NAME, and DGM_TEST_DB_USERNAME for a disposable MySQL test database.\n");
    exit(2);
}
if (preg_match('/(?:_test|_testing)$/i', $database) !== 1) {
    fwrite(STDERR, "[BLOCKED] DGM_TEST_DB_NAME must end in _test or _testing; refusing to connect.\n");
    exit(2);
}

$backendRoot = dirname(__DIR__, 2);
$config = new DatabaseConfig($host, $port, $database, $username, $password, 'utf8mb4');
$pdo = null;
$activeStage = 'MySQL connection';
$transactionStarted = false;

try {
    $pdo = ConnectionFactory::getConnection($config);
    integrationAssert((int) $pdo->query('SELECT 1')->fetchColumn() === 1, 'MySQL SELECT 1 did not return 1.');

    $activeStage = 'migration 001–014 schema/checksum verification';
    $migrationFiles = glob($backendRoot . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'migrations' . DIRECTORY_SEPARATOR . '[0-9][0-9][0-9]_*.sql') ?: [];
    sort($migrationFiles, SORT_STRING);
    $appliedRows = $pdo->query('SELECT `migration`, `checksum` FROM `schema_migrations`')->fetchAll(PDO::FETCH_KEY_PAIR);
    integrationAssert(count($migrationFiles) === 14, 'Expected exactly migrations 001–014 in the repository.');
    foreach ($migrationFiles as $migrationFile) {
        $name = basename($migrationFile);
        $checksum = hash_file('sha256', $migrationFile);
        integrationAssert(is_string($checksum) && isset($appliedRows[$name]), "Database is missing migration {$name}.");
        integrationAssert(hash_equals($checksum, (string) $appliedRows[$name]), "Migration checksum mismatch for {$name}.");
    }

    $activeStage = 'begin disposable integration transaction';
    $pdo->beginTransaction();
    $transactionStarted = true;

    $pageRepository = new CmsPageRepository($config);
    $sectionRepository = new CmsSectionRepository($config);
    $revisionRepository = new CmsRevisionRepository($config);
    $mediaRepository = new CmsMediaRepository($config);
    $settingsRepository = new CmsSettingsRepository($config);
    $activityRepository = new ActivityLogRepository($config);
    $adminRepository = new AdminUserRepository($config);
    $enquiryRepository = new AdminEnquiryRepository($config);
    $notificationRepository = new NotificationRepository($config);
    $revisionService = new CmsRevisionService($pageRepository, $sectionRepository, $revisionRepository, $config, $settingsRepository);
    $pageService = new CmsPageService($pageRepository, $sectionRepository, $revisionService, $activityRepository, $config);

    $activeStage = 'admin authentication';
    $passwordHasher = new PasswordHasher();
    $plainPassword = 'Phase2-Test-Only!2026';
    $email = 'phase2-' . bin2hex(random_bytes(6)) . '@integration.invalid';
    $admin = $adminRepository->create('Phase 2 Integration', $email, $passwordHasher->hash($plainPassword), 'super_admin');
    $security = new SecurityConfig(
        sessionCookieName: 'dgm_it_' . bin2hex(random_bytes(4)),
        sessionLifetime: 900,
        sessionIdleTimeout: 900,
        csrfTokenBytes: 32,
        csrfHeaderName: 'X-CSRF-Token',
        cookieSecure: false,
        cookieHttpOnly: true,
        cookieSameSite: 'Strict',
        appKey: bin2hex(random_bytes(32)),
    );
    $sessionManager = new SessionManager($security);
    $authService = new AuthService(
        $adminRepository,
        $passwordHasher,
        $sessionManager,
        new CsrfToken($sessionManager, $security),
        new AuthorizationService(),
        $security,
    );
    $login = $authService->attemptLogin($email, $plainPassword, false, '127.0.0.1');
    integrationAssert(($login['authenticated'] ?? false) === true, 'Valid integration administrator did not authenticate.');
    integrationAssert(isset($login['csrf_token']) && is_string($login['csrf_token']), 'Login did not rotate a CSRF token.');
    $rotatedPasswordHash = $passwordHasher->hash('Phase2-Rotated-Test!2026');
    $adminRepository->updatePasswordHash($admin->id, $rotatedPasswordHash);
    $rotatedPasswordHash = '';
    integrationAssert(
        $authService->getAuthenticatedAdmin(false) === null,
        'Credential rotation did not invalidate the existing administrator session.'
    );

    $activeStage = 'CMS page/section CRUD and revision history';
    $suffix = bin2hex(random_bytes(6));
    $slug = 'phase2-integration-' . $suffix;
    $pageId = $pageService->createPageWithSections([
        'title' => 'Phase 2 Integration Page',
        'slug' => $slug,
        'template' => 'default',
        'nav_visible' => 0,
        'nav_order' => 0,
        'status' => 'draft',
        'seo_title' => 'Phase 2 Integration Page | DGM',
        'seo_description' => 'Temporary CMS integration test content.',
    ], [[
        'section_type' => 'text_block',
        'content_json' => ['heading' => 'Initial', 'content' => 'Initial integration content.'],
        'sort_order' => 4,
        'is_enabled' => 1,
        'background_variant' => 'default',
    ]], $admin->id);
    integrationAssert($pageRepository->findBySlug($slug)?->id === $pageId, 'Created CMS page could not be loaded by slug.');
    integrationAssert(count($sectionRepository->listByPageId($pageId)) === 1, 'CMS page section was not created.');
    $initialRevision = $revisionService->listRevisions($pageId)[0] ?? null;
    integrationAssert(is_array($initialRevision) && $initialRevision['revision_number'] === 1, 'First CMS revision number was not 1.');

    $pageService->updatePageSections($pageId, ['title' => 'Phase 2 Updated Page'], [[
        'section_type' => 'text_block',
        'content_json' => ['heading' => 'Updated', 'content' => 'Updated integration content.'],
        'sort_order' => 7,
        'is_enabled' => 1,
        'background_variant' => 'light',
    ]], $admin->id);
    $updatedPage = $pageRepository->findById($pageId);
    integrationAssert($updatedPage?->title === 'Phase 2 Updated Page', 'CMS page update was not persisted.');
    $keptSectionsBefore = $sectionRepository->listByPageId($pageId);
    integrationAssert(count($keptSectionsBefore) === 1 && $keptSectionsBefore[0]->id !== null, 'Updated section ID missing.');
    $keptSectionId = (int) $keptSectionsBefore[0]->id;
    $pageService->updatePageSections($pageId, ['title' => 'Phase 2 Metadata Only'], null, $admin->id);
    $keptSectionsAfter = $sectionRepository->listByPageId($pageId);
    integrationAssert(count($keptSectionsAfter) === 1 && $keptSectionsAfter[0]->id === $keptSectionId, 'Metadata-only update changed section ID.');
    $revisionHistory = $revisionService->listRevisions($pageId);
    integrationAssert(count($revisionHistory) === 3 && $revisionHistory[0]['revision_number'] === 3, 'CMS revision history did not advance per page.');

    $restored = $revisionService->restoreRevision($pageId, (int) $initialRevision['id'], $admin->id);
    integrationAssert($restored['restored_sections_count'] === 1, 'Revision restore did not restore its section.');
    integrationAssert($pageRepository->findById($pageId)?->title === 'Phase 2 Integration Page', 'Revision restore did not restore the page snapshot.');
    $sectionId = $sectionRepository->create([
        'page_id' => $pageId,
        'section_type' => 'text_block',
        'content_json' => ['heading' => 'Ordered', 'content' => 'Order check.'],
        'sort_order' => 1,
        'is_enabled' => 1,
        'background_variant' => 'default',
    ]);
    $orderedSections = $sectionRepository->listByPageId($pageId);
    integrationAssert(count($orderedSections) === 2 && $orderedSections[0]->sortOrder === 1, 'CMS section ordering did not use migration 012 display_order.');
    $sectionRepository->update($sectionId, [
        'section_type' => 'text_block',
        'content_json' => ['heading' => 'Moved', 'content' => 'Updated order.'],
        'sort_order' => 8,
        'is_enabled' => 1,
        'background_variant' => 'light',
    ]);
    integrationAssert($sectionRepository->delete($sectionId), 'CMS section delete failed.');

    $activeStage = 'media management and SEO metadata';
    $filename = bin2hex(random_bytes(16)) . '.webp';
    $mediaId = $mediaRepository->create([
        'filename' => $filename,
        'original_name' => 'phase2-integration.webp',
        'mime_type' => 'image/webp',
        'file_size' => 123,
        'width' => 1,
        'height' => 1,
        'alt_text' => 'integration media',
        'folder' => 'uploads',
        'uploaded_by' => $admin->id,
    ]);
    integrationAssert($mediaRepository->findByFilename($filename)?->id === $mediaId, 'Media lookup by migration 010 filename failed.');
    $replacementFilename = bin2hex(random_bytes(16)) . '.webp';
    integrationAssert($mediaRepository->replaceFile($mediaId, [
        'filename' => $replacementFilename,
        'original_name' => 'phase2-replacement.webp',
        'mime_type' => 'image/webp',
        'file_size' => 124,
        'width' => 2,
        'height' => 2,
    ]), 'Media replacement metadata update failed.');
    $mediaRepository->updateAltText($mediaId, 'updated integration media');
    integrationAssert($mediaRepository->findById($mediaId)?->altText === 'updated integration media', 'Media alt text update failed.');

    $page = $pageRepository->findById($pageId);
    integrationAssert($page !== null, 'Page disappeared before SEO checks.');
    $pageData = $page->toArray();
    $pageData['og_image_id'] = $mediaId;
    $pageData['updated_by'] = $admin->id;
    $pageRepository->update($pageId, $pageData);
    $structuredData = ['@context' => 'https://schema.org', '@type' => 'WebPage', 'name' => 'Phase 2 Integration'];
    $settingsRepository->savePageSeoMetadata($pageId, '/' . $slug . '.html', json_encode($structuredData, JSON_THROW_ON_ERROR), $admin->id);
    $seoMetadata = $settingsRepository->getPageSeoMetadata($pageId);
    integrationAssert($seoMetadata['canonical_url'] === '/' . $slug . '.html', 'Canonical SEO setting was not persisted.');
    integrationAssert(($seoMetadata['structured_data']['@type'] ?? null) === 'WebPage', 'Structured data SEO setting was not persisted.');
    $seoPage = array_merge($pageRepository->findById($pageId)?->toArray() ?? [], $seoMetadata);
    integrationAssert(CmsSeoValidationService::validatePageSeo($seoPage) === [], 'Persisted SEO metadata failed validation.');
    $seoSnapRevId = $revisionService->createSnapshot($pageId, $admin->id, 'draft');
    $settingsRepository->savePageSeoMetadata($pageId, '/changed-' . $slug . '.html', null, $admin->id);
    $revisionService->restoreRevision($pageId, $seoSnapRevId, $admin->id);
    $restoredSeoMetadata = $settingsRepository->getPageSeoMetadata($pageId);
    integrationAssert($restoredSeoMetadata['canonical_url'] === '/' . $slug . '.html', 'Revision restore did not restore canonical_url.');
    integrationAssert(($restoredSeoMetadata['structured_data']['@type'] ?? null) === 'WebPage', 'Revision restore did not restore structured_data.');

    $pageData = $pageRepository->findById($pageId)?->toArray() ?? [];
    $pageData['og_image_id'] = null;
    $pageData['updated_by'] = $admin->id;
    $pageRepository->update($pageId, $pageData);
    integrationAssert($mediaRepository->deleteById($mediaId), 'Media record delete failed.');

    $activeStage = 'admin enquiry operations';
    $reference = 'IT-' . strtoupper(bin2hex(random_bytes(6)));
    $fingerprint = hash('sha256', random_bytes(32));
    $insertEnquiry = $pdo->prepare(
        'INSERT INTO `enquiries` (`reference_code`, `full_name`, `email`, `phone`, `phone_digits`, `property_type`, `enquiry_type`, `service_id`, `location`, `message`, `enquiry_source`, `consent_accepted`, `consent_accepted_at`, `privacy_policy_version`, `submission_fingerprint`, `ip_address`, `status`)
         VALUES (:reference, :name, :email, :phone, :digits, :property, :type, NULL, :location, :message, :source, 1, UTC_TIMESTAMP(), :policy, :fingerprint, :ip, :status)'
    );
    $insertEnquiry->execute([
        ':reference' => $reference,
        ':name' => 'Integration Enquiry',
        ':email' => 'phase2-' . $suffix . '@integration.invalid',
        ':phone' => '+91 9000000000',
        ':digits' => '919000000000',
        ':property' => 'other',
        ':type' => 'general_enquiry',
        ':location' => 'Integration Test',
        ':message' => 'Disposable integration row.',
        ':source' => 'phase2_test',
        ':policy' => 'integration-test',
        ':fingerprint' => $fingerprint,
        ':ip' => '127.0.0.1',
        ':status' => 'new',
    ]);
    $enquiryId = (int) $pdo->lastInsertId();
    integrationAssert($enquiryRepository->updateStatus($enquiryId, 'contacted', $admin->id, 'Integration status update.'), 'Enquiry status update failed.');
    $noteId = $enquiryRepository->addNote($enquiryId, 'Integration follow-up note.', $admin->id);
    integrationAssert($noteId > 0, 'Enquiry note was not added.');
    integrationAssert($enquiryRepository->updateAssignment($enquiryId, $admin->id, $admin->id), 'Enquiry assignment update failed.');
    integrationAssert(($enquiryRepository->findByIdWithHistory($enquiryId)['enquiry']['status'] ?? null) === 'contacted', 'Enquiry detail did not return the updated status.');
    integrationAssert(($enquiryRepository->listPaginated(['q' => $reference])['total'] ?? 0) === 1, 'Admin enquiry search did not find the test row.');

    $activeStage = 'notifications and activity log';
    $notificationRepository->create($admin->id, 'phase2_test', 'Integration notification', 'Disposable test notification.', 'enquiry', $enquiryId);
    $notificationId = (int) $pdo->lastInsertId();
    $notifications = $notificationRepository->listForAdmin($admin->id, true);
    integrationAssert($notifications['unread_count'] > 0, 'Unread notification count did not include the test notification.');
    integrationAssert($notificationRepository->markAsRead($notificationId, $admin->id), 'Notification could not be marked as read.');
    $activityRepository->log($admin->id, 'phase2_integration_test', 'enquiry', $enquiryId, ['reference_code' => $reference], '127.0.0.1');
    $activity = $activityRepository->listPaginated(1, 50, $admin->id, 'phase2_integration_test');
    integrationAssert($activity['total'] === 1 && $activity['items'][0]->actionType === 'phase2_integration_test', 'Activity log write/list failed.');

    $pdo->rollBack();
    $transactionStarted = false;
    if ($sessionManager->isActive()) {
        $sessionManager->destroy(false);
    }
    ConnectionFactory::reset();
    fwrite(STDOUT, "[PASS] MySQL connection and migrations 001–014 checksum verification.\n");
    fwrite(STDOUT, "[PASS] Admin authentication and CSRF token rotation.\n");
    fwrite(STDOUT, "[PASS] CMS page/section CRUD, ordering, revision history, and restore.\n");
    fwrite(STDOUT, "[PASS] Media lookup, replacement, alt text, and deletion.\n");
    fwrite(STDOUT, "[PASS] SEO metadata persistence and validation.\n");
    fwrite(STDOUT, "[PASS] Admin enquiry operations, notifications, and activity logs.\n");
    fwrite(STDOUT, "[PASS] Transaction rolled back; no integration records were retained.\n");
} catch (Throwable $exception) {
    if ($transactionStarted && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    ConnectionFactory::reset();
    fwrite(STDERR, '[FAIL] ' . $activeStage . ' (' . $exception::class . "). Disposable transaction rolled back where available.\n");
    exit(1);
}
