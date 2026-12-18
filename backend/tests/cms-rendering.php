<?php declare(strict_types=1);

use App\Config\AppConfig;
use App\Config\DatabaseConfig;
use App\Controllers\CmsDesignSettingsController;
use App\Middleware\SecurityHeadersMiddleware;
use App\Repositories\CmsMediaRepository;
use App\Repositories\CmsNavigationRepository;
use App\Repositories\CmsPageRepository;
use App\Repositories\CmsSectionRepository;
use App\Repositories\CmsSettingsRepository;
use App\Services\CmsDesignSettingsService;
use App\Services\CmsInnerBannerService;
use App\Services\CmsPublishingPreviewService;
use App\Utils\Request;

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'bootstrap' . DIRECTORY_SEPARATOR . 'autoload.php';

$checks = 0;
$assert = static function (bool $condition, string $message) use (&$checks): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
    $checks++;
};
$contains = static function (string $haystack, string $needle, string $message) use ($assert): void {
    $assert(str_contains($haystack, $needle), $message);
};

$database = new DatabaseConfig('127.0.0.1', 3306, '', '', '', 'utf8mb4');
$storage = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'cms-preview';
$publisher = new CmsPublishingPreviewService(
    new CmsPageRepository($database),
    new CmsSectionRepository($database),
    new CmsNavigationRepository($database),
    new CmsMediaRepository($database),
    new CmsSettingsRepository($database),
    $storage,
);

$pageHtml = $publisher->renderSnapshotPage(
    [
        'slug' => 'about',
        'title' => 'About Us',
        'seo_title' => 'About DGM Facility Services | Chennai Maintenance Team',
        'seo_description' => 'A Chennai-based partnership focused on property maintenance.',
        'canonical_url' => 'https://dgmfacilityservices.com/about.html',
    ],
    [
        [
            'section_type' => 'inner_banner',
            'content_json' => [
                'title' => 'About Us',
                'description' => 'A Chennai-based partnership focused on property maintenance.',
                'breadcrumb_label' => 'About Us',
                'image_path' => '/assets/images/about/dgm-about-hero-property-1600w.webp',
                'alt_text' => 'Exterior courtyard view of a modern Chennai apartment property',
                'focal_position' => 'center',
            ],
        ],
        [
            'section_type' => 'contact_cta',
            'content_json' => [
                'title' => 'Discuss a Property Maintenance Requirement',
                'description' => 'Contact DGM Facility Services.',
                'button_url' => '/contact.html',
                'button_label' => 'Go to Contact Page',
            ],
        ],
    ],
);
$contains($pageHtml, '<!DOCTYPE html>', 'CMS pages are complete standalone HTML documents.');
$contains($pageHtml, '<title>About DGM Facility Services | Chennai Maintenance Team | DGM Facility Services</title>', 'CMS page title is escaped and complete.');
$contains($pageHtml, 'canonical" href="https://dgmfacilityservices.com/about.html', 'CMS canonical metadata is preserved.');
$contains($pageHtml, 'family=Nunito:wght@400;500;600;700;800;900', 'CMS documents reuse the shared Nunito head partial.');
$contains($pageHtml, 'id="nav-services-dropdown"', 'CMS documents reuse the full shared Services navigation.');
$contains($pageHtml, '<footer class="c-footer"', 'CMS documents reuse the shared footer.');
$contains($pageHtml, 'data-inner-banner', 'CMS inner banners use the shared PHP banner renderer.');
$contains($pageHtml, 'class="c-cta-band"', 'CMS contact CTAs use the shared HTML partial.');

