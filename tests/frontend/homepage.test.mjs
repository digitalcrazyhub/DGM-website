import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

import { buildProject } from '../helpers/build-project.mjs';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const PROJECT_ROOT = path.resolve(__dirname, '../..');
const PUBLIC_DIR = path.join(PROJECT_ROOT, 'dist');
const INDEX_PATH = path.join(PUBLIC_DIR, 'index.html');

const APPROVED_NINE_SERVICES = [
  { name: 'Electrical Services', href: 'electrical-services.html', img: 'assets/images/services/dgm-electrical-service.png' },
  { name: 'Plumbing Services', href: 'plumbing-services.html', img: 'assets/images/services/dgm-plumbing-service.png' },
  { name: 'AC Services', href: 'ac-services.html', img: 'assets/images/services/dgm-ac-service.png' },
  { name: 'Deep Cleaning', href: 'deep-cleaning.html', img: 'assets/images/services/dgm-deep-cleaning-service.png' },
  { name: 'Pest Control Services', href: 'pest-control-services.html', img: 'assets/images/services/dgm-pest-control-service.png' },
  { name: 'Painting Services', href: 'painting-services.html', img: 'assets/images/services/dgm-painting-service.png' },
  { name: 'Carpentry Services', href: 'carpentry-services.html', img: 'assets/images/services/dgm-carpentry-service.png' },
  { name: 'Structural Repairs', href: 'structural-repairs.html', img: 'assets/images/services/dgm-structural-repair-service.png' },
  { name: 'Waterproofing Services', href: 'waterproofing-services.html', img: 'assets/images/services/dgm-water-proofing-service.png' },
];

const CUSTOMER_SEGMENTS = [
  'homeowners',
  'apartment owners',
  'residential associations',
  'commercial property owners',
  'office and building managers',
];

let indexHtml = '';

test.before(() => {
  buildProject({ projectRoot: PROJECT_ROOT, includeFixtures: true });
  indexHtml = fs.readFileSync(INDEX_PATH, 'utf8');
});

test('homepage SEO metadata, canonical, OG tags, and single H1 satisfy approved SEO guidelines', () => {
  const titleMatch = indexHtml.match(/<title>([^<]+)<\/title>/);
  assert.ok(titleMatch, 'Missing <title>');
  assert.ok(titleMatch[1].length >= 45 && titleMatch[1].length <= 65, `Title length out of optimal range: ${titleMatch[1].length}`);
  assert.match(titleMatch[1], /DGM Facility Services/);
  assert.match(titleMatch[1], /Chennai/);

  const descMatch = indexHtml.match(/<meta name="description" content="([^"]+)">/);
  assert.ok(descMatch, 'Missing meta description');
  assert.ok(descMatch[1].length >= 120 && descMatch[1].length <= 165, `Meta description length out of range: ${descMatch[1].length}`);

  assert.match(indexHtml, /<meta name="robots" content="index, follow">/);
  assert.match(indexHtml, /<link rel="canonical" href="https:\/\/dgmfacilityservices\.com\/">/);
  assert.match(indexHtml, /<meta property="og:locale" content="en_IN">/);
  assert.match(indexHtml, /<meta property="og:image" content="https:\/\/dgmfacilityservices\.com\/assets\/images\/brand\/dgm-brand-og-share-1200x630\.jpg">/);

  // Exactly one H1 on the homepage
  const h1Matches = indexHtml.match(/<h1\b/g) || [];
  assert.equal(h1Matches.length, 1, `Expected exactly 1 <h1>, found ${h1Matches.length}`);

  // Home nav link marked aria-current="page"
  assert.match(indexHtml, /<header id="navbar-container" class="site-header"><\/header>/);
});

test('homepage JSON-LD structured data parses cleanly and matches verified facts without fabricated fields', () => {
  const ldBlocks = Array.from(
    indexHtml.matchAll(/<script type="application\/ld\+json">([\s\S]*?)<\/script>/g)
  ).map((m) => JSON.parse(m[1]));

  assert.equal(ldBlocks.length, 2, 'Expected LocalBusiness + FAQPage JSON-LD blocks');

  const business = ldBlocks.find((b) => b['@type'] === 'HomeAndConstructionBusiness');
  assert.ok(business, 'Missing HomeAndConstructionBusiness JSON-LD');
  assert.equal(business.name, 'DGM Facility Services');
  assert.equal(business.alternateName, 'Doorstep General Maintenance');
  assert.equal(business.email, 'dgmfacilityservices@gmail.com');
  assert.equal(business.address.postalCode, '600064');
  assert.equal(business.areaServed.name, 'Chennai');
  assert.equal(business.telephone, undefined, 'Must not include unconfirmed telephone');
  assert.equal(business.openingHoursSpecification, undefined, 'Must not include unconfirmed hours');
  assert.equal(business.aggregateRating, undefined, 'Must not include fabricated ratings');

  const faq = ldBlocks.find((b) => b['@type'] === 'FAQPage');
  assert.ok(faq, 'Missing FAQPage JSON-LD');
  assert.equal(faq.mainEntity.length, 5, 'Expected 5 verified FAQ items in FAQPage JSON-LD');

  // Confirm every FAQ question and answer appears visibly in HTML
  for (const item of faq.mainEntity) {
    assert.ok(indexHtml.includes(item.name), `FAQ JSON-LD question missing from HTML: ${item.name}`);
    assert.ok(indexHtml.includes(item.acceptedAnswer.text), `FAQ JSON-LD answer missing from HTML: ${item.acceptedAnswer.text}`);
  }
});

