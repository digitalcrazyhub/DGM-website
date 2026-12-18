import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const PROJECT_ROOT = path.resolve(__dirname, '../..');
const PUBLIC_DIR = path.join(PROJECT_ROOT, 'dist');
const TERMS_HTML_PATH = path.join(PUBLIC_DIR, 'terms.html');
const TERMS_CSS_PATH = path.join(PUBLIC_DIR, 'assets', 'css', 'pages', 'terms.css');

const APPROVED_NINE_SERVICES = [
  { name: 'Electrical Services', href: 'electrical-services.html' },
  { name: 'Plumbing Services', href: 'plumbing-services.html' },
  { name: 'AC Services', href: 'ac-services.html' },
  { name: 'Deep Cleaning', href: 'deep-cleaning.html' },
  { name: 'Pest Control Services', href: 'pest-control-services.html' },
  { name: 'Painting Services', href: 'painting-services.html' },
  { name: 'Carpentry Services', href: 'carpentry-services.html' },
  { name: 'Structural Repairs', href: 'structural-repairs.html' },
  { name: 'Waterproofing Services', href: 'waterproofing-services.html' },
];

/**
 * Helper resilient against concurrent `buildProject()` writes inside sibling `build.test.mjs`.
 */
function readCompiledTermsHtml() {
  for (let attempt = 0; attempt < 15; attempt += 1) {
    if (fs.existsSync(TERMS_HTML_PATH)) {
      const content = fs.readFileSync(TERMS_HTML_PATH, 'utf8');
      if (content.includes('</html>')) return content;
    }
    Atomics.wait(new Int32Array(new SharedArrayBuffer(4)), 0, 0, 20);
  }
  return fs.readFileSync(TERMS_HTML_PATH, 'utf8');
}

function extractJsonLdBlocks(html) {
  const blocks = [];
  const re = /<script type="application\/ld\+json">([\s\S]*?)<\/script>/g;
  let m;
  while ((m = re.exec(html)) !== null) {
    blocks.push(JSON.parse(m[1]));
  }
  return blocks;
}

test('terms.html has exact SEO metadata, single H1, 2-level breadcrumb, inactive top nav, and valid structured data', () => {
  const html = readCompiledTermsHtml();

  assert.match(html, /<title>Terms &amp; Conditions \| DGM Facility Services<\/title>/);
  assert.match(html, /<link rel="canonical" href="https:\/\/dgmfacilityservices\.com\/terms\.html">/);
  assert.match(html, /<meta name="robots" content="index, follow">/);
  assert.match(html, /<meta property="og:title" content="Terms &amp; Conditions \| DGM Facility Services">/);
  assert.match(html, /<meta property="og:url" content="https:\/\/dgmfacilityservices\.com\/terms\.html">/);
  assert.match(html, /<meta name="twitter:card" content="summary_large_image">/);

  // Single H1 and 2-level Breadcrumb
  const h1Matches = html.match(/<h1\b[^>]*>[\s\S]*?<\/h1>/g) || [];
  assert.equal(h1Matches.length, 1, 'Terms & Conditions must have exactly one <h1>');
  assert.match(h1Matches[0], />\s*Terms &amp; Conditions\s*</);
  assert.match(html, /<span class="c-breadcrumb__current" aria-current="page">Terms &amp; Conditions<\/span>/);

  // Top nav items remain inactive
  const headerNavSlice = html.match(/<nav class="c-nav-desktop"[\s\S]*?<\/nav>/)?.[0] || '';
  assert.doesNotMatch(headerNavSlice, /aria-current="page"/);

  // JSON-LD: WebPage + BreadcrumbList, zero unconfirmed schema claims
  const schemas = extractJsonLdBlocks(html);
  assert.equal(schemas.length, 2, 'Expected WebPage and BreadcrumbList JSON-LD scripts');

  const webPage = schemas.find((s) => s['@type'] === 'WebPage');
  assert.ok(webPage, 'Expected WebPage schema');
  assert.equal(webPage.url, 'https://dgmfacilityservices.com/terms.html');
  assert.equal(webPage.datePublished, '2026-12-11');
  assert.equal(webPage.dateModified, '2026-12-11');
  assert.equal(webPage.about?.name, 'DGM Facility Services');
  assert.equal(webPage.about?.email, 'dgmfacilityservices@gmail.com');
  assert.equal(webPage.about?.address?.postalCode, '600064');
  assert.equal(webPage.about?.telephone, undefined);
  assert.equal(webPage.about?.openingHoursSpecification, undefined);

  const breadcrumb = schemas.find((s) => s['@type'] === 'BreadcrumbList');
  assert.ok(breadcrumb, 'Expected BreadcrumbList schema');
  assert.equal(breadcrumb.itemListElement.length, 2);
  assert.equal(breadcrumb.itemListElement[0].name, 'Home');
  assert.equal(breadcrumb.itemListElement[1].name, 'Terms & Conditions');
});

