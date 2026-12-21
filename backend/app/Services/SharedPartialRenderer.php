<?php declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/**
 * Renders authoritative HTML components from `components/*.html`
 * using the same directive/placeholder contract as `scripts/build.mjs`.
 */
final class SharedPartialRenderer
{
    public const MAX_FOOTER_DYNAMIC_COLUMNS = 2;

    private const DEFAULT_BANNER_IMAGE_PATH = '/assets/images/about/dgm-about-hero-property-1600w.webp';
    private const DEFAULT_BANNER_ALT_TEXT = 'DGM Facility Services organized property maintenance in Chennai';
    /** @var list<string> */
    private const ALLOWED_OVERLAY_STRENGTHS = ['light', 'medium', 'strong'];
    /** @var list<string> */
    private const ALLOWED_HEIGHTS = ['compact', 'default', 'tall'];
    /** @var list<string> */
    private const ALLOWED_ALIGNMENTS = ['left', 'center'];
    /** @var list<string> */
    private const ALLOWED_FOCAL_POSITIONS = ['center', 'top', 'bottom', 'left', 'right'];

    /** @var list<string> */
    private const SERVICE_SLUGS = [
        'services',
        'electrical-services',
        'plumbing-services',
        'ac-services',
        'deep-cleaning',
        'pest-control-services',
        'painting-services',
        'carpentry-services',
        'structural-repairs',
        'waterproofing-services',
    ];

    private readonly string $templatesDir;

    public function __construct(?string $templatesDir = null)
    {
        $this->templatesDir = rtrim(
            $templatesDir ?? (dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'components'),
            DIRECTORY_SEPARATOR
        );
    }

    /**
     * @param array<string, string> $vars
     */
    public function renderPartial(string $relPath, array $vars = []): string
    {
        $raw = $this->readPartial($relPath);
        $conditioned = $this->applyConditionalBlocks($raw, $vars);
        return $this->interpolateVariables($conditioned, $vars, $relPath);
    }

