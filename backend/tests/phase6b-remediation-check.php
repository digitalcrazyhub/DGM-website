<?php declare(strict_types=1);

/**
 * Isolated Phase 6B Regression Suite (Tasks 0A, 0B, 1, 2, 3)
 * Uses in-memory SQLite (with PRAGMA foreign_keys = ON) and temp output under sys_get_temp_dir().
 * Never connects to production MySQL, invokes SMTP, or modifies the project's dist/ output.
 */

use App\Config\DatabaseConfig;
use App\Config\DomainCatalog;
use App\Config\SecurityConfig;
use App\Controllers\CmsDesignSettingsController;
use App\Controllers\CmsFooterController;
use App\Controllers\CmsHeroCarouselController;
use App\Controllers\CmsInnerBannerController;
use App\Controllers\CmsNavigationController;
use App\Controllers\CmsPageController;
use App\Controllers\CmsSectionController;
use App\Controllers\CmsSeoController;
use App\Controllers\ServiceCatalogueController;
use App\Repositories\ActivityLogRepository;
use App\Repositories\CmsMediaRepository;
use App\Repositories\CmsNavigationRepository;
use App\Repositories\CmsPageRepository;
use App\Repositories\CmsRevisionRepository;
use App\Repositories\CmsSectionRepository;
use App\Repositories\CmsSettingsRepository;
use App\Repositories\DeduplicationService as _Unused;
use App\Repositories\EnquiryRepository;
use App\Repositories\ServiceRepository;
use App\Services\CmsDesignSettingsService;
use App\Services\CmsInnerBannerService;
use App\Services\CmsNavigationFooterService;
use App\Services\CmsPageService;
use App\Services\CmsPublishingPreviewService;
use App\Services\CmsReleaseService;
use App\Services\CmsRevisionService;
use App\Services\DeduplicationService;
use App\Services\EnquirySubmissionService;
use App\Utils\Request;
use App\Utils\Validator;

$backendRoot = dirname(__DIR__);
$projectRoot = dirname($backendRoot);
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

function createFkSqlitePdo(): PDO
{
    $ref = new ReflectionClass(PDO::class);
    /** @var PDO $pdo */
    $pdo = $ref->newInstance('sqlite::memory:', null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON');
    return $pdo;
}

function createCmsSchemaPdo(): PDO
{
    $pdo = createFkSqlitePdo();
    $pdo->exec('CREATE TABLE admin_users (id INTEGER PRIMARY KEY AUTOINCREMENT, full_name TEXT, email TEXT, password_hash TEXT, role TEXT, is_active INTEGER DEFAULT 1, last_login_at TEXT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP)');
    $pdo->exec("INSERT INTO admin_users (id, full_name, email, password_hash, role, is_active) VALUES (1, 'Super Admin', 'admin@example.com', 'hash', 'super_admin', 1)");

    $pdo->exec('CREATE TABLE cms_media (id INTEGER PRIMARY KEY AUTOINCREMENT, filename TEXT UNIQUE, original_name TEXT, mime_type TEXT, file_size INTEGER, width INTEGER NULL, height INTEGER NULL, alt_text TEXT NULL, folder TEXT DEFAULT \'uploads\', uploaded_by INTEGER NULL REFERENCES admin_users(id) ON DELETE SET NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP)');
    $pdo->exec('CREATE TABLE cms_pages (id INTEGER PRIMARY KEY AUTOINCREMENT, title TEXT, slug TEXT UNIQUE, template TEXT DEFAULT \'default\', nav_visible INTEGER DEFAULT 1, nav_order INTEGER DEFAULT 0, status TEXT DEFAULT \'draft\', seo_title TEXT NULL, seo_description TEXT NULL, og_image_id INTEGER NULL REFERENCES cms_media(id) ON DELETE SET NULL, created_by INTEGER NULL REFERENCES admin_users(id) ON DELETE SET NULL, updated_by INTEGER NULL REFERENCES admin_users(id) ON DELETE SET NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP)');
    $pdo->exec('CREATE TABLE cms_sections (id INTEGER PRIMARY KEY AUTOINCREMENT, page_id INTEGER NOT NULL REFERENCES cms_pages(id) ON DELETE CASCADE, reusable_section_id INTEGER NULL, component_type TEXT, content_json TEXT, display_order INTEGER DEFAULT 0, is_active INTEGER DEFAULT 1, background_style TEXT DEFAULT \'default\', layout_config TEXT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP)');
    $pdo->exec('CREATE TABLE cms_page_revisions (id INTEGER PRIMARY KEY AUTOINCREMENT, page_id INTEGER NOT NULL REFERENCES cms_pages(id) ON DELETE CASCADE, snapshot_json TEXT, published_by INTEGER NULL REFERENCES admin_users(id) ON DELETE SET NULL, published_at TEXT DEFAULT CURRENT_TIMESTAMP)');
    $pdo->exec('CREATE TABLE cms_settings (id INTEGER PRIMARY KEY AUTOINCREMENT, setting_key TEXT UNIQUE, setting_value TEXT NULL, category TEXT DEFAULT \'general\', updated_by INTEGER NULL REFERENCES admin_users(id) ON DELETE SET NULL, updated_at TEXT DEFAULT CURRENT_TIMESTAMP)');
    $pdo->exec('CREATE TABLE cms_design_tokens (id INTEGER PRIMARY KEY AUTOINCREMENT, token_key TEXT UNIQUE, token_value TEXT, category TEXT DEFAULT \'color\', updated_by INTEGER NULL REFERENCES admin_users(id) ON DELETE SET NULL, updated_at TEXT DEFAULT CURRENT_TIMESTAMP)');
    $pdo->exec('CREATE TABLE cms_navigation_menus (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, slug TEXT UNIQUE)');
    $pdo->exec('CREATE TABLE cms_navigation_items (id INTEGER PRIMARY KEY AUTOINCREMENT, menu_id INTEGER NOT NULL REFERENCES cms_navigation_menus(id) ON DELETE CASCADE, parent_id INTEGER NULL REFERENCES cms_navigation_items(id) ON DELETE CASCADE, label TEXT, url TEXT, page_id INTEGER NULL REFERENCES cms_pages(id) ON DELETE SET NULL, display_order INTEGER DEFAULT 0, is_active INTEGER DEFAULT 1, target_blank INTEGER DEFAULT 0)');
    $pdo->exec('CREATE TABLE cms_footer_columns (id INTEGER PRIMARY KEY AUTOINCREMENT, title TEXT, display_order INTEGER DEFAULT 0)');
    $pdo->exec('CREATE TABLE cms_footer_links (id INTEGER PRIMARY KEY AUTOINCREMENT, column_id INTEGER NOT NULL REFERENCES cms_footer_columns(id) ON DELETE CASCADE, label TEXT, url TEXT, display_order INTEGER DEFAULT 0)');
    $pdo->exec('CREATE TABLE services (id INTEGER PRIMARY KEY AUTOINCREMENT, slug TEXT UNIQUE, name TEXT, display_order INTEGER DEFAULT 1, is_active INTEGER DEFAULT 1, created_at TEXT DEFAULT CURRENT_TIMESTAMP)');
    $pdo->exec('CREATE TABLE activity_logs (id INTEGER PRIMARY KEY AUTOINCREMENT, admin_user_id INTEGER NULL, action_type TEXT, entity_type TEXT NULL, entity_id INTEGER NULL, details_json TEXT NULL, ip_address TEXT NULL, user_agent TEXT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP)');

    $order = 1;
    $stmt = $pdo->prepare('INSERT INTO services (slug, name, display_order, is_active) VALUES (?, ?, ?, 1)');
    foreach (DomainCatalog::APPROVED_SERVICES as $slug => $name) {
        $stmt->execute([$slug, $name, $order++]);
    }
    return $pdo;
}

function removeDirRecursive(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $entry) {
        if ($entry->isDir() && !$entry->isLink()) {
            @rmdir($entry->getPathname());
        } else {
            @unlink($entry->getPathname());
        }
    }
    @rmdir($dir);
}