$defaultSettings = [
    ['setting_key' => 'inner_banner_default_image_path', 'setting_value' => '/assets/images/about/dgm-about-hero-property-1600w.webp'],
    ['setting_key' => 'inner_banner_overlay_strength', 'setting_value' => 'strong'],
    ['setting_key' => 'inner_banner_height', 'setting_value' => 'tall'],
    ['setting_key' => 'inner_banner_alignment', 'setting_value' => 'center'],
];
$futurePage = $publisher->renderSnapshotPage(
    [
        'slug' => 'annual-facility-audit',
        'title' => 'Annual Facility Audit',
        'seo_title' => 'Annual Facility Audit',
        'seo_description' => 'Comprehensive yearly building review across Chennai properties.',
    ],
    [['section_type' => 'text_block', 'content_json' => ['heading' => 'Overview', 'content' => 'Detailed property audit.']]],
    $defaultSettings,
);
$contains($futurePage, 'c-inner-banner--height-tall', 'New inner pages inherit the configured banner height.');
$contains($futurePage, 'c-inner-banner--align-center', 'New inner pages inherit the configured banner alignment.');
$contains($futurePage, 'c-inner-banner--overlay-strong', 'New inner pages inherit the configured banner overlay.');
$contains($futurePage, '<h1 id="annual-facility-audit-banner-heading" class="c-inner-banner__title">Annual Facility Audit</h1>', 'Inherited banner uses the page title.');
$contains($futurePage, 'aria-current="page">Annual Facility Audit</span>', 'Inherited banner renders the active breadcrumb.');
$assert(!str_contains($futurePage, ' style='), 'CMS output does not introduce inline styles.');

$homePage = $publisher->renderSnapshotPage(
    ['slug' => 'index', 'title' => 'Home', 'seo_title' => 'Home'],
    [['section_type' => 'hero_carousel', 'content_json' => ['slides' => [['image_path' => '/assets/images/hero/herobanner1.png']]]]],
    $defaultSettings,
);
$assert(!str_contains($homePage, 'class="c-inner-banner'), 'The homepage never receives an inner banner.');
$contains($homePage, 'aria-roledescription="carousel"', 'CMS hero carousel output retains its accessible controls.');

$componentHtml = $publisher->renderSnapshotPage(
    ['slug' => 'cms-components', 'title' => 'Component Coverage', 'seo_title' => 'Component Coverage'],
    [
        ['section_type' => 'hero', 'content_json' => ['heading' => '<script>unsafe</script>', 'subheading' => 'Safe copy', 'cta_text' => 'Contact', 'cta_url' => '/contact.html']],
        ['section_type' => 'services_grid', 'content_json' => ['title' => 'Services', 'subtitle' => 'Nine categories']],
        ['section_type' => 'features_list', 'content_json' => ['title' => 'Features', 'items' => [['title' => 'Inspected', 'description' => 'Scope checked.']]]],
        ['section_type' => 'text_block', 'content_json' => ['heading' => 'Text', 'content' => '<script>alert(1)</script>']],
        ['section_type' => 'faq_accordion', 'content_json' => ['title' => 'FAQs', 'faqs' => [['question' => 'What areas?', 'answer' => 'Chennai.']]]],
        ['section_type' => 'feature_list', 'content_json' => ['title' => 'Alias', 'items' => ['One']]],
    ],
);
$contains($componentHtml, 'c-hero--cms', 'Hero component rendering is preserved.');
$contains($componentHtml, '&lt;script&gt;unsafe&lt;/script&gt;', 'Hero text is escaped.');
$contains($componentHtml, 'c-services-overview', 'Services grid rendering is preserved.');
$assert(!str_contains($componentHtml, 'c-catalog-card__desc'), 'Services grid does not render catalogue descriptions.');
$assert(!str_contains($componentHtml, 'c-catalog-card__scope'), 'Services grid does not render catalogue scope lists.');
$contains($componentHtml, 'c-features-list', 'Feature list rendering and its alias are preserved.');
$contains($componentHtml, 'c-text-block', 'Text block rendering is preserved.');
$contains($componentHtml, '&lt;script&gt;alert(1)&lt;/script&gt;', 'Rich text is escaped before HTML output.');
$contains($componentHtml, 'c-faq__heading', 'FAQ accordion rendering is preserved.');

$customNavigation = $publisher->renderSnapshotPage(
    ['slug' => 'electrical-services', 'title' => 'Electrical Services', 'seo_title' => 'Electrical Services'],
    [],
    [],
    [],
    [[
        'slug' => 'header',
        'items' => [
            ['label' => 'Home', 'url' => '/index.html'],
            ['label' => 'Services', 'url' => '/services.html'],
            ['label' => 'Contact', 'url' => '/contact.html'],
        ],
    ]],
);
$contains($customNavigation, 'id="nav-services-dropdown"', 'CMS custom navigation keeps the Services mega-menu.');
$contains($customNavigation, 'id="mobile-services-sublist"', 'CMS custom navigation keeps the mobile Services submenu.');
$contains($customNavigation, 'data-nav="electrical-services" aria-current="page"', 'CMS navigation marks the current service page.');