    /**
     * @param array<string, string> $settingsMap
     * @param list<array<string, mixed>> $navigationMenus
     * @param list<array<string, mixed>> $serviceCatalogue
     * @param list<string> $excludedPaths
     */
    public function renderHeader(
        string $activeSlug,
        array $settingsMap = [],
        array $navigationMenus = [],
        array $serviceCatalogue = [],
        array $excludedPaths = []
    ): string {
        $headerHtml = $this->readPartial('header.html');

        $supportEmail = trim((string) ($settingsMap['support_email'] ?? 'dgmfacilityservices@gmail.com'));
        if ($supportEmail !== '' && $supportEmail !== 'dgmfacilityservices@gmail.com') {
            $safeEmail = htmlspecialchars($supportEmail, ENT_QUOTES, 'UTF-8');
            $headerHtml = str_replace('dgmfacilityservices@gmail.com', $safeEmail, $headerHtml);
        }

        $headerHtml = $this->syncHeaderServiceLists($headerHtml, $serviceCatalogue, $excludedPaths);

        $headerItems = $this->extractHeaderMenuItems($navigationMenus, $excludedPaths);
        $normalizedActive = $this->normalizeActiveNavSlug($activeSlug);

        if (!empty($headerItems)) {
            $desktopServicesLi = $this->extractServicesDropdownLi($headerHtml);
            $mobileServicesLi = $this->extractMobileServicesSublistLi($headerHtml);

            $desktopLinks = [];
            $mobileLinks = [];

            foreach ($headerItems as $item) {
                $rawLabel = (string) ($item['label'] ?? '');
                $rawUrl = (string) ($item['url'] ?? '/');
                $safeUrl = self::isSafeUrl($rawUrl)
                    ? htmlspecialchars($rawUrl, ENT_QUOTES, 'UTF-8')
                    : '#';
                $labelLower = strtolower(trim($rawLabel));
                $urlClean = trim($rawUrl, '/');
                $navSlug = $this->urlToNavSlug($rawUrl);
                $isServicesItem = ($labelLower === 'services' || $urlClean === 'services.html');

                if ($isServicesItem && $desktopServicesLi !== null && $mobileServicesLi !== null) {
                    $desktopLinks[] = $desktopServicesLi;
                    $mobileLinks[] = $mobileServicesLi;
                    continue;
                }

                $safeLabel = htmlspecialchars($rawLabel, ENT_QUOTES, 'UTF-8');
                $targetAttr = !empty($item['target_blank']) ? ' target="_blank" rel="noopener noreferrer"' : '';
                $isCurrent = $this->isNavItemActive($navSlug, $normalizedActive);
                $currentAttr = $isCurrent ? ' aria-current="page"' : '';

                $desktopLinks[] = "        <li class=\"c-nav-desktop__item\">\n          <a class=\"c-nav-desktop__link\" href=\"{$safeUrl}\" data-nav=\"{$navSlug}\"{$currentAttr}{$targetAttr}>{$safeLabel}</a>\n        </li>";
                $mobileLinks[] = "      <li>\n        <a class=\"c-nav-mobile__link\" href=\"{$safeUrl}\" data-nav=\"{$navSlug}\"{$currentAttr}{$targetAttr}>{$safeLabel}</a>\n      </li>";
            }

            $desktopListHtml = "<ul class=\"c-nav-desktop__list\">\n" . implode("\n", $desktopLinks) . "\n      </ul>";
            $mobileListHtml = "<ul class=\"c-nav-mobile__list\">\n" . implode("\n", $mobileLinks) . "\n    </ul>";

            $headerHtml = preg_replace(
                '/<ul class="c-nav-desktop__list">[\s\S]*?<\/ul>\s*<\/nav>/i',
                $desktopListHtml . "\n    </nav>",
                $headerHtml,
                1
            ) ?? $headerHtml;

            $headerHtml = preg_replace(
                '/<ul class="c-nav-mobile__list">[\s\S]*?<\/ul>\s*<\/nav>/i',
                $mobileListHtml . "\n  </nav>",
                $headerHtml,
                1
            ) ?? $headerHtml;
        }

        return $this->applyActiveNav($headerHtml, $normalizedActive);
    }