test('terms.html contains all 12 required sections, Last Updated date, TOC navigation, exact 9 services, and verified contact info', () => {
  const html = readCompiledTermsHtml();

  const requiredIds = [
    'introduction',
    'about-dgm',
    'website-and-service-info',
    'enquiries-and-bookings',
    'estimates-and-pricing',
    'customer-responsibilities',
    'execution-and-conditions',
    'payments-cancellations-contracts',
    'ip-and-external-links',
    'disclaimers-and-governing-terms',
    'contact-and-footer',
  ];
  for (const id of requiredIds) {
    assert.match(html, new RegExp(`<section[^>]*id="${id}"`), `Missing section #${id}`);
  }
  assert.match(html, /<footer id="footer-container" class="site-footer"><\/footer>/, 'Missing global footer placeholder');

  // Accessible Table of Contents links
  assert.match(html, /aria-label="Terms and Conditions Contents"/);
  for (const id of requiredIds) {
    assert.match(html, new RegExp(`href="#${id}"`), `Missing TOC anchor #${id}`);
  }

  // Exact 9 approved services listed in Section 3 catalogue
  const servicesListSlice =
    html.match(/aria-label="Nine Approved Maintenance Services"[\s\S]*?<\/ul>/)?.[0] || '';
  const serviceItemCount = (servicesListSlice.match(/<li class="c-terms-service-item">/g) || []).length;
  assert.equal(serviceItemCount, 9, 'Section 3 must display strictly the 9 approved services');
  for (const svc of APPROVED_NINE_SERVICES) {
    assert.ok(servicesListSlice.includes(svc.name), `Missing approved service: ${svc.name}`);
    assert.ok(servicesListSlice.includes(`href="${svc.href}"`), `Missing service link: ${svc.href}`);
  }

  // Visible Last Updated date & verified DGM NAP details
  assert.match(html, /Last Updated:.*11 December 2026/);
  assert.ok(html.includes('DGM Facility Services'));
  assert.ok(html.includes('Doorstep General Maintenance'));
  assert.ok(html.includes('Quality Work. Every Time.'));
  assert.ok(html.includes('408B, Thirumalai Nagar 1st Main Rd, Airport Colony, Hasthinapuram, Chennai-600064, Tamil Nadu, India.'));
  assert.ok(html.includes('dgmfacilityservices@gmail.com'));
  assert.ok(html.includes('https://dgmfacilityservices.com'));
});

test('terms.html accurately discloses draft status, enquiry boundaries, structural limits, and zero fabricated legal/commercial terms', () => {
  const html = readCompiledTermsHtml();

  // Honest draft, frontend-only enquiry, estimate, structural, and confirmation disclosures
  assert.match(html, /data-api-connected="false"/);
  assert.match(html, /does\s*<strong>not<\/strong>\s*create a confirmed appointment/i);
  assert.match(html, /not an automatically accepted work order/i);
  assert.match(html, /separately communicated and confirmed by DGM/i);
  assert.match(html, /qualified structural engineer/i);
  assert.match(html, /Commercial Terms Requiring Formal Management Confirmation/i);
  assert.match(html, /subject to formal legal review/i);

  // Forbidden unverified commercial, legal, or credential claims
  assert.doesNotMatch(html, /₹|\bRs\.?\s*\d/i);
  assert.doesNotMatch(html, /\b(100% refund|non-refundable|late fee|penalty interest)\b/i);
  assert.doesNotMatch(html, /\b(1 year warranty|12-month warranty|lifetime guarantee|money-back)\b/i);
  assert.doesNotMatch(html, /\b(CIN|LLPIN|GSTIN\s*:?\s*[0-9A-Z]{5,})\b/);
  assert.doesNotMatch(html, /exclusive jurisdiction of the courts/i);
  assert.doesNotMatch(html, /binding arbitration under/i);
  assert.doesNotMatch(html, /24\/7 emergency/i);
  assert.doesNotMatch(html, /Managed by Certified Professionals/i);
});

test('terms.html & CSS enforce asset discipline, zero tracking, zero PHP, zero inline styles, and leave 404/backend uncreated', () => {
  const html = readCompiledTermsHtml();
  const css = fs.readFileSync(TERMS_CSS_PATH, 'utf8');

  assert.equal(fs.existsSync(TERMS_CSS_PATH), true);
  assert.match(html, /<link rel="stylesheet" href="assets\/css\/pages\/terms\.css">/);
  assert.match(html, /<script type="module" src="assets\/js\/main\.js"><\/script>/);
  assert.match(css, /@media\s*\(prefers-reduced-motion:\s*reduce\)/);

  // Clean HTML without PHP, inline styles, or unconfirmed links
  assert.doesNotMatch(html, /<\?php/i);
  assert.doesNotMatch(html, /\sstyle="/i);
  assert.doesNotMatch(html, /href="tel:/i);
  assert.doesNotMatch(html, /wa\.me/i);
  assert.doesNotMatch(html, /googletagmanager|gtag|fbevents|google-analytics|<iframe/i);

  // Private source data remains outside the generated public output and is denied if the project root is served.
  const migrationFiles = fs
    .readdirSync(path.join(PROJECT_ROOT, 'backend', 'database', 'migrations'))
    .filter((n) => n !== '.gitkeep');
  assert.equal(migrationFiles.every((n) => /^\d{3}_[a-z0-9_]+\.sql$/.test(n)), true);
  assert.equal(fs.existsSync(path.join(PROJECT_ROOT, 'backend', 'app', 'Controllers', 'AdminUserController.php')), false);
  const sourceHtaccess = fs.readFileSync(path.join(PROJECT_ROOT, '.htaccess'), 'utf8');
  assert.match(sourceHtaccess, /RewriteRule \^\(\?:backend\|database\|docs\|scripts\|skills\|tests\)/);
  assert.equal(fs.existsSync(path.join(PUBLIC_DIR, 'database')), false);
  assert.equal(fs.existsSync(path.join(PUBLIC_DIR, 'api', 'index.php')), true);
});