function directoryFingerprint(string $directory): ?string
{
    if (!is_dir($directory)) {
        return null;
    }

    $entries = [];
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );
    foreach ($iterator as $entry) {
        $relativePath = substr($entry->getPathname(), strlen($directory) + 1);
        if ($entry->isDir()) {
            $entries[] = 'dir:' . $relativePath;
            continue;
        }

        if (!$entry->isFile()) {
            continue;
        }
        $contentHash = hash_file('sha256', $entry->getPathname());
        if (!is_string($contentHash)) {
            throw new RuntimeException('Unable to fingerprint project dist/ file: ' . $relativePath);
        }
        $entries[] = 'file:' . $relativePath . ':' . $contentHash;
    }

    sort($entries, SORT_STRING);
    return hash('sha256', implode("\n", $entries));
}

$projectDistPath = $projectRoot . DIRECTORY_SEPARATOR . 'dist';
$projectDistBefore = directoryFingerprint($projectDistPath);

$dummyDb = new DatabaseConfig('127.0.0.1', 3306, 'dgm_p6b_isolated', 'root', '', 'utf8mb4');
$securityConfig = new SecurityConfig(
    sessionCookieName: 'dgm_p6b',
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

// =============================================================================
// Task 0A: Email Validator & Enquiry Lock Reachability
// =============================================================================
$baseEnquiry = [
    'full_name' => 'Meera Nair',
    'email' => '',
    'phone' => '+91 9876543210',
    'property_type' => 'apartment',
    'enquiry_type' => 'individual_service',
    'service_slug' => 'electrical-services',
    'location' => 'Velachery, Chennai',
    'message' => 'Need switchboard inspection and ceiling fan installation.',
    'consent' => true,
];

foreach ([
    '9876543210' => '9876543210',
    '+91 98765 43210' => '9876543210',
    '91-9876543210' => '9876543210',
] as $phone => $normalizedDigits) {
    $result = Validator::validatePublicEnquiry(array_merge($baseEnquiry, [
        'email' => 'meera@example.com',
        'phone' => $phone,
    ]));
    assertTrue($result['valid'] === true, "Valid Indian mobile number must pass Validator: {$phone}");
    assertTrue(
        $result['data']['phone_digits'] === $normalizedDigits,
        "Country code must be removed from normalized phone digits: {$phone}"
    );
}

foreach ([
    '044-2223-4567',
    '+1 (415) 555-0199',
    '5987654321',
    '91+9876543210',
] as $invalidPhone) {
    $result = Validator::validatePublicEnquiry(array_merge($baseEnquiry, [
        'email' => 'meera@example.com',
        'phone' => $invalidPhone,
    ]));
    assertTrue(
        $result['valid'] === false && isset($result['errors']['phone']),
        "Invalid Indian mobile number must fail Validator: {$invalidPhone}"
    );
}

foreach ([
    'meera@example.com',
    'meera.nair+work@sub.domain.co.in',
    'contact@xn--d1acpjx3f.xn--p1ai',
] as $validEmail) {
    $res = Validator::validatePublicEnquiry(array_merge($baseEnquiry, ['email' => $validEmail]));
    assertTrue($res['valid'] === true, "Valid email must pass Validator: {$validEmail}");
}

foreach ([
    'not-an-email',
    '@example.com',
    'meera@localhost',
    'meera@bad..example.com',
    'meera@-bad.com',
    'meera@bad-.com',
    'meera@bad.c',
    'meera@123.45',
    'meera@bad_host.com',
    "meera@example.com\r\nBcc:evil@example.com",
] as $badEmail) {
    $res = Validator::validatePublicEnquiry(array_merge($baseEnquiry, ['email' => $badEmail]));
    assertTrue($res['valid'] === false && isset($res['errors']['email']), "Invalid/malformed email must fail Validator: {$badEmail}");
}

// Verify EnquirySubmissionService::submit() reaches acquireFingerprintLock() for valid payload
$lockHits = 0;
$lockReleases = 0;
$enqPdo = createFkSqlitePdo();
$enqPdo->exec('CREATE TABLE services (id INTEGER PRIMARY KEY, slug TEXT, name TEXT, is_active INTEGER)');
$enqPdo->exec("INSERT INTO services (id, slug, name, is_active) VALUES (1, 'electrical-services', 'Electrical Services', 1)");
$enqPdo->exec('CREATE TABLE enquiries (id INTEGER PRIMARY KEY AUTOINCREMENT, reference_code TEXT UNIQUE, full_name TEXT, email TEXT, phone TEXT, phone_digits TEXT, property_type TEXT, enquiry_type TEXT, service_id INTEGER NULL, location TEXT, message TEXT, enquiry_source TEXT, consent_accepted INTEGER, consent_accepted_at TEXT, privacy_policy_version TEXT, submission_fingerprint TEXT, ip_address TEXT NULL, status TEXT, email_notified_at TEXT NULL, last_mail_error TEXT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP)');
$enqPdo->exec('CREATE TABLE enquiry_status_history (id INTEGER PRIMARY KEY AUTOINCREMENT, enquiry_id INTEGER, entry_type TEXT, old_status TEXT NULL, new_status TEXT, changed_by_admin_id INTEGER NULL, remark TEXT, follow_up_at TEXT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP)');
$enqPdo->sqliteCreateFunction('GET_LOCK', static function () use (&$lockHits): int {
    $lockHits++;
    return 1;
}, 2);
$enqPdo->sqliteCreateFunction('RELEASE_LOCK', static function () use (&$lockReleases): int {
    $lockReleases++;
    return 1;
}, 1);

$enqRepo = new EnquiryRepository($dummyDb, $enqPdo);
$enqService = new EnquirySubmissionService($enqRepo, new DeduplicationService($enqRepo, $securityConfig), $securityConfig);
$submitResult = $enqService->submit(array_merge($baseEnquiry, ['email' => 'meera@example.com']), '127.0.0.1');
assertTrue(($submitResult['outcome'] ?? '') === 'created' && $lockHits === 1 && $lockReleases === 1, 'Valid enquiry reaches fingerprint GET_LOCK and persists cleanly');

// =============================================================================
// Task 1: CMS Revision Restore Integrity
// =============================================================================
$pdo = createCmsSchemaPdo();
$pageRepo = new CmsPageRepository($dummyDb, $pdo);
$sectionRepo = new CmsSectionRepository($dummyDb, $pdo);
$revRepo = new CmsRevisionRepository($dummyDb, $pdo);
$settingsRepo = new CmsSettingsRepository($dummyDb, $pdo);
$navRepo = new CmsNavigationRepository($dummyDb, $pdo);
$mediaRepo = new CmsMediaRepository($dummyDb, $pdo);
$activityRepo = new ActivityLogRepository($dummyDb, $pdo);
$serviceRepo = new ServiceRepository($dummyDb, $pdo);

$revService = new CmsRevisionService($pageRepo, $sectionRepo, $revRepo, $dummyDb, $settingsRepo, $pdo, $navRepo, $mediaRepo);
$pageService = new CmsPageService($pageRepo, $sectionRepo, $revService, $activityRepo, $dummyDb, $pdo, $settingsRepo);

// Seed media, settings, tokens, menus, footer, and two pages
$pdo->exec("INSERT INTO cms_media (id, filename, original_name, mime_type, file_size, width, height, folder, uploaded_by) VALUES (91, 'og91.jpg', 'og.jpg', 'image/jpeg', 1200, 1200, 630, 'uploads', 1)");
$pdo->exec("INSERT INTO cms_media (id, filename, original_name, mime_type, file_size, width, height, folder, uploaded_by) VALUES (92, 'other92.jpg', 'other.jpg', 'image/jpeg', 1000, 800, 500, 'uploads', 1)");
$settingsRepo->upsertSetting('business_address', 'Original Address Chennai', 'contact', 1);
$pdo->exec("INSERT INTO cms_design_tokens (token_key, token_value, category, updated_by) VALUES ('primary_color', '#102D55', 'color', 1)");
$menuId = $navRepo->createMenu('Header Menu', 'header');
$navKeepId = $navRepo->createNavigationItem(['menu_id' => $menuId, 'parent_id' => null, 'label' => 'Home', 'url' => '/index.html', 'page_id' => null, 'display_order' => 1, 'is_active' => 1, 'target_blank' => 0]);
$colId = $navRepo->createFooterColumn('Quick Links', 1);
$footerKeepId = $navRepo->createFooterLink($colId, 'Home', '/index.html', 1);

$indexId = $pageService->createPageWithSections([
    'title' => 'DGM Facility Services',
    'slug' => 'index',
    'template' => 'default',
    'status' => 'published',
    'seo_title' => 'DGM Facility Services | Chennai',
    'seo_description' => 'Doorstep General Maintenance in Chennai.',
], [], 1);

$pageAId = $pageService->createPageWithSections([
    'title' => 'Custom Guide',
    'slug' => 'custom-guide',
    'template' => 'default',
    'status' => 'published',
    'seo_title' => 'Custom Guide v1',
    'seo_description' => 'Version 1 description for custom guide.',
    'og_image_id' => 91,
], [
    ['section_type' => 'text_block', 'sort_order' => 0, 'is_enabled' => 1, 'content_json' => ['heading' => 'Version Alpha', 'content' => 'Copy A']],
], 1);
$revsAfterCreate = $revService->listRevisions($pageAId);
assertTrue(count($revsAfterCreate) === 1, 'createPageWithSections records initial revision 1');

// Deduplication: identical save via updatePageSections does NOT create duplicate snapshot (even if updated_at bumps)
$pdo->exec("UPDATE cms_pages SET updated_at = '2099-01-01 00:00:00' WHERE id = " . $pageAId);
$pageService->updatePageSections($pageAId, [], [
    ['id' => $sectionRepo->listByPageId($pageAId)[0]->id, 'section_type' => 'text_block', 'sort_order' => 0, 'is_enabled' => 1, 'content_json' => ['heading' => 'Version Alpha', 'content' => 'Copy A']],
], 1);
assertTrue(count($revService->listRevisions($pageAId)) === 1, 'updatePageSections deduplicates identical snapshot save');

$settingsRepo->savePageSeoMetadata($pageAId, '/custom-guide.html', null, 1);
$rev1Id = (int) ($revService->createSnapshotIfChanged($pageAId, 1, 'published') ?? $revsAfterCreate[0]['id']);
assertTrue(count($revService->listRevisions($pageAId)) === 2, 'Adding page_seo captures revision cleanly');

// Mutate Page A to state B (Rev 2) AND update global settings, nav, footer, design tokens, unrelated media 92
$pageService->updatePageSections($pageAId, [
    'title' => 'Custom Guide Beta',
    'seo_title' => 'Custom Guide v2',
    'seo_description' => 'Version 2 description for custom guide.',
    'og_image_id' => 92,
], [
    ['id' => $sectionRepo->listByPageId($pageAId)[0]->id, 'section_type' => 'text_block', 'sort_order' => 0, 'is_enabled' => 1, 'content_json' => ['heading' => 'Version Beta', 'content' => 'Copy B']],
], 1);
$settingsRepo->savePageSeoMetadata($pageAId, '/custom-guide-v2.html', null, 1);

// Also test revert deduplication fix (A -> B -> A must create a new snapshot!)
$pageService->updatePageSections($pageAId, [
    'title' => 'Custom Guide',
    'seo_title' => 'Custom Guide v1',
    'seo_description' => 'Version 1 description for custom guide.',
    'og_image_id' => 91,
], [
    ['id' => $sectionRepo->listByPageId($pageAId)[0]->id, 'section_type' => 'text_block', 'sort_order' => 0, 'is_enabled' => 1, 'content_json' => ['heading' => 'Version Alpha', 'content' => 'Copy A']],
], 1);
$revsAfterManualRevert = $revService->listRevisions($pageAId);
assertTrue(count($revsAfterManualRevert) === 4, 'Manual revert A -> B -> A creates new revision instead of suppressing earlier hash');
assertTrue($revService->createSnapshotIfChanged($pageAId, 1, 'published') === null, 'Consecutive duplicate save after revert is deduplicated');

// Move Page A forward again to State B so we can test restoring Rev 1!
$pageService->updatePageSections($pageAId, [
    'title' => 'Custom Guide Beta',
    'seo_title' => 'Custom Guide v2',
    'seo_description' => 'Version 2 description for custom guide.',
    'og_image_id' => 92,
], [
    ['id' => $sectionRepo->listByPageId($pageAId)[0]->id, 'section_type' => 'text_block', 'sort_order' => 0, 'is_enabled' => 1, 'content_json' => ['heading' => 'Version Beta', 'content' => 'Copy B']],
], 1);

// Mutate global site state AFTER Rev 1 was taken
$settingsRepo->upsertSetting('business_address', 'New Updated Chennai Office', 'contact', 1);
$settingsRepo->updateDesignToken('primary_color', '#0F172A');
$navAddedId = $navRepo->createNavigationItem(['menu_id' => $menuId, 'parent_id' => null, 'label' => 'New Nav', 'url' => '/contact.html', 'page_id' => null, 'display_order' => 2, 'is_active' => 1, 'target_blank' => 0]);
$footerAddedId = $navRepo->createFooterLink($colId, 'Contact', '/contact.html', 2);

// Remove media 91 completely BEFORE restoring Rev 1 (which points og_image_id = 91) to test FK ordering!
// Clear page 2's temporary non-og reference first so SQLite lets us delete media 91 before restore
$pdo->exec('UPDATE cms_pages SET og_image_id = 92 WHERE id = ' . $pageAId);
$pdo->exec('DELETE FROM cms_media WHERE id = 91');
assertTrue($mediaRepo->findById(91) === null, 'Setup removed media 91 cleanly prior to restore');

$restoreRes = $revService->restoreRevision($pageAId, $rev1Id, 1);
assertTrue($restoreRes['restored_global_state'] === false, 'Default single-page restore does not trigger global state overwrite');
assertTrue($pageRepo->findById($pageAId)?->ogImageId === 91, 'Restoring Rev 1 restores media 91 before cms_pages update (safe FK order)');
assertTrue($mediaRepo->findById(91) !== null, 'Media 91 row re-created safely via FK order before page update');
assertTrue($pageRepo->findById($pageAId)?->title === 'Custom Guide', 'Single-page restore restores page title');
assertTrue($pdo->query("SELECT setting_value FROM cms_settings WHERE setting_key = 'business_address'")->fetchColumn() === 'New Updated Chennai Office', 'Single-page restore preserves global settings');
assertTrue($pdo->query("SELECT token_value FROM cms_design_tokens WHERE token_key = 'primary_color'")->fetchColumn() === '#0F172A', 'Single-page restore preserves design tokens');
assertTrue($navRepo->findNavigationItemById($navAddedId) !== null, 'Single-page restore preserves global navigation items');
assertTrue($navRepo->findFooterLinkById($footerAddedId) !== null, 'Single-page restore preserves global footer links');
assertTrue($settingsRepo->getPageSeoMetadata($pageAId)['canonical_url'] === '/custom-guide.html', 'Single-page restore restores page_seo canonical_url');

// Test v1 legacy snapshot backward compatibility (no schema_version, no page_seo, no media array, missing og_image_id 999)
$v1Payload = json_encode([
    'page' => [
        'title' => 'Legacy V1 Title',
        'slug' => 'custom-guide',
        'template' => 'default',
        'status' => 'published',
        'seo_title' => 'Legacy V1 SEO',
        'seo_description' => 'Legacy V1 Desc',
        'og_image_id' => 999,
    ],
    'sections' => [
        ['component_type' => 'text_block', 'display_order' => 0, 'is_active' => 1, 'content_json' => ['heading' => 'Legacy Heading', 'content' => 'Legacy Content']],
    ],
], JSON_THROW_ON_ERROR);
$v1RevId = $revRepo->create(['page_id' => $pageAId, 'content_json' => $v1Payload, 'published_by' => 1]);
$v1Restored = $revService->restoreRevision($pageAId, $v1RevId, 1);
assertTrue($v1Restored['cleared_missing_og_image'] === true && $pageRepo->findById($pageAId)?->ogImageId === null, 'v1 snapshot with vanished og_image_id clears missing FK safely');
assertTrue($pageRepo->findById($pageAId)?->title === 'Legacy V1 Title', 'v1 snapshot restores title and legacy section fields');
assertTrue($settingsRepo->getPageSeoMetadata($pageAId)['canonical_url'] === '/custom-guide.html', 'v1 snapshot without page_seo preserves current page_seo');

// Test deleted custom page reference inside global snapshot restoration
$deletedPromoId = $pageService->createPageWithSections([
    'title' => 'Deleted Promo',
    'slug' => 'deleted-promo',
    'template' => 'default',
    'status' => 'published',
    'seo_title' => 'Promo Title',
    'seo_description' => 'Promo Desc',
], [], 1);
$promoNavId = $navRepo->createNavigationItem(['menu_id' => $menuId, 'parent_id' => null, 'label' => 'Promo', 'url' => '/deleted-promo.html', 'page_id' => $deletedPromoId, 'display_order' => 3, 'is_active' => 1, 'target_blank' => 0]);
$promoFooterId = $navRepo->createFooterLink($colId, 'Promo Footer', '/deleted-promo.html', 3);
$extNavId = $navRepo->createNavigationItem(['menu_id' => $menuId, 'parent_id' => null, 'label' => 'External Partner', 'url' => 'https://partner.example.org/deleted-promo.html', 'page_id' => null, 'display_order' => 4, 'is_active' => 1, 'target_blank' => 1]);
$extFooterId = $navRepo->createFooterLink($colId, 'External Partner', 'https://partner.example.org/deleted-promo.html', 4);

$globalSnapRevId = $revService->createSnapshot($indexId, 1, 'published');
$pageCountBeforeDelete = count($pageRepo->listAll());

// Task 3: deletePage prunes stale nav & footer links matching deleted page while preserving external URLs
$pageService->deletePage($deletedPromoId, 1);
assertTrue($navRepo->findNavigationItemById($promoNavId) === null, 'deletePage removes nav item pointing to deleted page_id/url');
assertTrue($navRepo->findFooterLinkById($promoFooterId) === null, 'deletePage removes footer link pointing to deleted page URL');
assertTrue($navRepo->findNavigationItemById($extNavId) !== null, 'deletePage strictly preserves valid external URL in navigation');
assertTrue($navRepo->findFooterLinkById($extFooterId) !== null, 'deletePage strictly preserves valid external URL in footer');

// Now explicitly restore global state from snapshot that referenced deletedPromoId
$globalRestoreRes = $revService->restoreGlobalSnapshotRevision($indexId, $globalSnapRevId, 1);
assertTrue($globalRestoreRes['restored_global_state'] === true, 'Global snapshot restore reports restored_global_state=true');
assertTrue($globalRestoreRes['skipped_deleted_page_links'] >= 1, 'Global restore skips historical nav/footer links to deleted custom page');
assertTrue(count($pageRepo->listAll()) === $pageCountBeforeDelete - 1, 'Global restore never invents replacement CMS pages for deleted references');
assertTrue($pageRepo->findBySlug('deleted-promo') === null, 'Deleted page remains absent after global restore');

// =============================================================================
// Task 2 & Task 3: Static Release Integrity, Core Page Preservation, Mount Prefix,
// Services Grid, Dynamic Sitemap, Disabled Service Handling, Mutation Sync & Rollback
// =============================================================================
$tempWorkDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dgm-p6b-work-' . bin2hex(random_bytes(5));
$tempDistDir = $tempWorkDir . DIRECTORY_SEPARATOR . 'dist';
$tempLockDir = $tempWorkDir . DIRECTORY_SEPARATOR . 'lock';
mkdir($tempWorkDir, 0755, true);

try {
    $previewDir = $backendRoot . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'cms-preview';
    $previewService = new CmsPublishingPreviewService($pageRepo, $sectionRepo, $navRepo, $mediaRepo, $settingsRepo, $previewDir, null, $serviceRepo);
    $releaseService = new CmsReleaseService($pageRepo, $sectionRepo, $navRepo, $mediaRepo, $settingsRepo, $pageService, $previewService, $projectRoot, $tempDistDir, $tempLockDir, $serviceRepo);

    // Seed core pages for test coverage: about (draft), gallery (archived), services (published, 0 sections -> preserved!), electrical-services (published -> toggled active/inactive via ServiceCatalogueController)
    $aboutId = $pageService->createPageWithSections([
        'title' => 'About Us',
        'slug' => 'about',
        'template' => 'default',
        'status' => 'draft',
        'seo_title' => 'About DGM | Chennai',
        'seo_description' => 'About DGM Facility Services.',
    ], [], 1);
    $galleryId = $pageService->createPageWithSections([
        'title' => 'Gallery',
        'slug' => 'gallery',
        'template' => 'default',
        'status' => 'archived',
        'seo_title' => 'Gallery DGM | Chennai',
        'seo_description' => 'Gallery DGM Facility Services.',
    ], [], 1);
    $servicesCoreId = $pageService->createPageWithSections([
        'title' => 'Our Services',
        'slug' => 'services',
        'template' => 'default',
        'status' => 'published',
        'seo_title' => 'Services DGM | Chennai',
        'seo_description' => 'Nine approved property services across Chennai.',
    ], [], 1);
    $electricalCoreId = $pageService->createPageWithSections([
        'title' => 'Electrical Services',
        'slug' => 'electrical-services',
        'template' => 'service',
        'status' => 'published',
        'seo_title' => 'Electrical Services DGM | Chennai',
        'seo_description' => 'Electrical maintenance services across Chennai.',
    ], [], 1);

    // Create a custom published page featuring a services_grid CMS component
    $campaignId = $pageService->createPageWithSections([
        'title' => 'Monsoon Campaign',
        'slug' => 'monsoon-campaign',
        'template' => 'default',
        'status' => 'published',
        'seo_title' => 'Monsoon Maintenance Campaign',
        'seo_description' => 'Monsoon readiness maintenance campaign in Chennai.',
        'og_image_id' => 92,
    ], [
        ['section_type' => 'services_grid', 'sort_order' => 0, 'is_enabled' => 1, 'content_json' => ['title' => 'Approved Services Grid', 'subtitle' => 'Active catalogue order']],
    ], 1);

    // Simulate HTTP subdirectory mount in $_SERVER['SCRIPT_NAME'] while running release
    $origScriptName = $_SERVER['SCRIPT_NAME'] ?? null;
    $_SERVER['SCRIPT_NAME'] = '/submount/backend/public/api/v1/admin/cms/page-publish.php';
    try {
        $releaseOut = $releaseService->releaseStatus($campaignId, 1, 'published');
    } finally {
        if ($origScriptName === null) {
            unset($_SERVER['SCRIPT_NAME']);
        } else {
            $_SERVER['SCRIPT_NAME'] = $origScriptName;
        }
    }

    assertTrue($projectDistBefore === directoryFingerprint($projectDistPath), 'Pre-existing project dist/ output remains unchanged');
    assertTrue(is_dir($tempDistDir), 'Isolated staged release promoted cleanly to temp dist/');
    assertTrue(!is_file($tempDistDir . DIRECTORY_SEPARATOR . 'about.html'), 'Unpublished draft core page about.html is excluded from release');
    assertTrue(!is_file($tempDistDir . DIRECTORY_SEPARATOR . 'gallery.html'), 'Archived core page gallery.html is excluded from release');
    assertTrue(is_file($tempDistDir . DIRECTORY_SEPARATOR . 'services.html'), 'Published core page services.html exists');
    assertTrue(is_file($tempDistDir . DIRECTORY_SEPARATOR . 'monsoon-campaign.html'), 'Published custom page monsoon-campaign.html exists');

    $coreIndexHtml = file_get_contents($tempDistDir . DIRECTORY_SEPARATOR . 'index.html') ?: '';
    assertTrue(str_contains($coreIndexHtml, 'class="l-service-grid"'), 'Published core index.html preserves rich static content');
    assertTrue(str_contains($coreIndexHtml, '/assets/css/cms-tokens.css'), 'Published core index.html includes generated cms-tokens.css');
    $rootPos = strpos($coreIndexHtml, 'root.css');
    $tokensPos = strpos($coreIndexHtml, 'cms-tokens.css');
    assertTrue($rootPos !== false && $tokensPos !== false && $tokensPos > $rootPos, 'cms-tokens.css loads AFTER root.css for proper CSS cascade');
    assertTrue(str_contains($coreIndexHtml, 'New Updated Chennai Office'), 'Published core index.html reflects connected business_address in footer');

    $campaignHtml = file_get_contents($tempDistDir . DIRECTORY_SEPARATOR . 'monsoon-campaign.html') ?: '';
    assertTrue(!str_contains($campaignHtml, '/submount/'), 'Static release HTML must never leak $_SERVER SCRIPT_NAME HTTP mount prefix');
    assertTrue(!str_contains($campaignHtml, '<!-- 9 Approved Services Grid rendered from Domain Catalog -->'), 'services_grid renders real cards instead of stub comment');
    assertTrue(str_contains($campaignHtml, 'data-service-slug="electrical-services"') && str_contains($campaignHtml, 'c-catalog-card'), 'services_grid renders approved catalog cards');
    assertTrue(str_contains($campaignHtml, 'og:image" content="https://dgmfacilityservices.com/api/v1/media/serve.php?id=92"'), 'Custom page renders configured og_image_id in og:image meta');

    $sitemapXml = file_get_contents($tempDistDir . DIRECTORY_SEPARATOR . 'sitemap.xml') ?: '';
    assertTrue(str_contains($sitemapXml, 'https://dgmfacilityservices.com/monsoon-campaign.html'), 'Dynamic sitemap.xml includes published custom page');
    assertTrue(!str_contains($sitemapXml, 'about.html') && !str_contains($sitemapXml, 'gallery.html') && !str_contains($sitemapXml, 'deleted-promo.html') && !str_contains($sitemapXml, '404.html'), 'Dynamic sitemap.xml excludes draft, archived, deleted, and 404 pages');

    // Now test disabling + reordering services via ServiceCatalogueController (with release sync!)
    $svcCtrl = new ServiceCatalogueController($serviceRepo, $activityRepo, $releaseService);
    $elecRow = $serviceRepo->findBySlug('electrical-services');
    $plumbRow = $serviceRepo->findBySlug('plumbing-services');
    $acRow = $serviceRepo->findBySlug('ac-services');

    $disableReq = (static function (array $payload): Request {
        $req = new Request('PATCH', '/api/v1/admin/services.php', ['content-type' => 'application/json'], [], json_encode($payload, JSON_THROW_ON_ERROR), '127.0.0.1');
        return $req->withAttribute('admin_id', 1);
    })(['id' => $elecRow['id'], 'name' => 'Electrical Services', 'display_order' => 9, 'is_active' => 0]);
    $disableRes = $svcCtrl->update($disableReq);
    assertTrue($disableRes->statusCode() === 200, 'ServiceCatalogueController disables Electrical Services cleanly: HTTP ' . $disableRes->statusCode() . ' ' . $disableRes->toJson());

    $reorderReq = (static function (array $payload): Request {
        $req = new Request('PATCH', '/api/v1/admin/services.php', ['content-type' => 'application/json'], [], json_encode($payload, JSON_THROW_ON_ERROR), '127.0.0.1');
        return $req->withAttribute('admin_id', 1);
    })(['id' => $acRow['id'], 'name' => 'AC Services', 'display_order' => 1, 'is_active' => 1]);
    $svcCtrl->update($reorderReq);

    $reorderPlumbReq = (static function (array $payload): Request {
        $req = new Request('PATCH', '/api/v1/admin/services.php', ['content-type' => 'application/json'], [], json_encode($payload, JSON_THROW_ON_ERROR), '127.0.0.1');
        return $req->withAttribute('admin_id', 1);
    })(['id' => $plumbRow['id'], 'name' => 'Plumbing Services', 'display_order' => 2, 'is_active' => 1]);
    $svcCtrl->update($reorderPlumbReq);

    // Check release state after service catalogue disable + reorder!
    assertTrue(!is_file($tempDistDir . DIRECTORY_SEPARATOR . 'electrical-services.html'), 'Disabled service detail HTML is removed from deployed dist/ (consistent with .htaccess ErrorDocument 404)');
    $campaignAfterDisable = file_get_contents($tempDistDir . DIRECTORY_SEPARATOR . 'monsoon-campaign.html') ?: '';
    assertTrue(!str_contains($campaignAfterDisable, 'data-service-slug="electrical-services"'), 'Disabled service omitted from rendered services_grid');
    $acPos = strpos($campaignAfterDisable, 'data-service-slug="ac-services"');
    $plumbPos = strpos($campaignAfterDisable, 'data-service-slug="plumbing-services"');
    assertTrue($acPos !== false && $plumbPos !== false && $acPos < $plumbPos, 'Active services in services_grid follow updated display_order');
    assertTrue(!str_contains($campaignAfterDisable, 'href="electrical-services.html"') && !str_contains($campaignAfterDisable, 'href="/electrical-services.html"'), 'Header/footer links exclude disabled service detail URL');
    $servicesPageHtml = file_get_contents($tempDistDir . DIRECTORY_SEPARATOR . 'services.html') ?: '';
    assertTrue(!str_contains($servicesPageHtml, 'data-service-slug="electrical-services"'), 'Static services.html catalog hides disabled service server-side');
    $plumbingHtml = file_get_contents($tempDistDir . DIRECTORY_SEPARATOR . 'plumbing-services.html') ?: '';
    assertTrue(!str_contains($plumbingHtml, 'href="electrical-services.html"') && !str_contains($plumbingHtml, 'href="/electrical-services.html"'), 'Disabled service link removed from related cards and shared chrome');
    $sitemapAfterDisable = file_get_contents($tempDistDir . DIRECTORY_SEPARATOR . 'sitemap.xml') ?: '';
    assertTrue(!str_contains($sitemapAfterDisable, 'electrical-services.html'), 'Dynamic sitemap.xml excludes disabled service detail URL');

    // Re-enable Electrical Services -> automatically re-published in dist/ & sitemap.xml
    $reenableReq = (static function (array $payload): Request {
        $req = new Request('PATCH', '/api/v1/admin/services.php', ['content-type' => 'application/json'], [], json_encode($payload, JSON_THROW_ON_ERROR), '127.0.0.1');
        return $req->withAttribute('admin_id', 1);
    })(['id' => $elecRow['id'], 'name' => 'Electrical Services', 'display_order' => 1, 'is_active' => 1]);
    $svcCtrl->update($reenableReq);
    assertTrue(is_file($tempDistDir . DIRECTORY_SEPARATOR . 'electrical-services.html'), 'Re-enabled service detail HTML is restored into dist/ on sync');
    assertTrue(str_contains(file_get_contents($tempDistDir . DIRECTORY_SEPARATOR . 'sitemap.xml') ?: '', 'electrical-services.html'), 'Re-enabled service URL returns to sitemap.xml');

    // Check Design Token update syncs cms-tokens.css immediately via CmsDesignSettingsController
    $designCtrl = new CmsDesignSettingsController($settingsRepo, new CmsDesignSettingsService($settingsRepo), $revService, $releaseService);
    $tokenReq = (static function (): Request {
        $r = new Request('PATCH', '/api/v1/admin/cms/design-tokens.php', ['content-type' => 'application/json'], [], '{"tokens":{"primary_color":"#1A365D"}}', '127.0.0.1');
        return $r->withAttribute('admin_id', 1);
    })();
    $designRes = $designCtrl->updateDesignTokens($tokenReq);
    assertTrue($designRes->statusCode() === 200, 'Design tokens controller updates and syncs release cleanly');
    assertTrue(str_contains(file_get_contents($tempDistDir . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'css' . DIRECTORY_SEPARATOR . 'cms-tokens.css') ?: '', '#1A365D'), 'cms-tokens.css updated in dist/ after token mutation');

    // Check CmsPageController::deletePage removes monsoon-campaign.html + nav/footer links + updates sitemap
    $pageCtrl = new CmsPageController($pageRepo, $sectionRepo, $pageService, $revService, $activityRepo, $navRepo, $mediaRepo, $settingsRepo, $releaseService);
    $delNavId = $navRepo->createNavigationItem(['menu_id' => $menuId, 'parent_id' => null, 'label' => 'Monsoon Link', 'url' => '/monsoon-campaign.html', 'page_id' => $campaignId, 'display_order' => 5, 'is_active' => 1, 'target_blank' => 0]);
    $delReq = (static function (int $id): Request {
        $r = new Request('DELETE', '/api/v1/admin/cms/page-delete.php', ['content-type' => 'application/json'], [], json_encode(['id' => $id], JSON_THROW_ON_ERROR), '127.0.0.1');
        return $r->withAttribute('admin_id', 1);
    })($campaignId);
    $delRes = $pageCtrl->deletePage($delReq);
    assertTrue($delRes->statusCode() === 200, 'deletePage executes staged release deletion cleanly');
    assertTrue(!is_file($tempDistDir . DIRECTORY_SEPARATOR . 'monsoon-campaign.html'), 'Deleted custom page removed from dist/');
    assertTrue(!str_contains(file_get_contents($tempDistDir . DIRECTORY_SEPARATOR . 'sitemap.xml') ?: '', 'monsoon-campaign.html'), 'Deleted custom page removed from sitemap.xml');
    assertTrue($navRepo->findNavigationItemById($delNavId) === null, 'deleteAndRelease cleans stale nav links in DB');

    // Check Navigation, Footer, and Inner Banner controllers also trigger release sync cleanly when dist exists
    $navCtrl = new CmsNavigationController($navRepo, new CmsNavigationFooterService($navRepo), $activityRepo, $revService, $releaseService);
    $addNavRes = $navCtrl->createNavigationItem((static function (int $menuId): Request {
        $r = new Request('POST', '/api/v1/admin/cms/navigation-item-create.php', ['content-type' => 'application/json'], [], json_encode([
            'menu_id' => $menuId,
            'label' => 'Verified Guide',
            'url' => '/verified-guide.html',
            'display_order' => 6,
            'is_active' => 1,
        ], JSON_THROW_ON_ERROR), '127.0.0.1');
        return $r->withAttribute('admin_id', 1);
    })($menuId));
    assertTrue($addNavRes->statusCode() === 201, 'Navigation item creation triggers synced release cleanly');
    assertTrue(str_contains(file_get_contents($tempDistDir . DIRECTORY_SEPARATOR . 'services.html') ?: '', 'Verified Guide'), 'Synced dist/ HTML reflects new navigation item immediately');

    // Check rollback restores prior dist/ cleanly if DB persistence fails AFTER staging promotion
    file_put_contents($tempDistDir . DIRECTORY_SEPARATOR . 'rollback-sentinel.txt', 'PRIOR_RELEASE_INTACT');
    $pdo->exec('CREATE TRIGGER block_about_status BEFORE UPDATE ON cms_pages WHEN NEW.slug = \'about\' BEGIN SELECT RAISE(ABORT, \'Simulated persistence failure\'); END;');
    $rollbackTriggered = false;
    try {
        $releaseService->releaseStatus($aboutId, 1, 'published');
    } catch (Throwable) {
        $rollbackTriggered = true;
    } finally {
        $pdo->exec('DROP TRIGGER IF EXISTS block_about_status');
    }
    assertTrue($rollbackTriggered, 'Failed persistence after promotion throws cleanly');
    assertTrue(file_get_contents($tempDistDir . DIRECTORY_SEPARATOR . 'rollback-sentinel.txt') === 'PRIOR_RELEASE_INTACT', 'Rollback restores prior dist/ directory completely on post-promote persistence failure');
    assertTrue(!is_file($tempDistDir . DIRECTORY_SEPARATOR . 'about.html'), 'Rolled-back dist/ does not contain failed release page');

    // Check lock contention guard in CmsReleaseService
    $lockHandle = fopen($tempLockDir . DIRECTORY_SEPARATOR . '.cms-publish.lock', 'c');
    assertTrue(is_resource($lockHandle) && flock($lockHandle, LOCK_EX | LOCK_NB), 'Test acquired publish lock handle cleanly');
    $lockBlocked = false;
    try {
        $releaseService->syncRelease();
    } catch (RuntimeException $e) {
        $lockBlocked = str_contains($e->getMessage(), 'already in progress');
    } finally {
        flock($lockHandle, LOCK_UN);
        fclose($lockHandle);
    }
    assertTrue($lockBlocked, 'Concurrent release fails cleanly when publish lock is held');
} finally {
    removeDirRecursive($tempWorkDir);
    assertTrue($projectDistBefore === directoryFingerprint($projectDistPath), 'Pre-existing project dist/ output remains unchanged after isolated tests');
}

fwrite(STDOUT, "\n[DONE] All {$assertions} isolated Phase 6B regression assertions passed.\n");
exit(0);