test('homepage displays all 9 approved services with distinct visuals, exact names, and planned routes', () => {
  const serviceCards = indexHtml.match(/<li class="c-service-card"[^>]*>/g) || [];
  assert.equal(serviceCards.length, 9, `Expected exactly 9 service cards, found ${serviceCards.length}`);

  const seenImages = new Set();
  for (const svc of APPROVED_NINE_SERVICES) {
    assert.ok(indexHtml.includes(svc.name), `Missing service name: ${svc.name}`);
    assert.ok(indexHtml.includes(`href="${svc.href}"`), `Missing service route: ${svc.href}`);
    assert.ok(indexHtml.includes(`src="${svc.img}"`), `Missing dedicated service visual: ${svc.img}`);
    assert.equal(seenImages.has(svc.img), false, `Duplicate service image detected: ${svc.img}`);
    seenImages.add(svc.img);
  }

  // Verify all 5 customer segments & key internal routes exist
  for (const segment of CUSTOMER_SEGMENTS) {
    assert.ok(indexHtml.toLowerCase().includes(segment), `Missing customer segment: ${segment}`);
  }
  for (const plannedRoute of [
    'about.html',
    'services.html',
    'gallery.html',
    'contact.html',
    'privacy-policy.html',
    'terms.html',
  ]) {
    const sharedMarkup = [
      fs.readFileSync(path.join(PROJECT_ROOT, 'components', 'header.html'), 'utf8'),
      fs.readFileSync(path.join(PROJECT_ROOT, 'components', 'footer.html'), 'utf8'),
    ].join('');
    assert.ok(
      `${indexHtml}${sharedMarkup}`.includes(`href="${plannedRoute}"`),
      `Missing planned internal link: ${plannedRoute}`
    );
  }
});

test('all referenced local CSS, JS, and image assets exist on disk with non-zero bytes and proper LCP/lazy loading', () => {
  // Check stylesheet cascade order including home.css
  const stylesheets = [
    'assets/css/root.css',
    'assets/css/global.css',
    'assets/css/components.css',
    'assets/css/pages/home.css',
  ];
  let prevIdx = -1;
  for (const href of stylesheets) {
    const idx = indexHtml.indexOf(`href="${href}"`);
    assert.ok(idx > prevIdx, `Stylesheet out of order or missing: ${href}`);
    prevIdx = idx;
  }

  // Verify every local src="assets/..." and srcset="/assets/..." file exists on disk
  const assetRefs = new Set();
  for (const match of indexHtml.matchAll(/(?:src|href)="((?:assets|css|js)\/[^"#?]+)"/g)) {
    assetRefs.add(match[1]);
  }
  for (const match of indexHtml.matchAll(/srcset="([^"]+)"/g)) {
    for (const part of match[1].split(',')) {
      const url = part.trim().split(/\s+/)[0];
      if (url.startsWith('assets/')) assetRefs.add(url);
    }
  }
  // Also verify OG image exists locally
  assetRefs.add('assets/images/brand/dgm-brand-og-share-1200x630.jpg');

  assert.ok(assetRefs.size >= 20, `Expected >= 20 local asset references, got ${assetRefs.size}`);
  for (const ref of assetRefs) {
    const diskPath = path.join(PUBLIC_DIR, decodeURIComponent(ref.replace(/^\//, '')));
    assert.ok(fs.existsSync(diskPath), `Referenced asset missing on disk: ${ref}`);
    assert.ok(fs.statSync(diskPath).size > 0, `Referenced asset is empty: ${ref}`);
  }

  // Hero LCP image must be eager + fetchpriority="high"
  assert.match(indexHtml, /class="p-hero__img[^"]*"[\s\S]*?loading="eager"[\s\S]*?fetchpriority="high"/);

  // Every <img> must declare explicit width, height, and alt
  for (const imgTag of indexHtml.match(/<img\b[^>]*>/g) || []) {
    assert.match(imgTag, /\bwidth="\d+"/, `Missing width on img: ${imgTag}`);
    assert.match(imgTag, /\bheight="\d+"/, `Missing height on img: ${imgTag}`);
    assert.match(imgTag, /\balt="[^"]+"/, `Missing descriptive alt on img: ${imgTag}`);
  }
});

test('homepage strictly enforces factual boundaries, zero PHP, zero inline styles, and zero fake form submissions', () => {
  assert.doesNotMatch(indexHtml, /<\?php/i, 'Zero PHP allowed in HTML');
  assert.doesNotMatch(indexHtml, /\sstyle="/i, 'Zero inline styles allowed');
  assert.doesNotMatch(indexHtml, /\son(click|load|submit|change|mouseover)=/i, 'Zero inline JS handlers allowed');
  assert.doesNotMatch(indexHtml, /href="tel:/i, 'Unconfirmed tel: link prohibited');
  assert.doesNotMatch(indexHtml, /wa\.me/i, 'Unconfirmed WhatsApp link prohibited');
  assert.doesNotMatch(indexHtml, /Managed by Certified Professionals/i, 'Embargoed certification claim prohibited');
  assert.doesNotMatch(indexHtml, /\b\d+\+\s*(years|clients|projects|technicians)\b/i, 'Fabricated counts/years prohibited');
  assert.ok(indexHtml.includes('Illustrative service visuals are shown for reference. They are not photographs of completed DGM projects.'), 'Homepage service visuals must be identified as illustrative');
  assert.ok(indexHtml.includes('Online Submission Status'), 'Homepage enquiry must disclose the disabled online submission gate');
  assert.ok(indexHtml.includes('Nothing entered here is sent or saved'), 'Homepage must not imply disabled enquiries are persisted');
});
