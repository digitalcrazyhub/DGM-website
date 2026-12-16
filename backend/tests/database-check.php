<?php declare(strict_types=1);

/**
 * DGM Facility Services — PHP 8.4 Database & Migration Integration Verification Script.
 *
 * Run on Windows XAMPP CLI after configuring backend/.env and running migrate.php:
 *   C:\xampp\php\php.exe backend/tests/database-check.php
 */

use App\Config\DatabaseConfig;
use App\Config\DomainCatalog;
use App\Repositories\ConnectionFactory;

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI execution only.\n");
}

$backendRoot = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'backend';
/** @var array<string, mixed> $container */
$container = require $backendRoot . DIRECTORY_SEPARATOR . 'bootstrap' . DIRECTORY_SEPARATOR . 'app.php';

$assertions = 0;

function check(bool $condition, string $label): void
{
    global $assertions;
    if (!$condition) {
        fwrite(STDERR, "[FAIL] {$label}\n");
        exit(1);
    }
    $assertions++;
    fwrite(STDOUT, "[PASS] {$label}\n");
}

// 1. Validate ConnectionFactory error sanitization and incomplete-config guards (offline-safe).
$incompleteConfig = new DatabaseConfig('127.0.0.1', 3306, '', 'root', 'sentinel_secret_pw', 'utf8mb4');
$incompleteCaught = false;
try {
    ConnectionFactory::createConnection($incompleteConfig);
} catch (RuntimeException $e) {
    $incompleteCaught = !str_contains($e->getMessage(), 'sentinel_secret_pw');
}
check($incompleteCaught, 'ConnectionFactory rejects incomplete DB config without leaking password');

$badCharsetConfig = new DatabaseConfig('127.0.0.1', 3306, 'dgm_facility_services', 'root', 'sentinel_secret_pw', 'latin1');
$charsetCaught = false;
try {
    ConnectionFactory::createConnection($badCharsetConfig);
} catch (RuntimeException $e) {
    $charsetCaught = str_contains($e->getMessage(), 'utf8mb4') && !str_contains($e->getMessage(), 'sentinel_secret_pw');
}
check($charsetCaught, 'ConnectionFactory enforces utf8mb4 charset and protects credentials');

// 2. Live MySQL & migration state checks (requires configured backend/.env + applied migrations).
/** @var DatabaseConfig $liveConfig */
$liveConfig = $container['database'];
if (trim($liveConfig->database) === '' || trim($liveConfig->username) === '') {
    fwrite(
        STDERR,
        "\n[ABORT] backend/.env does not configure DB_NAME and DB_USERNAME yet.\n" .
        "Create the MySQL database in XAMPP phpMyAdmin, update backend/.env, run:\n" .
        "  php backend/database/migrate.php\n" .
        "and rerun this script.\n"
    );
    exit(2);
}

ConnectionFactory::reset();
$pdo = ConnectionFactory::getConnection($liveConfig);

$tz = (string) $pdo->query('SELECT @@session.time_zone')->fetchColumn();
check($tz === '+00:00', "PDO session time_zone is UTC (+00:00), got '{$tz}'");

$tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
sort($tables);
$expectedTables = [
    'activity_logs',
    'admin_users',
    'cms_design_tokens',
    'cms_footer_columns',
    'cms_footer_links',
    'cms_media',
    'cms_navigation_items',
    'cms_navigation_menus',
    'cms_page_revisions',
    'cms_pages',
    'cms_sections',
    'cms_settings',
    'enquiries',
    'enquiry_status_history',
    'notifications',
    'rate_limits',
    'schema_migrations',
    'services',
];
check($tables === $expectedTables, 'MySQL contains strictly the 18 approved schema tables (migrations 001-014)');

$migrationCount = (int) $pdo->query('SELECT COUNT(*) FROM `schema_migrations`')->fetchColumn();
check($migrationCount === 14, "schema_migrations records strictly 14 applied migrations (found {$migrationCount})");

$adminCount = (int) $pdo->query('SELECT COUNT(*) FROM `admin_users`')->fetchColumn();
check($adminCount === 0, 'admin_users contains 0 seeded default/backdoor accounts by default');

$services = $pdo->query('SELECT `id`, `slug`, `name`, `display_order`, `is_active` FROM `services` ORDER BY `display_order` ASC')->fetchAll();
check(count($services) === 9, 'services table contains strictly 9 approved services');

$expectedSlugs = DomainCatalog::serviceSlugs();
$actualSlugs = array_map(static fn (array $row): string => (string) $row['slug'], $services);
check($actualSlugs === $expectedSlugs, 'services slugs match DomainCatalog::APPROVED_SERVICES order');

// 3. Verify nullable service_id for General Enquiry & FK integrity inside a rolled-back transaction.
$pdo->beginTransaction();
try {
    $ref = 'TEST-' . bin2hex(random_bytes(4));
    $insertGeneral = $pdo->prepare(
        "INSERT INTO `enquiries`
         (`reference_code`, `full_name`, `email`, `phone`, `phone_digits`, `property_type`, `enquiry_type`, `service_id`, `location`, `message`, `consent_accepted`, `consent_accepted_at`, `privacy_policy_version`, `submission_fingerprint`)
         VALUES (:ref, 'Verification Probe', 'probe@example.com', '9876543210', '9876543210', 'apartment', 'general_enquiry', NULL, 'Kochi', 'Verification message probe', 1, UTC_TIMESTAMP(), '2026-01', :fp)"
    );
    $insertGeneral->execute([':ref' => $ref, ':fp' => hash('sha256', $ref)]);
    $enquiryId = (int) $pdo->lastInsertId();
    check($enquiryId > 0, 'General Enquiry accepts service_id = NULL');

    $fkRejected = false;
    try {
        $insertInvalidService = $pdo->prepare(
            "INSERT INTO `enquiries`
             (`reference_code`, `full_name`, `email`, `phone`, `phone_digits`, `property_type`, `enquiry_type`, `service_id`, `location`, `message`, `consent_accepted`, `consent_accepted_at`, `privacy_policy_version`, `submission_fingerprint`)
             VALUES (:ref, 'Verification Probe', 'probe@example.com', '9876543210', '9876543210', 'apartment', 'individual_service', 99, 'Kochi', 'Bad FK probe', 1, UTC_TIMESTAMP(), '2026-01', :fp)"
        );
        $insertInvalidService->execute([':ref' => $ref . '-BAD', ':fp' => hash('sha256', $ref . '-BAD')]);
    } catch (PDOException) {
        $fkRejected = true;
    }
    check($fkRejected, 'fk_enquiries_service rejects non-existent service_id values');
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
}

fwrite(STDOUT, "\n[DONE] All {$assertions} PHP/MySQL database checks passed.\n");