$assert(CmsInnerBannerService::isSafeUrl('mailto:dgmfacilityservices@gmail.com?subject=Contact'), 'Safe mailto links remain supported.');
$assert(!CmsInnerBannerService::isSafeUrl('javascript:alert(1)'), 'Unsafe JavaScript links are rejected.');

$suffix = bin2hex(random_bytes(5));
$previewSlug = 'php-render-test-' . $suffix;
$snapshotPath = $storage . DIRECTORY_SEPARATOR . 'php-render-test-' . $suffix . '.json';
$previewPagePath = $storage . DIRECTORY_SEPARATOR . $previewSlug . '.html';
$manifestPath = $storage . DIRECTORY_SEPARATOR . 'build-manifest.json';
$previousManifest = is_file($manifestPath) ? file_get_contents($manifestPath) : false;
$snapshot = [
    'pages' => [
        [
            'slug' => $previewSlug,
            'title' => 'Private Preview Fixture',
            'seo_title' => 'Private Preview Fixture',
            'seo_description' => 'Generated only in private storage.',
            'status' => 'published',
            'seo_errors' => [],
            'sections' => [['section_type' => 'text_block', 'content_json' => ['content' => 'Private preview content.']]],
        ],
        ['slug' => 'draft-' . $suffix, 'title' => 'Draft', 'status' => 'draft', 'seo_errors' => []],
        ['slug' => 'invalid-' . $suffix, 'title' => 'Invalid', 'status' => 'published', 'seo_errors' => ['SEO title is missing.']],
    ],
    'settings' => [],
    'media' => [],
    'navigation_menus' => [],
    'footer_columns' => [],
    'design_tokens' => [],
];
try {
    if (file_put_contents($snapshotPath, json_encode($snapshot, JSON_THROW_ON_ERROR), LOCK_EX) === false) {
        throw new RuntimeException('Could not create CMS rendering fixture.');
    }
    $previewResult = $publisher->generatePreviewFromSnapshot($snapshotPath);
    $assert($previewResult['generated_pages'] === [$previewSlug], 'The PHP publisher generates only valid published pages.');
    $assert(count($previewResult['skipped_pages']) === 2, 'Draft and invalid SEO pages are skipped.');
    $assert(is_file($previewPagePath), 'Generated HTML remains under private CMS preview storage.');
    $previewHtml = (string) file_get_contents($previewPagePath);
    $contains($previewHtml, 'Private preview content.', 'Private JSON snapshot content is rendered to standalone HTML.');
    $assert(realpath($previewResult['manifest_path']) === realpath($manifestPath), 'The CMS build manifest remains in private storage.');
    $outsideSnapshotBlocked = false;
    try {
        $publisher->generatePreviewFromSnapshot(__FILE__);
    } catch (RuntimeException $error) {
        $outsideSnapshotBlocked = str_contains($error->getMessage(), 'snapshots must be read from');
    }
    $assert($outsideSnapshotBlocked, 'The PHP publisher refuses snapshots outside private storage.');
} finally {
    if (is_file($snapshotPath)) {
        unlink($snapshotPath);
    }
    if (is_file($previewPagePath)) {
        unlink($previewPagePath);
    }
    if ($previousManifest === false) {
        if (is_file($manifestPath)) {
            unlink($manifestPath);
        }
    } else {
        file_put_contents($manifestPath, $previousManifest, LOCK_EX);
    }
}

$blocked = false;
try {
    new CmsPublishingPreviewService(
        new CmsPageRepository($database),
        new CmsSectionRepository($database),
        new CmsNavigationRepository($database),
        new CmsMediaRepository($database),
        new CmsSettingsRepository($database),
        dirname($storage) . DIRECTORY_SEPARATOR . 'logs',
    );
} catch (RuntimeException $error) {
    $blocked = str_contains($error->getMessage(), 'backend/storage/cms-preview');
}
$assert($blocked, 'CMS previews refuse output paths outside private backend/storage/cms-preview.');

// DEF-006 Verification: Page-specific CSS cascade, zero unrelated CSS, and CSP-safe design tokens
$pos = static fn (string $haystack, string $needle): int => strpos($haystack, $needle) === false ? -1 : (int) strpos($haystack, $needle);

