import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const PROJECT_ROOT = path.resolve(__dirname, '../..');
const PUBLIC_DIR = path.join(PROJECT_ROOT, 'dist');
const PRIVACY_HTML_PATH = path.join(PUBLIC_DIR, 'privacy-policy.html');
const PRIVACY_CSS_PATH = path.join(PUBLIC_DIR, 'assets', 'css', 'pages', 'privacy-policy.css');

/**
 * Helper resilient against concurrent `buildProject()` writes inside sibling `build.test.mjs`.
 */
function readCompiledPrivacyHtml() {
  for (let attempt = 0; attempt < 15; attempt += 1) {
    if (fs.existsSync(PRIVACY_HTML_PATH)) {
      const content = fs.readFileSync(PRIVACY_HTML_PATH, 'utf8');
      if (content.includes('</html>')) return content;
    }
    Atomics.wait(new Int32Array(new SharedArrayBuffer(4)), 0, 0, 20);
  }
  return fs.readFileSync(PRIVACY_HTML_PATH, 'utf8');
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

test('privacy-policy.html has exact SEO metadata, single H1, 2-level breadcrumb, no false nav highlight, and valid structured data', () => {
  const html = readCompiledPrivacyHtml();

  assert.match(html, /<title>Privacy Policy \| DGM Facility Services<\/title>/);
  assert.match(html, /<link rel="canonical" href="https:\/\/dgmfacilityservices\.com\/privacy-policy\.html">/);
  assert.match(html, /<meta name="robots" content="index, follow">/);
  assert.match(html, /<meta property="og:title" content="Privacy Policy \| DGM Facility Services">/);
  assert.match(html, /<meta property="og:url" content="https:\/\/dgmfacilityservices\.com\/privacy-policy\.html">/);
  assert.match(html, /<meta name="twitter:card" content="summary_large_image">/);

  // Single H1 and 2-level Breadcrumb
  const h1Matches = html.match(/<h1\b[^>]*>[\s\S]*?<\/h1>/g) || [];
  assert.equal(h1Matches.length, 1, 'Privacy Policy must have exactly one <h1>');
  assert.match(h1Matches[0], />\s*Privacy Policy\s*</);
  assert.match(html, /<span class="c-breadcrumb__current" aria-current="page">Privacy Policy<\/span>/);

  // Top nav items should remain inactive
  const headerNavSlice = html.match(/<nav class="c-nav-desktop"[\s\S]*?<\/nav>/)?.[0] || '';
  assert.doesNotMatch(headerNavSlice, /aria-current="page"/);

  // JSON-LD: WebPage + BreadcrumbList, zero unconfirmed schema claims
  const schemas = extractJsonLdBlocks(html);
  assert.equal(schemas.length, 2, 'Expected WebPage and BreadcrumbList JSON-LD scripts');

  const webPage = schemas.find((s) => s['@type'] === 'WebPage');
  assert.ok(webPage, 'Expected WebPage schema');
  assert.equal(webPage.url, 'https://dgmfacilityservices.com/privacy-policy.html');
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
  assert.equal(breadcrumb.itemListElement[1].name, 'Privacy Policy');
});

test('privacy-policy.html contains all required sections, visible Last Updated date, TOC navigation, and verified business details', () => {
  const html = readCompiledPrivacyHtml();

  const requiredIds = [
    'introduction',
    'information-collected',
    'how-we-use-information',
    'form-and-email',
    'cookies-and-analytics',
    'information-sharing',
    'security-and-retention',
    'your-choices',
    'childrens-privacy',
    'updates-and-contact',
  ];
  for (const id of requiredIds) {
    assert.match(html, new RegExp(`<section[^>]*id="${id}"`), `Missing section #${id}`);
  }
  assert.match(html, /<footer id="footer-container" class="site-footer"><\/footer>/, 'Missing global Section 12 footer placeholder');

  // Accessible Table of Contents links to sections 01-10
  assert.match(html, /aria-label="Privacy Policy Contents"/);
  assert.match(html, /href="#introduction"/);
  assert.match(html, /href="#information-collected"/);
  assert.match(html, /href="#form-and-email"/);
  assert.match(html, /href="#cookies-and-analytics"/);
  assert.match(html, /href="#updates-and-contact"/);

  // Visible Last Updated date and verified business info
  assert.match(html, /Last Updated:.*11 December 2026/);
  assert.ok(html.includes('DGM Facility Services'));
  assert.ok(html.includes('Doorstep General Maintenance'));
  assert.ok(html.includes('Quality Work. Every Time.'));
  assert.ok(html.includes('408B, Thirumalai Nagar 1st Main Rd, Airport Colony, Hasthinapuram, Chennai-600064, Tamil Nadu, India.'));
  assert.ok(html.includes('dgmfacilityservices@gmail.com'));
  assert.ok(html.includes('https://dgmfacilityservices.com'));
});

test('privacy-policy.html accurately discloses actual Contact page fields and disconnected frontend-only state', () => {
  const html = readCompiledPrivacyHtml();

  // Exact 9 visible fields shown on contact.html (plus explicit note that date/timing field is absent)
  for (const fieldLabel of [
    'Full Name',
    'Email Address',
    'Phone Number',
    'Property Type',
    'Enquiry Type',
    'Service Required',
    'Property Location / Area',
    'Message',
    'Consent Checkbox',
  ]) {
    assert.ok(html.includes(fieldLabel), `Expected actual Contact field disclosure: ${fieldLabel}`);
  }
  assert.match(html, /No date or preferred-timing input field is present on the Contact page/i);
  assert.match(html, /Homepage Quick Service Enquiry Preview/i);
  assert.match(html, /Business Practices Requiring Formal Management Confirmation/i);
  assert.match(html, /pending confirmation/i);

  // Honest frontend-only status
  assert.match(html, /data-api-connected="false"/);
  assert.match(html, /Frontend validation only/i);
  assert.match(html, /not implemented or active/i);
  assert.match(html, /will be updated before that capability is enabled/i);

  // Forbidden unverified claims
  assert.doesNotMatch(html, /We never share information/i);
  assert.doesNotMatch(html, /We never sell personal data/i);
  assert.doesNotMatch(html, /All information is completely confidential/i);
  assert.doesNotMatch(html, /end-to-end encryption/i);
  assert.doesNotMatch(html, /bank-grade security/i);
  assert.doesNotMatch(html, /Data Protection Officer/i);
  assert.doesNotMatch(html, /Privacy Desk/i);
  assert.doesNotMatch(html, /GSTIN/i);
  assert.doesNotMatch(html, /\b(30 days|90 days|seven years|7 years|one year)\b/i);
  assert.doesNotMatch(html, /ISO 27001|SOC 2|DPDP certified/i);
});

test('privacy-policy.html & CSS enforce asset discipline, zero tracking/cookies, zero PHP, zero inline styles, and reduced motion', () => {
  const html = readCompiledPrivacyHtml();
  const css = fs.readFileSync(PRIVACY_CSS_PATH, 'utf8');

  // CSS and JS files exist and follow architecture rules
  assert.equal(fs.existsSync(PRIVACY_CSS_PATH), true);
  assert.match(html, /<link rel="stylesheet" href="assets\/css\/pages\/privacy-policy\.css">/);
  assert.match(html, /<script type="module" src="assets\/js\/main\.js"><\/script>/);
  assert.match(css, /@media\s*\(prefers-reduced-motion:\s*reduce\)/);

  // No PHP, no inline styles, no trackers, no third-party embeds, no phone/WhatsApp links
  assert.doesNotMatch(html, /<\?php/i);
  assert.doesNotMatch(html, /\sstyle="/i);
  assert.doesNotMatch(html, /href="tel:/i);
  assert.doesNotMatch(html, /wa\.me/i);
  assert.doesNotMatch(html, /googletagmanager|gtag|fbevents|google-analytics|<iframe/i);
  assert.doesNotMatch(html, /Managed by Certified Professionals/i);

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