    /**
     * @param array<string, string> $settingsMap
     * @param list<array<string, mixed>> $footerColumns
     * @param list<array<string, mixed>> $serviceCatalogue
     * @param list<string> $excludedPaths
     */
    public function renderFooter(
        array $settingsMap = [],
        array $footerColumns = [],
        array $serviceCatalogue = [],
        array $excludedPaths = []
    ): string {
        $footerHtml = $this->readPartial('footer.html');

        $companyName = trim((string) ($settingsMap['company_name'] ?? 'DGM Facility Services'));
        if ($companyName !== 'DGM Facility Services') {
            $companyName = 'DGM Facility Services';
        }
        $footerHtml = str_replace('DGM Facility Services', htmlspecialchars($companyName, ENT_QUOTES, 'UTF-8'), $footerHtml);

        $rawTagline = trim((string) ($settingsMap['tagline'] ?? 'Quality Work. Every Time.'));
        if ($rawTagline === '' || stripos($rawTagline, 'Certified Professionals') !== false) {
            $rawTagline = 'Quality Work. Every Time.';
        }
        if ($rawTagline !== 'Quality Work. Every Time.') {
            $safeTagline = htmlspecialchars($rawTagline, ENT_QUOTES, 'UTF-8');
            $footerHtml = str_replace(
                '<p class="c-footer__tagline">Quality Work. Every Time.</p>',
                "<p class=\"c-footer__tagline\">{$safeTagline}</p>",
                $footerHtml
            );
        }

        $address = trim((string) ($settingsMap['business_address'] ?? ''));
        if ($address !== '') {
            $safeAddress = htmlspecialchars($address, ENT_QUOTES, 'UTF-8');
            $footerHtml = preg_replace(
                '/<address>[\s\S]*?<\/address>/',
                "<address>\n              {$safeAddress}\n            </address>",
                $footerHtml,
                1
            ) ?? $footerHtml;
        }

        $supportEmail = trim((string) ($settingsMap['support_email'] ?? 'dgmfacilityservices@gmail.com'));
        if ($supportEmail !== '' && $supportEmail !== 'dgmfacilityservices@gmail.com') {
            $safeEmail = htmlspecialchars($supportEmail, ENT_QUOTES, 'UTF-8');
            $footerHtml = str_replace('dgmfacilityservices@gmail.com', $safeEmail, $footerHtml);
        }

        $contactPhone = trim((string) ($settingsMap['contact_phone'] ?? ''));
        $businessHours = trim((string) ($settingsMap['business_hours'] ?? ''));
        $extraContactRows = '';
        if ($contactPhone !== '') {
            $safePhone = htmlspecialchars($contactPhone, ENT_QUOTES, 'UTF-8');
            $extraContactRows .= "\n          <div class=\"c-footer__contact-row\"><span class=\"c-footer__contact-icon\" aria-hidden=\"true\">T</span><span>{$safePhone}</span></div>";
        }
        if ($businessHours !== '') {
            $safeHours = htmlspecialchars($businessHours, ENT_QUOTES, 'UTF-8');
            $extraContactRows .= "\n          <div class=\"c-footer__contact-row\"><span class=\"c-footer__contact-icon\" aria-hidden=\"true\">H</span><span>{$safeHours}</span></div>";
        }
        if ($extraContactRows !== '') {
            $footerHtml = preg_replace(
                '/(          <div class="c-footer__contact-row">\s*<svg class="c-icon c-icon--sm c-footer__contact-icon"[^>]*>[\s\S]*?<\/svg>\s*<a class="c-footer__link"[^>]*>[\s\S]*?<\/a>\s*<\/div>)/',
                '$1' . $extraContactRows,
                $footerHtml,
                1
            ) ?? $footerHtml;
        }

        $footerHtml = $this->syncFooterServiceList($footerHtml, $serviceCatalogue, $excludedPaths);

        if (!empty($footerColumns)) {
            $columnsHtmlParts = [];
            foreach (array_slice($footerColumns, 0, self::MAX_FOOTER_DYNAMIC_COLUMNS) as $column) {
                $colTitle = htmlspecialchars((string) ($column['title'] ?? 'Links'), ENT_QUOTES, 'UTF-8');
                $linksHtml = '';
                foreach (($column['links'] ?? []) as $link) {
                    $rawUrl = (string) ($link['url'] ?? '/');
                    if ($this->isExcludedUrl($rawUrl, $excludedPaths)) {
                        continue;
                    }
                    $lLabel = htmlspecialchars((string) ($link['label'] ?? ''), ENT_QUOTES, 'UTF-8');
                    $lUrl = self::isSafeUrl($rawUrl)
                        ? htmlspecialchars($rawUrl, ENT_QUOTES, 'UTF-8')
                        : '#';
                    $linksHtml .= "          <li><a class=\"c-footer__link\" href=\"{$lUrl}\">{$lLabel}</a></li>\n";
                }
                $columnsHtmlParts[] = "      <div>\n        <h2 class=\"c-footer__heading\">{$colTitle}</h2>\n        <ul class=\"c-footer__list\">\n{$linksHtml}        </ul>\n      </div>";
            }

            $replacement = "<!-- Column 2: Dynamic CMS Footer Columns -->\n" . implode("\n", $columnsHtmlParts) . "\n\n      <!-- Column 4: Verified Chennai Office & Email -->";
            $footerHtml = preg_replace(
                '/<!-- Column 2: Quick Links -->[\s\S]*?<!-- Column 4: Verified Chennai Office & Email -->/',
                $replacement,
                $footerHtml,
                1
            ) ?? $footerHtml;
        }

        return $footerHtml;
    }

