<?php declare(strict_types=1);

use App\Config\AppConfig;
use App\Config\DatabaseConfig;
use App\Config\MailConfig;
use App\Config\SecurityConfig;
use App\Controllers\AdminEnquiryController;
use App\Controllers\CmsMediaController;
use App\Middleware\AuthMiddleware;
use App\Models\AdminUser;
use App\Models\CmsMedia;
use App\Repositories\ActivityLogRepository;
use App\Repositories\AdminEnquiryRepository;
use App\Repositories\AdminUserRepository;
use App\Repositories\CmsMediaRepository;
use App\Repositories\CmsNavigationRepository;
use App\Repositories\CmsPageRepository;
use App\Repositories\CmsRevisionRepository;
use App\Repositories\CmsSectionRepository;
use App\Repositories\CmsSettingsRepository;
use App\Repositories\EnquiryRepository;
use App\Repositories\NotificationRepository;
use App\Routes\Router;
use App\Services\CmsMediaReferenceService;
use App\Services\CmsRevisionService;
use App\Services\CmsUploadService;
use App\Services\DeduplicationService;
use App\Services\EnquiryEmailTemplate;
use App\Services\EnquirySubmissionService;
use App\Services\SmtpMailerService;
use App\Utils\CsrfToken;
use App\Utils\Logger;
use App\Utils\Request;
use App\Utils\SessionManager;

$backendRoot = dirname(__DIR__);
require_once $backendRoot . DIRECTORY_SEPARATOR . 'bootstrap' . DIRECTORY_SEPARATOR . 'autoload.php';

$assertions = 0;
function assertTrue(bool $condition, string $message): void
{
    global $assertions;
    if (!$condition) {
        fwrite(STDERR, "[FAIL] {$message}\n");
        exit(1);
    }
    $assertions++;
}

