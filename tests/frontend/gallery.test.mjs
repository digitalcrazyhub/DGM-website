import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

import {
  APPROVED_GALLERY_CATEGORIES,
  FACILITY_SERVICE_CATEGORY,
  FACILITY_SERVICE_GALLERY_IMAGES,
  FACILITY_SERVICE_IMAGE_DIR,
  formatFacilityImageTitle,
  resolveCategoryFilter,
  getNextLightboxIndex,
} from '../../assets/js/pages/gallery.js';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const PROJECT_ROOT = path.resolve(__dirname, '../..');
const PUBLIC_DIR = path.join(PROJECT_ROOT, 'dist');
const GALLERY_HTML_PATH = path.join(PUBLIC_DIR, 'gallery.html');
const GALLERY_CSS_PATH = path.join(PUBLIC_DIR, 'assets', 'css', 'pages', 'gallery.css');
const GALLERY_JS_PATH = path.join(PUBLIC_DIR, 'assets', 'js', 'pages', 'gallery.js');

const APPROVED_NINE_SERVICES = [
  { name: 'Electrical Services', href: 'electrical-services.html', slug: 'electrical-services' },
  { name: 'Plumbing Services', href: 'plumbing-services.html', slug: 'plumbing-services' },
  { name: 'AC Services', href: 'ac-services.html', slug: 'ac-services' },
  { name: 'Deep Cleaning', href: 'deep-cleaning.html', slug: 'deep-cleaning' },
  { name: 'Pest Control Services', href: 'pest-control-services.html', slug: 'pest-control-services' },
  { name: 'Painting Services', href: 'painting-services.html', slug: 'painting-services' },
  { name: 'Carpentry Services', href: 'carpentry-services.html', slug: 'carpentry-services' },
  { name: 'Structural Repairs', href: 'structural-repairs.html', slug: 'structural-repairs' },
  { name: 'Waterproofing Services', href: 'waterproofing-services.html', slug: 'waterproofing-services' },
];

function extractJsonLdBlocks(html) {
  const matches = [...html.matchAll(/<script type="application\/ld\+json">([\s\S]*?)<\/script>/g)];
  return matches.map((m) => JSON.parse(m[1]));
}

test('gallery.js pure filter & lightbox index helpers obey exact 9-service allowlist and wrap cleanly', () => {
  assert.equal(APPROVED_GALLERY_CATEGORIES.length, 9);
  assert.deepEqual(
    APPROVED_GALLERY_CATEGORIES.map((c) => c.slug),
    APPROVED_NINE_SERVICES.map((s) => s.slug)
  );
  assert.deepEqual(
    APPROVED_GALLERY_CATEGORIES.map((c) => c.label),
    APPROVED_NINE_SERVICES.map((s) => s.name)
  );

  assert.equal(resolveCategoryFilter('all'), 'all');
  assert.equal(resolveCategoryFilter('ELECTRICAL-SERVICES'), 'electrical-services');
  assert.equal(resolveCategoryFilter('waterproofing-services'), 'waterproofing-services');
  assert.equal(resolveCategoryFilter('interior-design'), 'all');
  assert.equal(resolveCategoryFilter('renovation'), 'all');
  assert.equal(resolveCategoryFilter(''), 'all');
  assert.equal(resolveCategoryFilter(null), 'all');

  assert.equal(getNextLightboxIndex(0, 1, 25), 1);
  assert.equal(getNextLightboxIndex(24, 1, 25), 0);
  assert.equal(getNextLightboxIndex(0, -1, 25), 24);
  assert.equal(getNextLightboxIndex(5, -1, 25), 4);
  assert.equal(getNextLightboxIndex(0, 1, 0), -1);
});