$aboutTokensHtml = $publisher->renderSnapshotPage(
    [
        'slug' => 'about',
        'title' => 'About Us',
        'seo_title' => 'About DGM Facility Services',
        'seo_description' => 'Property maintenance across Chennai.',
        'canonical_url' => 'https://dgmfacilityservices.com/about.html',
    ],
    [
        ['section_type' => 'text_block', 'content_json' => ['heading' => 'Who We Are', 'content' => 'In-house technicians.']],
    ],
    [],
    [],
    [],
    [],
    [
        ['token_key' => 'primary_color', 'token_value' => '#102D55'],
        ['token_key' => 'secondary_color', 'token_value' => '#2563EB'],
        ['token_key' => 'font_family_base', 'token_value' => "'Nunito', system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif"],
        ['token_key' => 'border_radius_base', 'token_value' => '8px'],
        ['token_key' => 'accent_color', 'token_value' => 'expression(alert(1))'],
    ]
);
$contains($aboutTokensHtml, 'href="/favicon.ico"', 'Preview retains favicon link.');
$assert(substr_count($aboutTokensHtml, 'rel="icon"') === 1, 'Preview emits exactly one favicon link.');
$contains($aboutTokensHtml, 'href="/assets/css/pages/about.css"', 'About preview loads about.css.');
$assert(!str_contains($aboutTokensHtml, '/assets/css/pages/home.css'), 'About preview does not load unrelated home.css.');
$assert(!str_contains($aboutTokensHtml, '/assets/css/pages/electrical-services.css'), 'About preview does not load unrelated service CSS.');
$contains($aboutTokensHtml, 'id="cms-design-tokens" href="/api/v1/admin/cms/design-tokens.php?format=css"', 'Valid design tokens link external CSP-compliant stylesheet.');
$assert(!preg_match('/<style\b/i', $aboutTokensHtml), 'Preview HTML emits zero inline <style> blocks.');
$assert(
    $pos($aboutTokensHtml, '/assets/css/root.css') < $pos($aboutTokensHtml, '/assets/css/global.css')
    && $pos($aboutTokensHtml, '/assets/css/global.css') < $pos($aboutTokensHtml, '/assets/css/components.css')
    && $pos($aboutTokensHtml, '/assets/css/components.css') < $pos($aboutTokensHtml, '/assets/css/pages/about.css')
    && $pos($aboutTokensHtml, '/assets/css/pages/about.css') < $pos($aboutTokensHtml, 'id="cms-design-tokens"'),
    'Stylesheets load in exact cascade order: root -> global -> components -> page CSS -> design tokens.'
);

$electricalHtml = $publisher->renderSnapshotPage(
    ['slug' => 'electrical-services', 'title' => 'Electrical Services', 'seo_title' => 'Electrical Services'],
    [['section_type' => 'text_block', 'content_json' => ['heading' => 'Electrical', 'content' => 'Safe electrical upkeep.']]],
);
$contains($electricalHtml, 'href="/assets/css/pages/electrical-services.css"', 'Electrical service preview loads electrical-services.css.');
$assert(!str_contains($electricalHtml, '/assets/css/pages/home.css'), 'Electrical service preview does not load unrelated home.css.');
$assert(!str_contains($electricalHtml, '/assets/css/pages/about.css'), 'Electrical service preview does not load unrelated about.css.');
$assert(
    $pos($electricalHtml, '/assets/css/components.css') < $pos($electricalHtml, '/assets/css/pages/electrical-services.css'),
    'Service preview loads electrical-services.css after components.css.'
);

$error404Html = $publisher->renderSnapshotPage(
    ['slug' => '404', 'title' => 'Not Found', 'seo_title' => 'Page Not Found'],
    [],
);
$contains($error404Html, 'href="/assets/css/pages/404.css"', '404 preview loads 404.css.');
$contains($error404Html, 'content="noindex, nofollow"', '404 preview preserves noindex directive.');
$assert(!str_contains($error404Html, '/assets/css/pages/home.css'), '404 preview does not load unrelated home.css.');

$contains($homePage, 'href="/assets/css/pages/home.css"', 'Homepage preview loads home.css.');
$assert(substr_count($homePage, '/assets/css/pages/home.css') === 1, 'Homepage preview links home.css only once.');
$assert(!str_contains($homePage, '/assets/css/pages/about.css'), 'Homepage preview omits unrelated inner CSS.');
$assert(!str_contains($futurePage, '/assets/css/pages/'), 'Custom page without dedicated CSS or carousel omits unrelated page CSS.');