    /**
     * @param array<string, mixed> $banner
     */
    public function renderInnerBanner(array $banner): string
    {
        $headingId = htmlspecialchars((string) ($banner['heading_id'] ?? 'inner-banner-heading'), ENT_QUOTES, 'UTF-8');
        $height = in_array($banner['height'] ?? '', self::ALLOWED_HEIGHTS, true)
            ? (string) $banner['height']
            : 'default';
        $alignment = in_array($banner['alignment'] ?? '', self::ALLOWED_ALIGNMENTS, true)
            ? (string) $banner['alignment']
            : 'left';
        $overlay = in_array($banner['overlay_strength'] ?? '', self::ALLOWED_OVERLAY_STRENGTHS, true)
            ? (string) $banner['overlay_strength']
            : 'medium';
        $focalPos = in_array($banner['focal_position'] ?? '', self::ALLOWED_FOCAL_POSITIONS, true)
            ? (string) $banner['focal_position']
            : 'center';

        $imgSrc = self::isSafeUrl((string) ($banner['image_path'] ?? ''))
            ? htmlspecialchars((string) $banner['image_path'], ENT_QUOTES, 'UTF-8')
            : htmlspecialchars(self::DEFAULT_BANNER_IMAGE_PATH, ENT_QUOTES, 'UTF-8');
        $imgAlt = htmlspecialchars((string) ($banner['alt_text'] ?? self::DEFAULT_BANNER_ALT_TEXT), ENT_QUOTES, 'UTF-8');
        $title = htmlspecialchars((string) ($banner['title'] ?? ''), ENT_QUOTES, 'UTF-8');
        $desc = htmlspecialchars((string) ($banner['description'] ?? ''), ENT_QUOTES, 'UTF-8');
        $breadcrumbLabel = htmlspecialchars((string) ($banner['breadcrumb_label'] ?? $banner['title'] ?? ''), ENT_QUOTES, 'UTF-8');

        $parentLabel = trim((string) ($banner['parent_label'] ?? ''));
        $parentUrl = trim((string) ($banner['parent_url'] ?? ''));
        $hasParent = $parentLabel !== '' && $parentUrl !== '' && self::isSafeUrl($parentUrl);

        $partialPath = $hasParent ? 'inner-banner-service.html' : 'inner-banner.html';
        $html = $this->renderPartial($partialPath, [
            'bannerHeadingId' => $headingId,
            'bgPos' => $focalPos,
            'bgImage' => $imgSrc,
            'bgAlt' => $imgAlt,
            'breadcrumbLabel' => $breadcrumbLabel,
            'bannerTitle' => $title,
            'bannerDesc' => $desc,
        ]);

        if ($height !== 'default') {
            $html = str_replace('c-inner-banner--height-default', 'c-inner-banner--height-' . $height, $html);
        }
        if ($alignment !== 'left') {
            $html = str_replace('c-inner-banner--align-left', 'c-inner-banner--align-' . $alignment, $html);
        }
        if ($overlay !== 'medium') {
            $html = str_replace('c-inner-banner--overlay-medium', 'c-inner-banner--overlay-' . $overlay, $html);
        }
        if ($hasParent && ($parentLabel !== 'Services' || !in_array($parentUrl, ['/services.html', 'services.html'], true))) {
            $safeParentLabel = htmlspecialchars($parentLabel, ENT_QUOTES, 'UTF-8');
            $safeParentUrl = htmlspecialchars($parentUrl, ENT_QUOTES, 'UTF-8');
            $html = str_replace(
                [
                    '<a class="c-breadcrumb__link" href="/services.html">Services</a>',
                    '<a class="c-breadcrumb__link" href="services.html">Services</a>',
                ],
                "<a class=\"c-breadcrumb__link\" href=\"{$safeParentUrl}\">{$safeParentLabel}</a>",
                $html
            );
        }

        return $html;
    }