test('compiled public/gallery.html satisfies SEO, canonical, single H1, active nav, and compliant JSON-LD', () => {
  assert.equal(fs.existsSync(GALLERY_HTML_PATH), true, 'Expected compiled public/gallery.html');
  assert.equal(fs.existsSync(GALLERY_CSS_PATH), true, 'Expected dist/assets/css/pages/gallery.css');
  assert.equal(fs.existsSync(GALLERY_JS_PATH), true, 'Expected dist/assets/js/pages/gallery.js');

  const html = fs.readFileSync(GALLERY_HTML_PATH, 'utf8');

  // Unique SEO metadata
  assert.match(html, /<title>DGM Facility Services Gallery Chennai \| Illustrative Visuals<\/title>/);
  assert.match(html, /<link rel="canonical" href="https:\/\/dgmfacilityservices\.com\/gallery\.html">/);
  assert.match(html, /<meta name="robots" content="index, follow">/);
  assert.match(html, /<meta property="og:url" content="https:\/\/dgmfacilityservices\.com\/gallery\.html">/);
  assert.match(html, /<meta name="twitter:card" content="summary_large_image">/);

  // Page CSS and JS loaded after globals
  assert.ok(html.includes('href="assets/css/pages/gallery.css"'));
  assert.ok(html.includes('src="assets/js/pages/gallery.js"'));

  // Exactly one H1 with required text
  const h1Matches = [...html.matchAll(/<h1[^>]*>([\s\S]*?)<\/h1>/g)];
  assert.equal(h1Matches.length, 1, 'Expected exactly one <h1> on gallery.html');
  assert.equal(h1Matches[0][1].trim(), 'DGM Facility Services Gallery');

  // Active navigation on Gallery, NOT on Services dropdown trigger
  assert.match(html, /<header id="navbar-container" class="site-header"><\/header>/);

  // 2-level breadcrumb Home -> Gallery
  assert.match(html, /aria-label="Breadcrumb"/);
  assert.match(html, /aria-current="page">Gallery<\/span>/);

  // JSON-LD blocks: WebPage + BreadcrumbList ONLY (zero Review, AggregateRating, Event, Project, Offer, Product)
  const schemas = extractJsonLdBlocks(html);
  assert.equal(schemas.length, 2, 'Expected exactly 2 JSON-LD blocks (WebPage + BreadcrumbList)');

  const webPage = schemas.find((s) => s['@type'] === 'WebPage');
  assert.ok(webPage, 'Missing WebPage JSON-LD');
  assert.equal(webPage.url, 'https://dgmfacilityservices.com/gallery.html');
  assert.equal(webPage.mainEntity.numberOfItems, 9);
  assert.equal(webPage.mainEntity.itemListElement.length, 9);

  for (let i = 0; i < APPROVED_NINE_SERVICES.length; i++) {
    assert.equal(webPage.mainEntity.itemListElement[i].name, APPROVED_NINE_SERVICES[i].name);
    assert.equal(
      webPage.mainEntity.itemListElement[i].url,
      `https://dgmfacilityservices.com/${APPROVED_NINE_SERVICES[i].href.replace(/^\//, '')}`
    );
  }

  const breadcrumb = schemas.find((s) => s['@type'] === 'BreadcrumbList');
  assert.ok(breadcrumb, 'Missing BreadcrumbList JSON-LD');
  assert.equal(breadcrumb.itemListElement.length, 2);
  assert.equal(breadcrumb.itemListElement[1].name, 'Gallery');

  const rawSchemaStr = JSON.stringify(schemas);
  assert.doesNotMatch(
    rawSchemaStr,
    /"@type"\s*:\s*"(Review|AggregateRating|Event|Project|Product|Offer|PriceSpecification)"/i,
    'Must not include Review, AggregateRating, Event, Project, Product, or Offer schema'
  );
});