$unsafeOnlyHtml = $publisher->renderSnapshotPage(
    ['slug' => 'about', 'title' => 'About', 'seo_title' => 'About'],
    [],
    [],
    [],
    [],
    [],
    [
        ['token_key' => 'primary_color', 'token_value' => 'red; background:url(javascript:alert(1))'],
        ['token_key' => 'font_family_base', 'token_value' => "'Nunito'); @import 'https://evil.example/a.css'"],
        ['token_key' => 'border_radius_base', 'token_value' => '8px; } body { display:none'],
        ['token_key' => 'unknown_key', 'token_value' => '#102D55'],
    ]
);
$assert(!str_contains($unsafeOnlyHtml, 'id="cms-design-tokens"'), 'Unsafe-only tokens do not attach dynamic override stylesheet.');
$assert(!preg_match('/<style\b/i', $unsafeOnlyHtml), 'Unsafe tokens never produce inline style blocks.');

// Verify all 17 existing public pages resolve dynamically to their exact page CSS without hardcoding
$expectedCssBySlug = [
    'index' => '/assets/css/pages/home.css',
    'about' => '/assets/css/pages/about.css',
    'services' => '/assets/css/pages/services.css',
    'contact' => '/assets/css/pages/contact.css',
    'gallery' => '/assets/css/pages/gallery.css',
    'electrical-services' => '/assets/css/pages/electrical-services.css',
    'plumbing-services' => '/assets/css/pages/plumbing-services.css',
    'ac-services' => '/assets/css/pages/ac-services.css',
    'deep-cleaning' => '/assets/css/pages/deep-cleaning.css',
    'pest-control-services' => '/assets/css/pages/pest-control-services.css',
    'painting-services' => '/assets/css/pages/painting-services.css',
    'carpentry-services' => '/assets/css/pages/carpentry-services.css',
    'structural-repairs' => '/assets/css/pages/structural-repairs.css',
    'waterproofing-services' => '/assets/css/pages/waterproofing-services.css',
    'privacy-policy' => '/assets/css/pages/privacy-policy.css',
    'terms' => '/assets/css/pages/terms.css',
    '404' => '/assets/css/pages/404.css',
];
foreach ($expectedCssBySlug as $slug => $expectedCss) {
    $slugStr = (string) $slug;
    $resolved = $publisher->resolvePageStylesheetHrefs($slugStr, $slugStr === 'index');
    $assert($resolved === [$expectedCss], "Slug '{$slugStr}' resolves dynamically to {$expectedCss}.");
}
$assert($publisher->resolvePageStylesheetHrefs('../etc/passwd', false) === [], 'Traversal slug resolves to empty stylesheet list.');

// Verify CmsDesignSettingsService validation & CSS serialization + Controller format=css response
$renderedCss = CmsDesignSettingsService::renderDesignTokenCss([
    'primary_color' => '#102D55',
    'secondary_color' => '#2563EB',
    'border_radius_base' => '12px',
    'font_family_base' => "'Nunito', system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif",
    'accent_color' => 'expression(alert(1))',
    'text_color' => '#0F172A; } body{display:none',
]);
$contains($renderedCss, '--primary-color: #102D55;', 'Valid primary_color renders cleanly into :root CSS.');
$contains($renderedCss, '--font-family-base: \'Nunito\', system-ui, -apple-system, \'Segoe UI\', Roboto, sans-serif;', 'Approved Nunito font stack passes validation.');
$assert(!str_contains($renderedCss, 'expression(') && !str_contains($renderedCss, 'display:none'), 'Unsafe CSS token values are excluded from rendered stylesheet.');

$rejectedInvalidFont = false;
try {
    CmsDesignSettingsService::validateTokenValue('font_family_base', "'Nunito'; @import 'evil'");
} catch (InvalidArgumentException) {
    $rejectedInvalidFont = true;
}
$assert($rejectedInvalidFont, 'CmsDesignSettingsService rejects semicolon/@import font injection.');