    /**
     * @param array<string, mixed> $content
     */
    public function renderGlobalCta(array $content): string
    {
        $ctaHeading = htmlspecialchars((string) ($content['title'] ?? $content['heading'] ?? 'Ready to discuss your maintenance requirements?'), ENT_QUOTES, 'UTF-8');
        $ctaText = htmlspecialchars((string) ($content['description'] ?? $content['body'] ?? ''), ENT_QUOTES, 'UTF-8');
        $primaryLabel = htmlspecialchars((string) ($content['button_label'] ?? $content['cta_text'] ?? 'Contact Us'), ENT_QUOTES, 'UTF-8');
        $rawUrl = (string) ($content['button_url'] ?? $content['cta_url'] ?? '/contact.html');
        $primaryHref = self::isSafeUrl($rawUrl) ? htmlspecialchars($rawUrl, ENT_QUOTES, 'UTF-8') : '/contact.html';
        $secondaryLabel = htmlspecialchars((string) ($content['secondary_label'] ?? ''), ENT_QUOTES, 'UTF-8');
        $rawSecUrl = (string) ($content['secondary_url'] ?? '');
        $secondaryHref = ($secondaryLabel !== '' && $rawSecUrl !== '' && self::isSafeUrl($rawSecUrl))
            ? htmlspecialchars($rawSecUrl, ENT_QUOTES, 'UTF-8')
            : '';

        return $this->renderPartial('global-cta.html', [
            'ctaHeading' => $ctaHeading,
            'ctaText' => $ctaText,
            'primaryHref' => $primaryHref,
            'primaryLabel' => $primaryLabel,
            'secondaryLabel' => $secondaryLabel,
            'secondaryHref' => $secondaryHref,
        ]);
    }

    public function readPartial(string $relPath): string
    {
        $normalized = ltrim(str_replace('\\', '/', trim($relPath)), '/');
        $fullPath = $this->templatesDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $normalized);
        $realRoot = realpath($this->templatesDir);
        $realTarget = realpath($fullPath);

        if ($realRoot === false || $realTarget === false || !str_starts_with($realTarget, $realRoot . DIRECTORY_SEPARATOR)) {
            throw new RuntimeException("Missing or disallowed shared partial '{$relPath}' in '{$this->templatesDir}'.");
        }

        $content = file_get_contents($realTarget);
        if ($content === false) {
            throw new RuntimeException("Failed to read shared partial '{$relPath}'.");
        }

        if (in_array($normalized, ['header.html', 'footer.html'], true)
            && preg_match('/<body\b[^>]*>([\s\S]*?)<\/body\s*>/i', $content, $matches) === 1) {
            return $matches[1];
        }