function createSqlitePdo(): PDO
{
    $ref = new ReflectionClass(PDO::class);
    /** @var PDO $pdo */
    $pdo = $ref->newInstance('sqlite::memory:', null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    return $pdo;
}

$dummyDb = new DatabaseConfig('127.0.0.1', 3306, 'dgm_isolated_test', 'root', '', 'utf8mb4');
$appConfig = new AppConfig('DGM Facility Services', 'local', false, 'Asia/Kolkata', 'http://dgm.local');
$securityConfig = new SecurityConfig(
    sessionCookieName: 'dgm_p6a_test',
    sessionLifetime: 900,
    sessionIdleTimeout: 900,
    csrfTokenBytes: 32,
    csrfHeaderName: 'X-CSRF-Token',
    cookieSecure: false,
    cookieHttpOnly: true,
    cookieSameSite: 'Strict',
    appKey: bin2hex(random_bytes(32)),
    enquirySubmissionsEnabled: true,
    privacyPolicyVersion: 'v1',
);

// -----------------------------------------------------------------------------
// Task 1: AdminEnquiryRepository::updateAssignment() & controller integration
// -----------------------------------------------------------------------------
$pdo1 = createSqlitePdo();
$pdo1->exec('CREATE TABLE admin_users (id INTEGER PRIMARY KEY AUTOINCREMENT, full_name TEXT, email TEXT, password_hash TEXT, role TEXT, is_active INTEGER, last_login_at TEXT, created_at TEXT, updated_at TEXT)');
$pdo1->exec('CREATE TABLE enquiries (id INTEGER PRIMARY KEY AUTOINCREMENT, reference_code TEXT, assigned_admin_id INTEGER NULL, status TEXT)');
$pdo1->exec('CREATE TABLE notifications (id INTEGER PRIMARY KEY AUTOINCREMENT, admin_user_id INTEGER NULL, type TEXT, title TEXT, message TEXT, entity_type TEXT, entity_id INTEGER, is_read INTEGER DEFAULT 0, read_at TEXT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP)');
$pdo1->exec('CREATE TABLE activity_logs (id INTEGER PRIMARY KEY AUTOINCREMENT, admin_user_id INTEGER NULL, action_type TEXT, entity_type TEXT, entity_id INTEGER, details_json TEXT NULL, ip_address TEXT NULL, user_agent TEXT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP)');

$pdo1->exec("INSERT INTO admin_users (id, full_name, email, password_hash, role, is_active) VALUES (1, 'Manager One', 'm1@example.com', 'h', 'manager', 1), (2, 'Staff Two', 's2@example.com', 'h', 'staff', 1)");
$pdo1->exec("INSERT INTO enquiries (id, reference_code, assigned_admin_id, status) VALUES (1, 'DGM-2026-0001', NULL, 'new')");

$adminEnqRepo = new AdminEnquiryRepository($dummyDb, $pdo1);
$activityRepo1 = new ActivityLogRepository($dummyDb, $pdo1);
$notifRepo1 = new NotificationRepository($dummyDb, $pdo1);
$userRepo1 = new AdminUserRepository($dummyDb);
$enqCtrl1 = new AdminEnquiryController($adminEnqRepo, $userRepo1, $activityRepo1, $notifRepo1);
$actingAdmin = new AdminUser(1, 'Manager One', 'm1@example.com', 'h', 'manager', true, null);

$missingRes = $adminEnqRepo->updateAssignment(999, 1, 1);
assertTrue($missingRes === ['found' => false, 'changed' => false, 'old_assigned_admin_id' => null, 'new_assigned_admin_id' => 1], 'Missing enquiry assignment returns structured array');

$assignRes = $adminEnqRepo->updateAssignment(1, 1, 1);
assertTrue($assignRes === ['found' => true, 'changed' => true, 'old_assigned_admin_id' => null, 'new_assigned_admin_id' => 1], 'Initial assignment returns changed array');

$noopRes = $adminEnqRepo->updateAssignment(1, 1, 1);
assertTrue($noopRes === ['found' => true, 'changed' => false, 'old_assigned_admin_id' => 1, 'new_assigned_admin_id' => 1], 'Unchanged assignment preserves no-op result');

$reassignRes = $adminEnqRepo->updateAssignment(1, 2, 1);
assertTrue($reassignRes === ['found' => true, 'changed' => true, 'old_assigned_admin_id' => 1, 'new_assigned_admin_id' => 2], 'Reassignment returns prior and new admin IDs');

$unassignReq = new Request('PATCH', '/api/v1/admin/enquiry-assignment.php', ['content-type' => 'application/json'], [], '{"id":1,"assigned_admin_id":null}', '127.0.0.1');
$unassignReq = $unassignReq->withAttribute(AuthMiddleware::REQUEST_ADMIN_ATTRIBUTE, $actingAdmin);
$unassignHttp = $enqCtrl1->updateAssignment($unassignReq);
assertTrue($unassignHttp->statusCode() === 200, 'Controller unassignment returns HTTP 200 without 500');
assertTrue(($unassignHttp->payload()['data']['changed'] ?? null) === true && ($unassignHttp->payload()['data']['old_assigned_admin_id'] ?? null) === 2, 'Controller unassignment returns old_assigned_admin_id and changed=true');

$noopHttpReq = new Request('PATCH', '/api/v1/admin/enquiry-assignment.php', ['content-type' => 'application/json'], [], '{"id":1,"assigned_admin_id":null}', '127.0.0.1');
$noopHttpReq = $noopHttpReq->withAttribute(AuthMiddleware::REQUEST_ADMIN_ATTRIBUTE, $actingAdmin);
$noopHttp = $enqCtrl1->updateAssignment($noopHttpReq);
assertTrue($noopHttp->statusCode() === 200 && ($noopHttp->payload()['data']['changed'] ?? null) === false, 'Controller unchanged unassignment returns changed=false');

// -----------------------------------------------------------------------------
// Task 2: NotificationRepository::listForAdmin() isolation & PDO parameter safety
// -----------------------------------------------------------------------------
$pdo2 = createSqlitePdo();
$pdo2->exec('CREATE TABLE notifications (id INTEGER PRIMARY KEY AUTOINCREMENT, admin_user_id INTEGER NULL, type TEXT NOT NULL, title TEXT NOT NULL, message TEXT NOT NULL, entity_type TEXT NULL, entity_id INTEGER NULL, is_read INTEGER NOT NULL DEFAULT 0, read_at TEXT NULL, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)');
$pdo2->exec("INSERT INTO notifications (id, admin_user_id, type, title, message, entity_type, entity_id, is_read, read_at, created_at) VALUES
    (1, 1, 'enquiry_assigned', 'Admin 1 Personal', 'For admin 1 only', 'enquiry', 101, 0, NULL, '2026-12-16 08:00:00'),
    (2, 2, 'enquiry_assigned', 'Admin 2 Personal Unread', 'Secret for admin 2', 'enquiry', 102, 0, NULL, '2026-12-16 08:01:00'),
    (3, 2, 'enquiry_assigned', 'Admin 2 Personal Read', 'Read for admin 2', 'enquiry', 103, 1, '2026-12-16 08:02:00', '2026-12-16 08:02:00'),
    (4, NULL, 'new_enquiry', 'New Public Enquiry', 'Broadcast alert', 'enquiry', 104, 0, NULL, '2026-12-16 08:03:00')");

$notifRepo2 = new NotificationRepository($dummyDb, $pdo2);

$a1AllBefore = $notifRepo2->listForAdmin(1, false, 1, 20);
assertTrue($a1AllBefore['total'] === 2 && $a1AllBefore['unread_count'] === 2, 'Admin 1 initially sees 1 personal + 1 broadcast');
$a1IdsBefore = array_map(static fn ($n): int => $n->id, $a1AllBefore['items']);
assertTrue($a1IdsBefore === [4, 1], 'Admin 1 never sees Admin 2 personal notifications in all-notifications view');

$a2AllBefore = $notifRepo2->listForAdmin(2, false, 1, 20);
assertTrue($a2AllBefore['total'] === 3 && $a2AllBefore['unread_count'] === 2, 'Admin 2 initially sees 2 personal + 1 broadcast with 2 unread');

assertTrue($notifRepo2->markAsRead(4, 1) === true, 'Admin 1 marks broadcast #4 read');
assertTrue($notifRepo2->markAsRead(4, 1) === false, 'Admin 1 cannot mark broadcast #4 read twice');
assertTrue($notifRepo2->markAsRead(2, 1) === false, 'Admin 1 cannot mark Admin 2 personal notification #2 read');

$a1UnreadAfter = $notifRepo2->listForAdmin(1, true, 1, 20);
$a1UnreadIds = array_map(static fn ($n): int => $n->id, $a1UnreadAfter['items']);
assertTrue($a1UnreadIds === [1] && $a1UnreadAfter['total'] === 1 && $a1UnreadAfter['unread_count'] === 1, 'Admin 1 unread view excludes read broadcast #4 and hidden receipt row');

$a1AllAfter = $notifRepo2->listForAdmin(1, false, 1, 20);
$a1AllIds = array_map(static fn ($n): int => $n->id, $a1AllAfter['items']);
assertTrue($a1AllIds === [4, 1] && $a1AllAfter['total'] === 2 && $a1AllAfter['unread_count'] === 1, 'Admin 1 all-notifications view retains read broadcast #4');
assertTrue($a1AllAfter['items'][0]->id === 4 && $a1AllAfter['items'][0]->isRead === true && $a1AllAfter['items'][0]->readAt !== null, 'Broadcast #4 appears as read with timestamp for Admin 1 in all-notifications view');

$a2UnreadAfter = $notifRepo2->listForAdmin(2, true, 1, 20);
$a2UnreadIds = array_map(static fn ($n): int => $n->id, $a2UnreadAfter['items']);
assertTrue($a2UnreadIds === [4, 2] && $a2UnreadAfter['unread_count'] === 2, 'Broadcast #4 remains unread independently for Admin 2');
assertTrue($a2UnreadAfter['items'][0]->id === 4 && $a2UnreadAfter['items'][0]->isRead === false && $a2UnreadAfter['items'][0]->readAt === null, 'Admin 2 sees broadcast #4 still unread');

// -----------------------------------------------------------------------------
// Task 3: page-delete.php compatibility stub resolution + 401 guard
// -----------------------------------------------------------------------------
$pageDeleteStub = $backendRoot . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'api' . DIRECTORY_SEPARATOR . 'v1' . DIRECTORY_SEPARATOR . 'admin' . DIRECTORY_SEPARATOR . 'cms' . DIRECTORY_SEPARATOR . 'page-delete.php';
$expectedFrontController = realpath($backendRoot . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'api' . DIRECTORY_SEPARATOR . 'index.php');
$resolvedPageDeleteTarget = realpath(dirname($pageDeleteStub, 4) . DIRECTORY_SEPARATOR . 'index.php');
assertTrue($expectedFrontController !== false && $resolvedPageDeleteTarget === $expectedFrontController, 'page-delete.php stub resolves cleanly to backend/public/api/index.php');

$tmpSessDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dgm_p6a_sess_' . bin2hex(random_bytes(4));
mkdir($tmpSessDir, 0775, true);
@ini_set('session.save_path', $tmpSessDir);

try {
$router = new Router();
$logger = new Logger($backendRoot . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'logs');
$sessionManager = new SessionManager($securityConfig);
$csrfToken = new CsrfToken($sessionManager, $securityConfig);
$registrar = require $backendRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Routes' . DIRECTORY_SEPARATOR . 'api.php';
$registrar($router, [
    'app' => $appConfig,
    'database' => $dummyDb,
    'mail' => new MailConfig('', 587, 'tls', '', '', '', 'DGM', 'dgm@example.com'),
    'security' => $securityConfig,
], $logger, $sessionManager, $csrfToken);
$unauthDeleteRes = $router->dispatch(new Request('DELETE', '/api/v1/admin/cms/page-delete.php', ['content-type' => 'application/json'], [], '{"id":99}', '127.0.0.1'));
assertTrue($unauthDeleteRes->statusCode() === 401, 'Unauthenticated page-delete.php route returns 401 without deletion');
if ($sessionManager->isActive()) {
    $sessionManager->destroy(false);
}
} finally {
    foreach (glob($tmpSessDir . DIRECTORY_SEPARATOR . '*') ?: [] as $sf) {
        @unlink($sf);
    }
    @rmdir($tmpSessDir);
}

// -----------------------------------------------------------------------------
// Task 4: Media deletion reference isolation & revision preservation
// -----------------------------------------------------------------------------
$tmpMediaDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dgm_p6a_media_' . bin2hex(random_bytes(4));
mkdir($tmpMediaDir, 0775, true);
try {
    $pdo4 = createSqlitePdo();
    $pdo4->exec('CREATE TABLE cms_pages (id INTEGER PRIMARY KEY AUTOINCREMENT, title TEXT, slug TEXT UNIQUE, template TEXT, nav_visible INTEGER, nav_order INTEGER, status TEXT, seo_title TEXT, seo_description TEXT, og_image_id INTEGER NULL, created_by INTEGER NULL, updated_by INTEGER NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP)');
    $pdo4->exec('CREATE TABLE cms_sections (id INTEGER PRIMARY KEY AUTOINCREMENT, page_id INTEGER, component_type TEXT, display_order INTEGER, is_active INTEGER, background_style TEXT, content_json TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP)');
    $pdo4->exec('CREATE TABLE cms_media (id INTEGER PRIMARY KEY AUTOINCREMENT, filename TEXT UNIQUE, original_name TEXT, mime_type TEXT, file_size INTEGER, width INTEGER, height INTEGER, alt_text TEXT NULL, folder TEXT, uploaded_by INTEGER NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP)');
    $pdo4->exec('CREATE TABLE cms_settings (setting_key TEXT PRIMARY KEY, setting_value TEXT NULL, category TEXT, updated_by INTEGER NULL, updated_at TEXT DEFAULT CURRENT_TIMESTAMP)');
    $pdo4->exec('CREATE TABLE cms_design_tokens (token_key TEXT PRIMARY KEY, token_value TEXT, category TEXT, updated_by INTEGER NULL, updated_at TEXT DEFAULT CURRENT_TIMESTAMP)');
    $pdo4->exec('CREATE TABLE cms_navigation_menus (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, slug TEXT UNIQUE)');
    $pdo4->exec('CREATE TABLE cms_navigation_items (id INTEGER PRIMARY KEY AUTOINCREMENT, menu_id INTEGER, parent_id INTEGER NULL, label TEXT, url TEXT, page_id INTEGER NULL, display_order INTEGER, is_active INTEGER, target_blank INTEGER)');
    $pdo4->exec('CREATE TABLE cms_footer_columns (id INTEGER PRIMARY KEY AUTOINCREMENT, title TEXT, display_order INTEGER)');
    $pdo4->exec('CREATE TABLE cms_footer_links (id INTEGER PRIMARY KEY AUTOINCREMENT, column_id INTEGER, label TEXT, url TEXT, display_order INTEGER)');
    $pdo4->exec('CREATE TABLE cms_page_revisions (id INTEGER PRIMARY KEY AUTOINCREMENT, page_id INTEGER, snapshot_json TEXT, published_by INTEGER NULL, published_at TEXT DEFAULT CURRENT_TIMESTAMP)');
    $pdo4->exec('CREATE TABLE activity_logs (id INTEGER PRIMARY KEY AUTOINCREMENT, admin_user_id INTEGER NULL, action_type TEXT, entity_type TEXT, entity_id INTEGER, details_json TEXT NULL, ip_address TEXT NULL, user_agent TEXT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP)');

    $pdo4->exec("INSERT INTO cms_pages (id, title, slug, template, nav_visible, nav_order, status) VALUES (1, 'Home', 'index', 'default', 1, 1, 'published'), (2, 'About', 'about', 'default', 1, 2, 'published')");

    $pageRepo4 = new CmsPageRepository($dummyDb, $pdo4);
    $sectionRepo4 = new CmsSectionRepository($dummyDb, $pdo4);
    $settingsRepo4 = new CmsSettingsRepository($dummyDb, $pdo4);
    $navRepo4 = new CmsNavigationRepository($dummyDb, $pdo4);
    $mediaRepo4 = new CmsMediaRepository($dummyDb, $pdo4);
    $revRepo4 = new CmsRevisionRepository($dummyDb, $pdo4);
    $activityRepo4 = new ActivityLogRepository($dummyDb, $pdo4);

    $revService4 = new CmsRevisionService($pageRepo4, $sectionRepo4, $revRepo4, $dummyDb, $settingsRepo4, $pdo4, $navRepo4, $mediaRepo4);
    $refService4 = new CmsMediaReferenceService($sectionRepo4, $pageRepo4, $settingsRepo4, $revRepo4);
    $uploadService4 = new CmsUploadService($tmpMediaDir);
    $mediaCtrl4 = new CmsMediaController($mediaRepo4, $uploadService4, $refService4, $tmpMediaDir, $activityRepo4, null, $revService4);

    // Media #10: unused, even after unrelated page revisions dump cms_media catalog
    file_put_contents($tmpMediaDir . DIRECTORY_SEPARATOR . 'unused_10.jpg', 'img10');
    $pdo4->exec("INSERT INTO cms_media (id, filename, original_name, mime_type, file_size, width, height, folder) VALUES (10, 'unused_10.jpg', 'unused.jpg', 'image/jpeg', 5, 10, 10, 'uploads')");
    $revWithUnusedId = $revService4->createSnapshot(1, 1, 'published');
    $unusedMedia = $mediaRepo4->findById(10);
    assertTrue($unusedMedia !== null && $refService4->isMediaReferenced($unusedMedia) === false, 'Unused media present only in revision catalog snapshot reports unreferenced');

    $delUnusedReq = (new Request('DELETE', '/api/v1/admin/cms/media-delete.php', ['content-type' => 'application/json'], [], '{"id":10}', '127.0.0.1'))
        ->withAttribute('admin_id', 1);
    $delUnusedRes = $mediaCtrl4->deleteMedia($delUnusedReq);
    assertTrue($delUnusedRes->statusCode() === 200, 'Deleting unreferenced media succeeds even when listed in revision catalog');
    assertTrue($mediaRepo4->findById(10) === null && !is_file($tmpMediaDir . DIRECTORY_SEPARATOR . 'unused_10.jpg'), 'Unused media DB row and binary removed from disk');

    $revService4->restoreRevision(1, $revWithUnusedId, 1);
    assertTrue($mediaRepo4->findById(10) === null, 'Restoring older snapshot does not resurrect deleted unreferenced media row');

    // Media #20: referenced in R1, replaced v1 -> v2, then removed from live section; R1 still protects #20 & v1 binary!
    file_put_contents($tmpMediaDir . DIRECTORY_SEPARATOR . 'used_20_v1.jpg', 'v1');
    file_put_contents($tmpMediaDir . DIRECTORY_SEPARATOR . 'used_20_v2.jpg', 'v2');
    $pdo4->exec("INSERT INTO cms_media (id, filename, original_name, mime_type, file_size, width, height, folder) VALUES (20, 'used_20_v1.jpg', 'hero.jpg', 'image/jpeg', 2, 10, 10, 'uploads')");
    $pdo4->exec("INSERT INTO cms_sections (id, page_id, component_type, display_order, is_active, background_style, content_json) VALUES (50, 2, 'text_block', 1, 1, 'light', '{\"media_id\":20,\"heading\":\"Hi\"}')");
    $revService4->createSnapshot(2, 1, 'published');
    $mediaRepo4->replaceFile(20, ['filename' => 'used_20_v2.jpg', 'original_name' => 'hero2.jpg', 'mime_type' => 'image/jpeg', 'file_size' => 2, 'width' => 10, 'height' => 10]);
    $pdo4->exec("UPDATE cms_sections SET content_json = '{\"heading\":\"Changed without media\"}' WHERE id = 50");

    $delUsedReq = (new Request('DELETE', '/api/v1/admin/cms/media-delete.php', ['content-type' => 'application/json'], [], '{"id":20}', '127.0.0.1'))
        ->withAttribute('admin_id', 1);
    $delUsedRes = $mediaCtrl4->deleteMedia($delUsedReq);
    assertTrue($delUsedRes->statusCode() === 409, 'Media still referenced by restorable revision blocks deletion (409 MEDIA_IN_USE)');
    assertTrue(is_file($tmpMediaDir . DIRECTORY_SEPARATOR . 'used_20_v1.jpg') && is_file($tmpMediaDir . DIRECTORY_SEPARATOR . 'used_20_v2.jpg'), 'Both old and current binaries for revision-referenced media remain intact on disk');

    // Media #30: historical path match only inside restorable revision after replace
    file_put_contents($tmpMediaDir . DIRECTORY_SEPARATOR . 'hist_30_v1.jpg', 'hv1');
    file_put_contents($tmpMediaDir . DIRECTORY_SEPARATOR . 'hist_30_v2.jpg', 'hv2');
    $pdo4->exec("INSERT INTO cms_media (id, filename, original_name, mime_type, file_size, width, height, folder) VALUES (30, 'hist_30_v1.jpg', 'hist.jpg', 'image/jpeg', 3, 10, 10, 'uploads')");
    $pdo4->exec("INSERT INTO cms_sections (id, page_id, component_type, display_order, is_active, background_style, content_json) VALUES (51, 2, 'text_block', 2, 1, 'light', '{\"image_url\":\"/storage/uploads/hist_30_v1.jpg\"}')");
    $revService4->createSnapshot(2, 1, 'published');
    $mediaRepo4->replaceFile(30, ['filename' => 'hist_30_v2.jpg', 'original_name' => 'hist2.jpg', 'mime_type' => 'image/jpeg', 'file_size' => 3, 'width' => 10, 'height' => 10]);
    $pdo4->exec("DELETE FROM cms_sections WHERE id = 51");
    $media30 = $mediaRepo4->findById(30);
    assertTrue($media30 !== null && $refService4->isMediaReferenced($media30) === true, 'Historical replaced filename referenced in restorable revision still protects current media #30');

    // Media #40: unreferenced media replaced v1 -> v2 then deleted cleanly removes DB row and unreferenced binaries
    file_put_contents($tmpMediaDir . DIRECTORY_SEPARATOR . 'rep_unused_40_v1.jpg', 'ru1');
    file_put_contents($tmpMediaDir . DIRECTORY_SEPARATOR . 'rep_unused_40_v2.jpg', 'ru2');
    $pdo4->exec("INSERT INTO cms_media (id, filename, original_name, mime_type, file_size, width, height, folder) VALUES (40, 'rep_unused_40_v1.jpg', 'rep1.jpg', 'image/jpeg', 3, 10, 10, 'uploads')");
    $revService4->createSnapshot(1, 1, 'published');
    $mediaRepo4->replaceFile(40, ['filename' => 'rep_unused_40_v2.jpg', 'original_name' => 'rep2.jpg', 'mime_type' => 'image/jpeg', 'file_size' => 3, 'width' => 10, 'height' => 10]);
    $delRepUnusedReq = (new Request('DELETE', '/api/v1/admin/cms/media-delete.php', ['content-type' => 'application/json'], [], '{"id":40}', '127.0.0.1'))
        ->withAttribute('admin_id', 1);
    $delRepUnusedRes = $mediaCtrl4->deleteMedia($delRepUnusedReq);
    assertTrue($delRepUnusedRes->statusCode() === 200, 'Deleting replaced but genuinely unreferenced media succeeds (HTTP 200)');
    assertTrue(!is_file($tmpMediaDir . DIRECTORY_SEPARATOR . 'rep_unused_40_v1.jpg') && !is_file($tmpMediaDir . DIRECTORY_SEPARATOR . 'rep_unused_40_v2.jpg'), 'Genuinely unreferenced binaries removed cleanly on delete');
} finally {
    if (is_dir($tmpMediaDir)) {
        foreach (glob($tmpMediaDir . DIRECTORY_SEPARATOR . '*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($tmpMediaDir);
    }
}

// -----------------------------------------------------------------------------
// Task 6: Advisory lock enforcement in SmtpMailerService & EnquirySubmissionService
// -----------------------------------------------------------------------------
function createLockedEnquiryPdo(callable $getLockFn, array &$counters): PDO
{
    $pdo = createSqlitePdo();
    $pdo->exec('CREATE TABLE services (id INTEGER PRIMARY KEY, slug TEXT, name TEXT, is_active INTEGER)');
    $pdo->exec("INSERT INTO services (id, slug, name, is_active) VALUES (1, 'electrical-services', 'Electrical Services', 1)");
    $pdo->exec('CREATE TABLE enquiries (id INTEGER PRIMARY KEY AUTOINCREMENT, reference_code TEXT UNIQUE, full_name TEXT, email TEXT, phone TEXT, phone_digits TEXT, property_type TEXT, enquiry_type TEXT, service_id INTEGER NULL, location TEXT, message TEXT, enquiry_source TEXT, consent_accepted INTEGER, consent_accepted_at TEXT, privacy_policy_version TEXT, submission_fingerprint TEXT, ip_address TEXT NULL, status TEXT, email_notified_at TEXT NULL, last_mail_error TEXT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP)');
    $pdo->exec('CREATE TABLE enquiry_status_history (id INTEGER PRIMARY KEY AUTOINCREMENT, enquiry_id INTEGER, entry_type TEXT, old_status TEXT NULL, new_status TEXT, changed_by_admin_id INTEGER NULL, remark TEXT, follow_up_at TEXT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP)');

    $pdo->sqliteCreateFunction('GET_LOCK', static function (string $name, int $timeout) use ($getLockFn, &$counters): int {
        $counters['get_lock']++;
        return $getLockFn($name, $timeout);
    }, 2);
    $pdo->sqliteCreateFunction('RELEASE_LOCK', static function (string $name) use (&$counters): int {
        $counters['release_lock']++;
        return 1;
    }, 1);
    return $pdo;
}

$mailEnabledCfg = new MailConfig(
    host: 'smtp.example.com',
    port: 587,
    encryption: 'tls',
    username: 'mailer@example.com',
    password: 'smtp-secret-value',
    fromAddress: 'no-reply@example.com',
    fromName: 'DGM Facility Services',
    toAddress: 'dgm@example.com',
    toName: 'DGM Facility Services',
    timeoutSeconds: 10,
    enabled: true,
);
$template = new EnquiryEmailTemplate();

// 6A: Mail lock timeout -> temporary_failure, zero emails sent, zero release calls
$counters1 = ['get_lock' => 0, 'release_lock' => 0];
$mailPdo1 = createLockedEnquiryPdo(static fn (): int => 0, $counters1);
$mailPdo1->exec("INSERT INTO enquiries (id, reference_code, full_name, email, phone, phone_digits, property_type, enquiry_type, service_id, location, message, enquiry_source, consent_accepted, consent_accepted_at, privacy_policy_version, submission_fingerprint, status) VALUES (1, 'DGM-2026-A1', 'Suresh', 's@example.com', '9876543210', '9876543210', 'office', 'individual_service', 1, 'Guindy', 'Need electrical checkup', 'contact_page', 1, '2026-12-16 09:00:00', 'v1', 'fp1', 'new')");
$mailRepo1 = new EnquiryRepository($dummyDb, $mailPdo1);
$enq1 = $mailRepo1->findByIdForMail(1);
$mailerCalls1 = 0;
$mailer1 = new SmtpMailerService($mailEnabledCfg, $appConfig, $template, null, static function () use (&$mailerCalls1): object {
    $mailerCalls1++;
    return new stdClass();
});
$timeoutMailRes = $mailer1->deliverAndTrackPersistedEnquiry($enq1, $mailRepo1);
assertTrue($timeoutMailRes['status'] === SmtpMailerService::STATUS_TEMPORARY_FAILURE, 'Mail lock timeout returns temporary_failure');
assertTrue($mailerCalls1 === 0 && $counters1['release_lock'] === 0, 'Mail lock timeout sends zero emails and never releases unacquired lock');
assertTrue($mailPdo1->query('SELECT last_mail_error FROM enquiries WHERE id = 1')->fetchColumn() === null, 'Mail lock timeout does not overwrite last_mail_error');

// 6B: Mail lock exception -> propagates without releasing unacquired lock
$counters2 = ['get_lock' => 0, 'release_lock' => 0];
$mailPdo2 = createLockedEnquiryPdo(static function (): int {
    throw new RuntimeException('DB lock failure');
}, $counters2);
$mailPdo2->exec("INSERT INTO enquiries (id, reference_code, full_name, email, phone, phone_digits, property_type, enquiry_type, service_id, location, message, enquiry_source, consent_accepted, consent_accepted_at, privacy_policy_version, submission_fingerprint, status) VALUES (1, 'DGM-2026-A2', 'Suresh', 's@example.com', '9876543210', '9876543210', 'office', 'individual_service', 1, 'Guindy', 'Need electrical checkup', 'contact_page', 1, '2026-12-16 09:00:00', 'v1', 'fp2', 'new')");
$mailRepo2 = new EnquiryRepository($dummyDb, $mailPdo2);
$enq2 = $mailRepo2->findByIdForMail(1);
$mailLockExCaught = false;
try {
    $mailer1->deliverAndTrackPersistedEnquiry($enq2, $mailRepo2);
} catch (Throwable) {
    $mailLockExCaught = true;
}
assertTrue($mailLockExCaught && $counters2['release_lock'] === 0, 'Mail lock acquisition exception skips release');

// 6C: Mail lock acquired -> sends once & releases; mailer throw -> still releases in finally
$counters3 = ['get_lock' => 0, 'release_lock' => 0];
$mailPdo3 = createLockedEnquiryPdo(static fn (): int => 1, $counters3);
$mailPdo3->exec("INSERT INTO enquiries (id, reference_code, full_name, email, phone, phone_digits, property_type, enquiry_type, service_id, location, message, enquiry_source, consent_accepted, consent_accepted_at, privacy_policy_version, submission_fingerprint, status) VALUES (1, 'DGM-2026-A3', 'Suresh', 's@example.com', '9876543210', '9876543210', 'office', 'individual_service', 1, 'Guindy', 'Need electrical checkup', 'contact_page', 1, '2026-12-16 09:00:00', 'v1', 'fp3', 'new')");
$mailRepo3 = new EnquiryRepository($dummyDb, $mailPdo3);
$enq3 = $mailRepo3->findByIdForMail(1);
$mailer3Calls = 0;
$fakeTransport = new #[\AllowDynamicProperties] class {
    public function __call(string $n, array $a): mixed
    {
        return true;
    }
    public function send(): bool
    {
        return true;
    }
};
$mailer3 = new SmtpMailerService($mailEnabledCfg, $appConfig, $template, null, static function () use (&$mailer3Calls, $fakeTransport): object {
    $mailer3Calls++;
    return $fakeTransport;
});
$sentRes = $mailer3->deliverAndTrackPersistedEnquiry($enq3, $mailRepo3);
assertTrue($sentRes['status'] === SmtpMailerService::STATUS_SENT && $mailer3Calls === 1 && $counters3['release_lock'] === 1, 'Acquired mail lock sends once and releases lock');
$dupRes = $mailer3->deliverAndTrackPersistedEnquiry($enq3, $mailRepo3);
assertTrue($dupRes['status'] === SmtpMailerService::STATUS_ALREADY_NOTIFIED && $mailer3Calls === 1 && $counters3['release_lock'] === 2, 'Second acquired retry respects email_notified_at and sends zero duplicates');

$throwingFactoryMailer = new SmtpMailerService($mailEnabledCfg, $appConfig, $template, null, static function (): object {
    throw new RuntimeException('Transport construction failure');
});
$mailPdo3->exec("UPDATE enquiries SET email_notified_at = NULL WHERE id = 1");
$afterSendExRes = $throwingFactoryMailer->deliverAndTrackPersistedEnquiry($enq3, $mailRepo3);
assertTrue($afterSendExRes['status'] === SmtpMailerService::STATUS_TEMPORARY_FAILURE && $counters3['release_lock'] === 3, 'Mailer exception after lock acquisition still releases lock');

// 6D: EnquiryRepository fingerprint lock + EnquirySubmissionService pre-existing Validator block check
$subCounters1 = ['get_lock' => 0, 'release_lock' => 0];
$subPdo1 = createLockedEnquiryPdo(static fn (): int => 0, $subCounters1);
$subRepo1 = new EnquiryRepository($dummyDb, $subPdo1);
assertTrue($subRepo1->acquireFingerprintLock('abc123', 3) === false && $subCounters1['get_lock'] === 1, 'Repository acquireFingerprintLock returns false on GET_LOCK=0 timeout');

$subCounters2 = ['get_lock' => 0, 'release_lock' => 0];
$subPdo2 = createLockedEnquiryPdo(static function (): int {
    throw new RuntimeException('Simulated GET_LOCK PDO error');
}, $subCounters2);
$subRepo2 = new EnquiryRepository($dummyDb, $subPdo2);
$repoLockEx = false;
try {
    $subRepo2->acquireFingerprintLock('abc123', 3);
} catch (RuntimeException) {
    $repoLockEx = true;
}
assertTrue($repoLockEx && $subCounters2['release_lock'] === 0, 'Repository lock exception propagates cleanly');

$subCounters3 = ['get_lock' => 0, 'release_lock' => 0];
$subPdo3 = createLockedEnquiryPdo(static fn (): int => 1, $subCounters3);
$subRepo3 = new EnquiryRepository($dummyDb, $subPdo3);
assertTrue($subRepo3->acquireFingerprintLock('abc123', 3) === true, 'Repository acquireFingerprintLock returns true when GET_LOCK=1');
$subRepo3->releaseFingerprintLock('abc123');
assertTrue($subCounters3['release_lock'] === 1, 'Repository releaseFingerprintLock releases lock cleanly');

// End-to-end verification of EnquirySubmissionService::submit() reaching acquireFingerprintLock()
// now that Validator::hasValidEmailDomain() validates the extracted domain properly.
$validEnquiryPayload = [
    'full_name' => 'Kavitha Raman',
    'email' => 'kavitha@example.com',
    'phone' => '9876543210',
    'property_type' => 'office',
    'enquiry_type' => 'individual_service',
    'service_slug' => 'electrical-services',
    'location' => 'Adyar, Chennai',
    'message' => 'Requesting electrical distribution board inspection this week.',
    'consent' => true,
];
$subServiceTimeout = new EnquirySubmissionService($subRepo1, new DeduplicationService($subRepo1, $securityConfig), $securityConfig);
$timeoutCaught = false;
try {
    $subServiceTimeout->submit($validEnquiryPayload, '127.0.0.1');
} catch (RuntimeException $e) {
    $timeoutCaught = str_contains($e->getMessage(), 'deduplication lock');
}
assertTrue($timeoutCaught, 'EnquirySubmissionService::submit() reaches GET_LOCK and aborts on lock timeout');
assertTrue($subCounters1['get_lock'] === 2 && $subCounters1['release_lock'] === 0, 'Timeout reaches acquireFingerprintLock, returns false, and does not release unacquired lock');
assertTrue((int) $subPdo1->query('SELECT COUNT(*) FROM enquiries')->fetchColumn() === 0, 'Timeout inserts zero enquiry rows');

$subServiceEx = new EnquirySubmissionService($subRepo2, new DeduplicationService($subRepo2, $securityConfig), $securityConfig);
$subExCaught = false;
try {
    $subServiceEx->submit($validEnquiryPayload, '127.0.0.1');
} catch (RuntimeException $e) {
    $subExCaught = str_contains($e->getMessage(), 'Simulated GET_LOCK');
}
assertTrue($subExCaught && $subCounters2['release_lock'] === 0, 'Lock acquisition exception propagates without inserting or releasing');

$subServiceOk = new EnquirySubmissionService($subRepo3, new DeduplicationService($subRepo3, $securityConfig), $securityConfig);
$createdOut = $subServiceOk->submit($validEnquiryPayload, '127.0.0.1');
assertTrue(($createdOut['outcome'] ?? null) === 'created', 'Valid enquiry with acquired lock persists cleanly');
$dupOut = $subServiceOk->submit($validEnquiryPayload, '127.0.0.1');
assertTrue(($dupOut['outcome'] ?? null) === 'duplicate', 'Second submission hits duplicate check under lock');
assertTrue((int) $subPdo3->query('SELECT COUNT(*) FROM enquiries')->fetchColumn() === 1, 'Only one row created across duplicate submission');
assertTrue($subCounters3['release_lock'] === 3, 'Lock released cleanly across created and duplicate outcomes');

fwrite(STDOUT, "\n[DONE] All {$assertions} isolated Phase 6A regression assertions passed.\n");
exit(0);
