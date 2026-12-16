<?php declare(strict_types=1);

/**
 * DGM Facility Services — CMS Initial Data Seed Script.
 * Idempotently seeds the 20 existing public pages, default design tokens, and site settings.
 * CLI-only execution guard.
 */

use App\Config\DatabaseConfig;
use App\Repositories\ConnectionFactory;

if (PHP_SAPI !== 'cli') {
    if (!headers_sent()) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
    }
    echo json_encode([
        'success' => false,
        'error' => [
            'code' => 'FORBIDDEN',
            'message' => 'CMS seeding script may only be executed via the PHP CLI.',
        ],
    ], JSON_UNESCAPED_UNICODE);
    exit(1);
}

$backendRoot = dirname(__DIR__, 2);
$bootstrapFile = $backendRoot . DIRECTORY_SEPARATOR . 'bootstrap' . DIRECTORY_SEPARATOR . 'app.php';
if (!is_file($bootstrapFile)) {
    fwrite(STDERR, "[ERROR] Backend bootstrap file was not found.\n");
    exit(1);
}

/** @var array<string, mixed> $container */
$container = require $bootstrapFile;
$databaseConfig = $container['database'] ?? null;

if (!$databaseConfig instanceof DatabaseConfig) {
    fwrite(STDERR, "[ERROR] Database configuration failed to initialize.\n");
    exit(1);
}

try {
    $pdo = ConnectionFactory::getConnection($databaseConfig);
    $pdo->query('SELECT 1')->fetchColumn();
} catch (Throwable $exception) {
    fwrite(STDERR, '[ERROR] ' . $exception->getMessage() . "\n");
    exit(1);
}

fwrite(STDOUT, "DGM Facility Services — CMS Initial Data Seeding\n");
fwrite(STDOUT, "--------------------------------------------------\n\n");

// 1. Seed Default Settings
$pdo->beginTransaction();
try {
$defaultSettings = [
    ['company_name', 'DGM Facility Services', 'general'],
    ['tagline', 'Quality Work. Every Time.', 'general'],
    ['support_email', 'dgmfacilityservices@gmail.com', 'contact'],
    ['contact_phone', '', 'contact'],
    ['business_address', '408B, Thirumalai Nagar 1st Main Rd, Airport Colony, Hasthinapuram, Chennai - 600064, Tamil Nadu, India.', 'contact'],
    ['business_hours', 'Monday – Saturday: 8:00 AM – 7:00 PM', 'contact'],
];

$settingStmt = $pdo->prepare(
    'INSERT INTO `cms_settings` (`setting_key`, `setting_value`, `category`)
     VALUES (:k, :v, :c)
     ON DUPLICATE KEY UPDATE `setting_key` = VALUES(`setting_key`)'
);

foreach ($defaultSettings as [$k, $v, $c]) {
    $settingStmt->execute([':k' => $k, ':v' => $v, ':c' => $c]);
}
fwrite(STDOUT, "[OK] Seeded default CMS settings successfully.\n");

// 2. Seed Default Design Tokens
$defaultTokens = [
    ['primary_color', '#102D55', 'color'],
    ['secondary_color', '#2563EB', 'color'],
    ['accent_color', '#F2C34B', 'color'],
    ['bg_light', '#F8FAFC', 'color'],
    ['text_color', '#0F172A', 'color'],
    ['heading_color', '#102D55', 'color'],
    ['font_family_base', "'Nunito', system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif", 'typography'],
    ['border_radius_base', '8px', 'layout'],
];

$tokenStmt = $pdo->prepare(
    'INSERT INTO `cms_design_tokens` (`token_key`, `token_value`, `category`)
     VALUES (:k, :v, :c)
     ON DUPLICATE KEY UPDATE `token_key` = VALUES(`token_key`)'
);

foreach ($defaultTokens as [$k, $v, $c]) {
    $tokenStmt->execute([':k' => $k, ':v' => $v, ':c' => $c]);
}
fwrite(STDOUT, "[OK] Seeded default design tokens successfully.\n");

// 3. Seed the 20 Existing Public Pages
$existingPages = [
    ['DGM Facility Services — Professional Property Maintenance', 'index', 'default', 1, 1],
    ['About Us — DGM Facility Services', 'about', 'default', 1, 6],
    ['Our Services — DGM Facility Services', 'services', 'default', 1, 2],
    ['Contact Us — DGM Facility Services', 'contact', 'default', 1, 7],
    ['Annual Maintenance Contracts — DGM Facility Services', 'maintenance-contracts', 'default', 1, 5],
    ['DGM Facility Services Gallery', 'gallery', 'default', 0, 0],
    ['Professional Electrical Services — DGM Facility Services', 'electrical-services', 'service', 0, 0],
    ['Expert Plumbing & Pipework Services — DGM Facility Services', 'plumbing-services', 'service', 0, 0],
    ['AC Maintenance & Repair Services — DGM Facility Services', 'ac-services', 'service', 0, 0],
    ['Professional Deep Cleaning Services — DGM Facility Services', 'deep-cleaning', 'service', 0, 0],
    ['Safe Pest Control Services — DGM Facility Services', 'pest-control-services', 'service', 0, 0],
    ['Professional Painting & Wall Care — DGM Facility Services', 'painting-services', 'service', 0, 0],
    ['Expert Carpentry & Woodwork Services — DGM Facility Services', 'carpentry-services', 'service', 0, 0],
    ['Structural Repair & Restoration Services — DGM Facility Services', 'structural-repairs', 'service', 0, 0],
    ['Professional Waterproofing Solutions — DGM Facility Services', 'waterproofing-services', 'service', 0, 0],
    ['Residential Property Maintenance — DGM Facility Services', 'residential', 'default', 1, 3],
    ['Commercial Facility Management — DGM Facility Services', 'commercial', 'default', 1, 4],
    ['Privacy Policy — DGM Facility Services', 'privacy-policy', 'legal', 0, 0],
    ['Terms & Conditions — DGM Facility Services', 'terms', 'legal', 0, 0],
    ['Page Not Found — DGM Facility Services', '404', 'error', 0, 0],
];

$pageStmt = $pdo->prepare(
    'INSERT INTO `cms_pages` (`title`, `slug`, `template`, `nav_visible`, `nav_order`, `status`, `seo_title`, `seo_description`)
     VALUES (:title, :slug, :template, :nav_visible, :nav_order, :status, :seo_title, :seo_desc)
     ON DUPLICATE KEY UPDATE `slug` = VALUES(`slug`)'
);

foreach ($existingPages as [$title, $slug, $template, $navVisible, $navOrder]) {
    $pageStmt->execute([
        ':title' => $title,
        ':slug' => $slug,
        ':template' => $template,
        ':nav_visible' => $navVisible,
        ':nav_order' => $navOrder,
        ':status' => 'published',
        ':seo_title' => $title,
        ':seo_desc' => $title . ' — Residential and commercial property maintenance services in Chennai by DGM Facility Services.',
    ]);
}
fwrite(STDOUT, "[OK] Seeded the 20 existing public pages successfully.\n");
fwrite(STDOUT, "\nCMS database initialization and seeding completed successfully.\n");
$pdo->commit();
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, "[ERROR] CMS seeding failed; all seed writes were rolled back.\n");
    exit(1);
}
exit(0);