        return $content;
    }

    /**
     * @param array<string, string> $vars
     */
    private function applyConditionalBlocks(string $content, array $vars): string
    {
        $result = $content;
        do {
            $previous = $result;
            $result = preg_replace_callback(
                '/<!--\s*@if\s+([A-Za-z_][A-Za-z0-9_-]*)\s*-->\r?\n?([\s\S]*?)<!--\s*@endif\s*-->\r?\n?/',
                static function (array $matches) use ($vars): string {
                    $key = $matches[1];
                    $val = array_key_exists($key, $vars) ? trim((string) $vars[$key]) : '';
                    return $val !== '' ? $matches[2] : '';
                },
                $result
            ) ?? $result;
        } while ($result !== $previous);

        return $result;
    }

    /**
     * @param array<string, string> $vars
     */
    private function interpolateVariables(string $content, array $vars, string $sourceName): string
    {
        $missing = [];
        $replaced = preg_replace_callback(
            '/\{\{\s*([A-Za-z_][A-Za-z0-9_-]*)\s*\}\}/',
            static function (array $matches) use ($vars, &$missing): string {
                $key = $matches[1];
                if (array_key_exists($key, $vars)) {
                    return (string) $vars[$key];
                }
                $missing[] = $key;
                return $matches[0];
            },
            $content
        ) ?? $content;

        if (!empty($missing)) {
            throw new RuntimeException(
                'Unresolved placeholder(s) [' . implode(', ', array_unique($missing)) . "] in partial \"{$sourceName}\"."
            );
        }

        return $replaced;
    }

    private function applyActiveNav(string $html, string $activePage): string
    {
        if ($activePage === '') {
            return $html;
        }

        $escapedSlug = preg_quote($activePage, '/');
        $updated = preg_replace_callback(
            '/(<a\b[^>]*\bdata-nav="' . $escapedSlug . '"[^>]*)(>)/',
            static function (array $m): string {
                if (preg_match('/\baria-current=/', $m[1])) {
                    return $m[0];
                }
                return $m[1] . ' aria-current="page"' . $m[2];
            },
            $html
        ) ?? $html;

        if (in_array($activePage, self::SERVICE_SLUGS, true)) {
            $updated = preg_replace_callback(
                '/(<button\b[^>]*\bclass="([^"]*)"[^>]*\bdata-nav-group="services"[^>]*>)/',
                static function (array $m): string {
                    $classes = preg_split('/\s+/', $m[2]) ?: [];
                    if (in_array('is-active', $classes, true)) {
                        return $m[0];
                    }
                    return str_replace('class="' . $m[2] . '"', 'class="' . $m[2] . ' is-active"', $m[0]);
                },
                $updated
            ) ?? $updated;
        }

        return $updated;
    }

    /**
     * @param list<array<string, mixed>> $navigationMenus
     * @param list<string> $excludedPaths
     * @return list<array<string, mixed>>
     */
    private function extractHeaderMenuItems(array $navigationMenus, array $excludedPaths = []): array
    {
        foreach ($navigationMenus as $menu) {
            $menuSlug = strtolower((string) ($menu['slug'] ?? ''));
            if (in_array($menuSlug, ['header', 'primary', 'main'], true) && !empty($menu['items']) && is_array($menu['items'])) {
                return array_values(array_filter(
                    $menu['items'],
                    fn ($item): bool => is_array($item)
                        && (($item['is_active'] ?? true) !== false)
                        && (($item['parent_id'] ?? null) === null)
                        && !$this->isExcludedUrl((string) ($item['url'] ?? ''), $excludedPaths)
                ));
            }
        }
        return [];
    }

    /**
     * Synchronize the 9 approved services dropdown and mobile sublist with active ordered catalogue items
     * and filter excluded page paths without breaking approved fallback HTML when no catalogue is supplied.
     *
     * @param list<array<string, mixed>> $serviceCatalogue
     * @param list<string> $excludedPaths
     */
    private function syncHeaderServiceLists(string $headerHtml, array $serviceCatalogue, array $excludedPaths): string
    {
        $orderedActiveSlugs = $this->resolveOrderedActiveServiceSlugs($serviceCatalogue);
        if ($orderedActiveSlugs !== null) {
            $headerHtml = preg_replace_callback(
                '/(<ul class="c-dropdown__grid">)([\s\S]*?)(<\/ul>)/',
                fn (array $m): string => $m[1] . "\n" . $this->reorderAndFilterListItems($m[2], $orderedActiveSlugs, $excludedPaths) . "\n            " . $m[3],
                $headerHtml,
                1
            ) ?? $headerHtml;

            $headerHtml = preg_replace_callback(
                '/(<ul id="mobile-services-sublist"[^>]*>)([\s\S]*?)(<\/ul>)/',
                fn (array $m): string => $m[1] . "\n" . $this->reorderAndFilterListItems($m[2], $orderedActiveSlugs, $excludedPaths, true) . "\n        " . $m[3],
                $headerHtml,
                1
            ) ?? $headerHtml;
        }

        if ($excludedPaths !== []) {
            $headerHtml = preg_replace_callback(
                '/<li\b[^>]*>[\s\S]*?<\/li>/i',
                function (array $m) use ($excludedPaths): string {
                    if (preg_match('/data-dropdown|data-mobile-subtoggle/i', $m[0]) === 1) {
                        return $m[0];
                    }
                    if (preg_match('/<a\b[^>]*\bhref=("|\')([^"\']+)\1/i', $m[0], $hrefMatch) === 1
                        && $this->isExcludedUrl($hrefMatch[2], $excludedPaths)) {
                        return '';
                    }
                    return $m[0];
                },
                $headerHtml
            ) ?? $headerHtml;
        }

        return $headerHtml;
    }

    /**
     * @param list<array<string, mixed>> $serviceCatalogue
     * @param list<string> $excludedPaths
     */
    private function syncFooterServiceList(string $footerHtml, array $serviceCatalogue, array $excludedPaths): string
    {
        $orderedActiveSlugs = $this->resolveOrderedActiveServiceSlugs($serviceCatalogue);
        if ($orderedActiveSlugs !== null) {
            $footerHtml = preg_replace_callback(
                '/(<ul class="c-footer__list c-footer__list--services">)([\s\S]*?)(<\/ul>)/',
                fn (array $m): string => $m[1] . "\n" . $this->reorderAndFilterListItems($m[2], $orderedActiveSlugs, $excludedPaths) . "\n        " . $m[3],
                $footerHtml,
                1
            ) ?? $footerHtml;
        }

        if ($excludedPaths !== []) {
            $footerHtml = preg_replace_callback(
                '/<li>\s*<a class="c-footer__link" href=("|\')([^"\']+)\1[^>]*>[\s\S]*?<\/a>\s*<\/li>/i',
                fn (array $m): string => $this->isExcludedUrl($m[2], $excludedPaths) ? '' : $m[0],
                $footerHtml
            ) ?? $footerHtml;
        }

        return $footerHtml;
    }

    /**
     * @param list<array<string, mixed>> $serviceCatalogue
     * @return list<string>|null
     */
    private function resolveOrderedActiveServiceSlugs(array $serviceCatalogue): ?array
    {
        if ($serviceCatalogue === []) {
            return null;
        }
        $rows = $serviceCatalogue;
        usort(
            $rows,
            static fn (array $a, array $b): int => ((int) ($a['display_order'] ?? 0)) <=> ((int) ($b['display_order'] ?? 0))
        );
        $active = [];
        foreach ($rows as $row) {
            if (($row['is_active'] ?? true) === true || ($row['is_active'] ?? 0) === 1) {
                $slug = (string) ($row['slug'] ?? '');
                if ($slug !== '') {
                    $active[] = $slug;
                }
            }
        }
        return $active;
    }

    /**
     * @param list<string> $orderedActiveSlugs
     * @param list<string> $excludedPaths
     */
    private function reorderAndFilterListItems(
        string $listInnerHtml,
        array $orderedActiveSlugs,
        array $excludedPaths,
        bool $preserveOverviewFirst = false
    ): string {
        if (!preg_match_all('/<li>[\s\S]*?<\/li>/i', $listInnerHtml, $matches)) {
            return $listInnerHtml;
        }
        $overviewItem = null;
        $bySlug = [];
        foreach ($matches[0] as $li) {
            if (preg_match('/href=("|\')([^"\']+)\1/i', $li, $hm) !== 1) {
                continue;
            }
            $href = $hm[2];
            $slug = $this->urlToNavSlug($href);
            if ($preserveOverviewFirst && $slug === 'services') {
                if (!$this->isExcludedUrl($href, $excludedPaths)) {
                    $overviewItem = '          ' . trim($li);
                }
                continue;
            }
            if ($this->isExcludedUrl($href, $excludedPaths)) {
                continue;
            }
            $bySlug[$slug] = '          ' . trim($li);
        }

        $ordered = [];
        if ($overviewItem !== null) {
            $ordered[] = $overviewItem;
        }
        foreach ($orderedActiveSlugs as $slug) {
            if (isset($bySlug[$slug])) {
                $ordered[] = $bySlug[$slug];
            }
        }

        return implode("\n", $ordered);
    }

    /**
     * @param list<string> $excludedPaths
     */
    private function isExcludedUrl(string $rawUrl, array $excludedPaths): bool
    {
        if ($excludedPaths === []) {
            return false;
        }
        $trimmed = trim($rawUrl);
        if ($trimmed === '' || str_starts_with($trimmed, '#')) {
            return false;
        }
        $lower = strtolower($trimmed);
        if (str_starts_with($lower, 'mailto:') || str_starts_with($lower, 'tel:') || str_starts_with($lower, 'javascript:')) {
            return false;
        }
        $parts = @parse_url($trimmed);
        if (!is_array($parts)) {
            return false;
        }
        if (isset($parts['host'])) {
            $host = strtolower((string) $parts['host']);
            if (!in_array($host, ['dgmfacilityservices.com', 'www.dgmfacilityservices.com'], true)) {
                // Always preserve valid external URLs.
                return false;
            }
        } elseif (isset($parts['scheme'])) {
            return false;
        }

        $path = '/' . ltrim(strtolower((string) ($parts['path'] ?? '')), '/');
        $slug = preg_replace('/\.html$/', '', ltrim($path, '/')) ?? '';
        $normalized = $slug === '' || $slug === 'index' ? 'index' : $slug;

        return in_array($normalized, $excludedPaths, true) || in_array($path, $excludedPaths, true);
    }

    private function extractServicesDropdownLi(string $headerHtml): ?string
    {
        if (preg_match('/(<li class="c-nav-desktop__item" data-dropdown>[\s\S]*?<\/div>\s*<\/li>)/', $headerHtml, $m)) {
            return '        ' . ltrim($m[1]);
        }
        return null;
    }

    private function extractMobileServicesSublistLi(string $headerHtml): ?string
    {
        if (preg_match('/(<li>\s*<button[^>]*data-mobile-subtoggle[\s\S]*?<\/ul>\s*<\/li>)/', $headerHtml, $m)) {
            return '      ' . ltrim($m[1]);
        }
        return null;
    }

    private function normalizeActiveNavSlug(string $slug): string
    {
        $normalized = strtolower(trim($slug));
        if ($normalized === '') {
            return '';
        }
        if ($normalized === 'index' || $normalized === 'home') {
            return 'home';
        }
        return $normalized;
    }

    private function urlToNavSlug(string $url): string
    {
        $trimmed = trim(strtolower($url));
        if ($trimmed === '/' || $trimmed === '/index.html' || $trimmed === 'index.html') {
            return 'home';
        }
        $clean = preg_replace('/\.html$/', '', ltrim($trimmed, '/')) ?? '';
        $clean = preg_replace('/[^a-z0-9_-]/', '-', $clean) ?? '';
        return $clean !== '' ? $clean : 'page';
    }

    private function isNavItemActive(string $navSlug, string $activeSlug): bool
    {
        if ($navSlug === $activeSlug) {
            return true;
        }
        return ($navSlug === 'index' && $activeSlug === 'home') || ($navSlug === 'home' && $activeSlug === 'index');
    }

    private static function isSafeUrl(string $url): bool
    {
        $trimmed = trim($url);
        if (
            $trimmed === ''
            || preg_match('/[\x00-\x20\x7f"\'<>\\\\]/', $trimmed) === 1
            || str_starts_with($trimmed, '//')
        ) {
            return false;
        }
        $lower = strtolower($trimmed);
        if (str_starts_with($lower, 'javascript:') || str_starts_with($lower, 'data:') || str_starts_with($lower, 'vbscript:')) {
            return false;
        }
        if (str_starts_with($trimmed, '/') || str_starts_with($trimmed, '#')) {
            return true;
        }
        if (preg_match('/^mailto:/i', $trimmed) === 1) {
            $recipient = explode('?', substr($trimmed, 7), 2)[0];
            return preg_match('/^[^\s@<>]+@[^\s@<>.]+(?:\.[^\s@<>.]+)+$/', $recipient) === 1;
        }
        $parts = parse_url($trimmed);
        return is_array($parts)
            && in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true)
            && !empty($parts['host'])
            && !isset($parts['user'])
            && !isset($parts['pass']);
    }
}