// Verify Response::css + SecurityHeadersMiddleware header compliance & Controller validation
$secMiddleware = new SecurityHeadersMiddleware(new AppConfig('dgm', 'testing', false, 'http://localhost', 'Asia/Kolkata'));
$cssResponse = $secMiddleware->applySecurityHeaders(\App\Utils\Response::css($renderedCss));
$assert($cssResponse->statusCode() === 200, 'Design-tokens CSS response returns HTTP 200.');
$assert($cssResponse->header('Content-Type') === 'text/css; charset=utf-8', 'Design-tokens CSS response sets text/css charset.');
$assert($cssResponse->header('X-Content-Type-Options') === 'nosniff', 'Design-tokens CSS response enforces nosniff.');
$assert(str_contains((string) $cssResponse->header('Cache-Control'), 'no-store'), 'Design-tokens CSS response disables stale caching.');
$cssBody = (string) $cssResponse->rawBody();
$contains($cssBody, '--primary-color: #102D55;', 'CSS response emits validated primary_color token.');
$contains($cssBody, '--border-radius-base: 12px;', 'CSS response emits validated border_radius_base token.');
$assert(!str_contains($cssBody, 'display:none'), 'CSS response strips malformed/injected token values.');

$settingsRepo = new CmsSettingsRepository($database);
$designCtrl = new CmsDesignSettingsController($settingsRepo, new CmsDesignSettingsService($settingsRepo));
$badFormatRes = $designCtrl->getDesignTokens(new Request('GET', '/api/v1/admin/cms/design-tokens.php', [], ['format' => 'html'], '', '127.0.0.1'));
$assert($badFormatRes->statusCode() === 422, 'Unsupported design-tokens format parameter returns HTTP 422.');
$badPatchRes = $designCtrl->updateDesignTokens(new Request('PATCH', '/api/v1/admin/cms/design-tokens.php', ['content-type' => 'application/json'], [], '{"tokens":{"border_radius_base":"10px;color:red"}}', '127.0.0.1'));
$assert($badPatchRes->statusCode() === 422, 'Invalid design token PATCH returns HTTP 422.');

// DEF-009 Verification: Approved 4-column footer + max 2 dynamic columns + ordering + empty fallback
$sharedPartials = new \App\Services\SharedPartialRenderer();
$assert(\App\Services\SharedPartialRenderer::MAX_FOOTER_DYNAMIC_COLUMNS === 2, 'SharedPartialRenderer defines 2 dynamic footer column slots.');
$emptyHeaderHtml = $sharedPartials->renderHeader('about');
$contains($emptyHeaderHtml, '<header class="c-header"', 'Shared header renders from its document body.');
$assert(!str_contains($emptyHeaderHtml, '<!doctype html>') && !str_contains($emptyHeaderHtml, '<body'), 'Shared header wrapper is excluded from CMS page output.');
$emptyFooterHtml = $sharedPartials->renderFooter([], []);
$contains($emptyFooterHtml, '<!-- Column 2: Quick Links -->', 'Empty footer preserves fallback Company column.');
$contains($emptyFooterHtml, '<!-- Column 3: Final Approved 9 Services -->', 'Empty footer preserves fallback Our 9 Services column.');
$assert(!str_contains($emptyFooterHtml, '<!doctype html>') && !str_contains($emptyFooterHtml, '<body'), 'Shared footer wrapper is excluded from CMS page output.');

$twoColFooterHtml = $publisher->renderSnapshotPage(
    ['slug' => 'about', 'title' => 'About', 'seo_title' => 'About'],
    [],
    [],
    [],
    [],
    [
        ['title' => 'First Dynamic', 'links' => [['label' => 'Home', 'url' => '/index.html'], ['label' => 'Bad Link', 'url' => 'javascript:alert(1)']]],
        ['title' => 'Second Dynamic', 'links' => [['label' => 'Services', 'url' => '/services.html']]],
    ]
);
$contains($twoColFooterHtml, '<h2 class="c-footer__heading">First Dynamic</h2>', 'First dynamic footer column renders.');
$contains($twoColFooterHtml, '<h2 class="c-footer__heading">Second Dynamic</h2>', 'Second dynamic footer column renders.');
$contains($twoColFooterHtml, 'href="/services.html">Services</a>', 'Second column link remains attached to second column.');
$assert(!str_contains($twoColFooterHtml, 'javascript:alert(1)'), 'Unsafe footer link scheme is neutralized.');
$assert(
    $pos($twoColFooterHtml, 'First Dynamic') < $pos($twoColFooterHtml, 'Second Dynamic')
    && $pos($twoColFooterHtml, 'Second Dynamic') < $pos($twoColFooterHtml, 'Chennai Office'),
    'Dynamic footer columns render in order between Brand Identity and Chennai Office.'
);

printf("CMS PHP rendering checks passed: %d assertions.\n", $checks);