test('public/gallery.html includes all 12 required sections, exact 9 service categories, and accessible filter + lightbox markup', () => {
  const html = fs.readFileSync(GALLERY_HTML_PATH, 'utf8');
  const mainMatch = html.match(/<main[^>]*>([\s\S]*?)<\/main>/);
  assert.ok(mainMatch, 'Expected <main> landmark');
  const mainHtml = mainMatch[1];

  // Section 2 prominent visible authenticity notice
  assert.ok(
    mainHtml.includes(
      'Illustrative service visuals are shown for reference. They are not photographs of completed DGM projects.'
    ),
    'Missing required visible Section 2 authenticity notice'
  );

  // Section 3 exact filter buttons: All + 9 approved service categories (10 total)
  const filterMatches = [...mainHtml.matchAll(/class="c-gal-filter-btn[^"]*"[^>]*data-gallery-filter="([^"]+)"[^>]*>([\s\S]*?)<\/button>/g)];
  assert.equal(filterMatches.length, 10, 'Expected exactly 10 filter buttons (All + 9 approved services)');
  assert.equal(filterMatches[0][1], 'all');
  for (let i = 0; i < APPROVED_NINE_SERVICES.length; i++) {
    assert.equal(filterMatches[i + 1][1], APPROVED_NINE_SERVICES[i].slug);
    assert.equal(filterMatches[i + 1][2].trim(), APPROVED_NINE_SERVICES[i].name);
  }

  // Sections 4–9: all 9 exact service sections/subsections + links to all 9 service detail pages
  for (const svc of APPROVED_NINE_SERVICES) {
    assert.ok(
      mainHtml.includes(`id="gallery-${svc.slug}"`),
      `Missing gallery section/subsection id for ${svc.name}`
    );
    assert.ok(
      mainHtml.includes(`href="${svc.href.replace(/^\//, '')}"`),
      `Missing direct service link ${svc.href} inside main gallery`
    );
  }

  // Section 10: Residential & Commercial context links use existing routes.
  assert.ok(mainHtml.includes('id="gallery-property-contexts"'));
  assert.match(mainHtml, /href="services\.html">[\s\S]*?Explore Residential Maintenance/);
  assert.match(mainHtml, /href="services\.html">[\s\S]*?Explore Commercial Maintenance/);

  // Section 11: Conversion CTA band linking /contact.html and /services.html
  assert.ok(mainHtml.includes('id="cta-band-heading"'));
  assert.ok(mainHtml.includes('href="contact.html"'));
  assert.ok(mainHtml.includes('href="services.html"'));

  // Accessible lightbox modal markup
  assert.ok(html.includes('id="gallery-lightbox"'));
  assert.match(html, /role="dialog"[\s\S]*aria-modal="true"/);
  assert.ok(html.includes('data-lightbox-close'));
  assert.ok(html.includes('data-lightbox-prev'));
  assert.ok(html.includes('data-lightbox-next'));
});

test('all gallery visuals are unique, identified as illustrative, properly optimized on disk, and eager only on hero', () => {
  const html = fs.readFileSync(GALLERY_HTML_PATH, 'utf8');
  const mainHtml = html.match(/<main[^>]*>([\s\S]*?)<\/main>/)[1];

  // Single Common Inner Page Banner eager + fetchpriority="high"
  const eagerImgs = [...mainHtml.matchAll(/loading="eager"/g)];
  assert.equal(eagerImgs.length, 1, 'Only the Common Inner Page Banner image should use loading="eager"');
  assert.match(mainHtml, /class="c-inner-banner__bg[^"]*"[\s\S]*?fetchpriority="high"/);

  // Each image has an illustrative source marker, accessible label, and alt text.
  const cards = [...mainHtml.matchAll(/<article class="c-gal-card"[^>]*>([\s\S]*?)<\/article>/g)];
  assert.equal(cards.length, 25, 'Expected 25 gallery cards (21 across 9 services + 4 property contexts)');
  for (const card of cards) {
    assert.match(card[0], /data-gallery-source="illustrative"/);
    assert.match(card[1], /aria-label="Enlarge illustrative visual:/);
    assert.match(card[1], /(?:data-alt|alt)="Illustrative/);
  }

  // Check zero repeated images across main content
  const mainImgSrcs = [...mainHtml.matchAll(/<img[^>]*\ssrc="([^"]+)"/g)].map((m) => m[1]);
  assert.equal(mainImgSrcs.length, 26, 'Expected 26 images inside <main> (1 inner banner + 25 gallery cards)');
  const uniqueSrcs = new Set(mainImgSrcs);
  assert.equal(uniqueSrcs.size, 26, 'Gallery must NOT repeat the same image across cards');

  // Verify every referenced /assets/images/gallery/* file exists on disk and stays within budgets
  const assetRefs = new Set([
    ...[...html.matchAll(/src="(assets\/images\/gallery\/[^"]+)"/g)].map((m) => m[1]),
    ...[...html.matchAll(/data-full-src="(assets\/images\/gallery\/[^"]+)"/g)].map((m) => m[1]),
    ...[...html.matchAll(/(assets\/images\/gallery\/[^\s",]+\.(?:webp|jpg))/g)].map((m) => m[1]),
  ]);
  assert.ok(assetRefs.size >= 75, `Expected full responsive gallery asset set (found ${assetRefs.size})`);

  for (const relUrl of assetRefs) {
    const absPath = path.join(PUBLIC_DIR, relUrl.replace(/^\//, ''));
    assert.equal(fs.existsSync(absPath), true, `Missing gallery asset on disk: ${relUrl}`);
    const kb = fs.statSync(absPath).size / 1024;
    if (relUrl.endsWith('-480w.webp')) {
      assert.ok(kb <= 60, `Expected 480w thumb <= 60 KB, got ${kb.toFixed(1)} KB for ${relUrl}`);
    } else if (relUrl.endsWith('-960w.webp')) {
      assert.ok(kb <= 120, `Expected 960w lightbox <= 120 KB, got ${kb.toFixed(1)} KB for ${relUrl}`);
    } else if (relUrl.endsWith('-1600w.webp')) {
      assert.ok(kb <= 140, `Expected 1600w hero <= 140 KB, got ${kb.toFixed(1)} KB for ${relUrl}`);
    }
  }
});

test('public/gallery.html enforces strict authenticity, safety boundaries, zero fabricated claims, and zero inline styles', () => {
  const html = fs.readFileSync(GALLERY_HTML_PATH, 'utf8');
  const mainHtml = html.match(/<main[^>]*>([\s\S]*?)<\/main>/)[1];

  // Technical & markup hygiene
  assert.doesNotMatch(html, /<\?php/i, 'Frontend HTML must never contain PHP tags');
  assert.doesNotMatch(html, /\sstyle="/i, 'Must not contain inline style attributes');
  assert.doesNotMatch(html, /\son(click|load|submit|change|mouseover)=/i, 'Must not contain inline JS handlers');
  assert.doesNotMatch(html, /href="tel:/i, 'Unconfirmed phone links must remain inactive');
  assert.doesNotMatch(html, /wa\.me/i, 'Unconfirmed WhatsApp links must remain inactive');
  assert.doesNotMatch(html, /Managed by Certified Professionals/i, 'Embargoed phrase must not appear');

  // Strict authenticity prohibitions: no fake testimonials, before/after, completed-project stats, ratings, awards, or extra service categories
  assert.doesNotMatch(
    mainHtml,
    /(before[\s-]+and[\s-]+after|completed\s+projects|projects\s+completed|client\s+testimonial|customer\s+review|5[\s-]star|100%\s+satisfaction|award[\s-]winning|iso\s+9001|interior\s+design|renovation\s+services|civil\s+engineering)/i,
    'Gallery must not contain fabricated before/after comparisons, project stats, testimonials, awards, or unapproved service categories'
  );

  // Safety boundary presence in Section 9
  assert.match(mainHtml, /qualified structural engineer/i);
  assert.match(mainHtml, /never be assumed harmless/i);
  assert.match(mainHtml, /do not imply guaranteed or permanent leak outcomes/i);
});

test('Facility Service gallery category uses exact folder images via JS data without hardcoding cards in HTML', () => {
  const html = fs.readFileSync(GALLERY_HTML_PATH, 'utf8');
  assert.equal(FACILITY_SERVICE_CATEGORY, 'facility-service');
  assert.equal(FACILITY_SERVICE_IMAGE_DIR, 'assets/images/facility service/');

  const diskDir = path.join(PUBLIC_DIR, 'assets', 'images', 'facility service');
  const diskFiles = fs.readdirSync(diskDir).filter((name) => /\.(webp|jpe?g|png|avif)$/i.test(name)).sort();
  assert.deepEqual(
    FACILITY_SERVICE_GALLERY_IMAGES.map((entry) => entry.filename).sort(),
    diskFiles,
    'FACILITY_SERVICE_GALLERY_IMAGES must match exact files in assets/images/facility service/'
  );

  const uniqueNames = new Set(FACILITY_SERVICE_GALLERY_IMAGES.map((entry) => entry.filename));
  assert.equal(uniqueNames.size, FACILITY_SERVICE_GALLERY_IMAGES.length, 'No duplicate Facility Service entries');

  for (const entry of FACILITY_SERVICE_GALLERY_IMAGES) {
    assert.equal(entry.category, 'facility-service');
    const full = path.join(diskDir, entry.filename);
    assert.equal(fs.existsSync(full), true, `Missing image on disk: ${entry.filename}`);
    assert.ok(fs.statSync(full).size > 0, `Empty image on disk: ${entry.filename}`);
    assert.ok(entry.width > 0 && entry.height > 0);
  }

  assert.equal(formatFacilityImageTitle('Team meeting.webp'), 'Team Meeting');
  assert.equal(formatFacilityImageTitle('Lobby Sky Cleaning in Progress.webp'), 'Lobby Sky Cleaning in Progress');
  assert.equal(formatFacilityImageTitle('STP and WTP Plant Room Cleaning.webp'), 'STP and WTP Plant Room Cleaning');
  assert.equal(formatFacilityImageTitle('site_work18-573x630.webp'), 'Site Work18 573x630');

  assert.match(html, /data-gallery2-filter="facility-service"[\s\S]*?>\s*<span class="gallery2-filter-name">Facility Service<\/span>\s*<span class="gallery2-filter-count">19<\/span>/);
  assert.doesNotMatch(html, /assets\/images\/facility(?:%20|\s)service\//i, 'Facility Service cards must be rendered from JS data, not hardcoded into gallery.html');
});
