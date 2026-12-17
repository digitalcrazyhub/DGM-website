import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

import { buildProject } from '../helpers/build-project.mjs';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const PROJECT_ROOT = path.resolve(__dirname, '../..');
const PUBLIC_DIR = path.join(PROJECT_ROOT, 'dist');
const SERVICES_PATH = path.join(PUBLIC_DIR, 'services.html');
const INDEX_PATH = path.join(PUBLIC_DIR, 'index.html');
const ABOUT_PATH = path.join(PUBLIC_DIR, 'about.html');
const HEADER_COMPONENT_PATH = path.join(PUBLIC_DIR, 'components', 'header.html');
const FOOTER_COMPONENT_PATH = path.join(PUBLIC_DIR, 'components', 'footer.html');

const APPROVED_NINE_SERVICES = [
  { name: 'Electrical Services', href: 'electrical-services.html', img: 'assets/images/services/dgm-electrical-hero-distribution-board-1024w.webp' },
  { name: 'Plumbing Services', href: 'plumbing-services.html', img: 'assets/images/services/dgm-plumbing-hero-fittings-1024w.webp' },
  { name: 'AC Services', href: 'ac-services.html', img: 'assets/images/services/dgm-ac-hero-unit-1024w.webp' },
  { name: 'Deep Cleaning', href: 'deep-cleaning.html', img: 'assets/images/services/dgm-deep-cleaning-hero-kitchen-1024w.webp' },
  { name: 'Pest Control Services', href: 'pest-control-services.html', img: 'assets/images/services/dgm-pest-control-hero-inspection-1024w.webp' },
  { name: 'Painting Services', href: 'painting-services.html', img: 'assets/images/services/dgm-painting-hero-interior-1024w.webp' },
  { name: 'Carpentry Services', href: 'carpentry-services.html', img: 'assets/images/services/dgm-carpentry-hero-door-hinge-1024w.webp' },
  { name: 'Structural Repairs', href: 'structural-repairs.html', img: 'assets/images/services/dgm-structural-hero-wall-inspection-1024w.webp' },
  { name: 'Waterproofing Services', href: 'waterproofing-services.html', img: 'assets/images/services/dgm-waterproofing-hero-terrace-1024w.webp' },
];

let servicesHtml = '';
let indexHtml = '';
let aboutHtml = '';
let sharedMarkup = '';

test.before(() => {
  buildProject({ projectRoot: PROJECT_ROOT, includeFixtures: true });
  servicesHtml = fs.readFileSync(SERVICES_PATH, 'utf8');
  indexHtml = fs.readFileSync(INDEX_PATH, 'utf8');
  aboutHtml = fs.readFileSync(ABOUT_PATH, 'utf8');
  sharedMarkup = fs.readFileSync(HEADER_COMPONENT_PATH, 'utf8') +
    fs.readFileSync(FOOTER_COMPONENT_PATH, 'utf8');
});

test('services.html has unique SEO metadata distinct from homepage & about page, exact canonical URL, breadcrumb, and single H1', () => {
  const svcTitle = servicesHtml.match(/<title>([^<]+)<\/title>/);
  const idxTitle = indexHtml.match(/<title>([^<]+)<\/title>/);
  const abtTitle = aboutHtml.match(/<title>([^<]+)<\/title>/);
  assert.ok(svcTitle, 'Missing <title> on services.html');
  assert.ok(svcTitle[1].length >= 45 && svcTitle[1].length <= 65, `Services title length out of range: ${svcTitle[1].length}`);
  assert.notEqual(svcTitle[1], idxTitle?.[1], 'services.html title must not duplicate homepage');
  assert.notEqual(svcTitle[1], abtTitle?.[1], 'services.html title must not duplicate about page');
  assert.match(svcTitle[1], /DGM Facility Services/);
  assert.match(svcTitle[1], /Chennai/);

  const svcDesc = servicesHtml.match(/<meta name="description" content="([^"]+)">/);
  const idxDesc = indexHtml.match(/<meta name="description" content="([^"]+)">/);
  const abtDesc = aboutHtml.match(/<meta name="description" content="([^"]+)">/);
  assert.ok(svcDesc, 'Missing meta description on services.html');
  assert.ok(svcDesc[1].length >= 120 && svcDesc[1].length <= 165, `Services meta description length out of range: ${svcDesc[1].length}`);
  assert.notEqual(svcDesc[1], idxDesc?.[1], 'services.html meta description must not duplicate homepage');
  assert.notEqual(svcDesc[1], abtDesc?.[1], 'services.html meta description must not duplicate about page');

  assert.match(servicesHtml, /<meta name="robots" content="index, follow">/);
  assert.match(servicesHtml, /<link rel="canonical" href="https:\/\/dgmfacilityservices\.com\/services\.html">/);
  assert.match(servicesHtml, /<meta property="og:url" content="https:\/\/dgmfacilityservices\.com\/services\.html">/);
  assert.match(servicesHtml, /<meta property="og:locale" content="en_IN">/);

  // Single H1, active Services nav trigger, and breadcrumb
  const h1Matches = servicesHtml.match(/<h1\b/g) || [];
  assert.equal(h1Matches.length, 1, `Expected exactly 1 <h1>, found ${h1Matches.length}`);
  assert.match(servicesHtml, /<header id="navbar-container" class="site-header"><\/header>/);
  assert.match(servicesHtml, /<header id="navbar-container" class="site-header"><\/header>/);
  assert.match(servicesHtml, /aria-label="Breadcrumb"/);
  assert.match(servicesHtml, /<span class="c-breadcrumb__current" aria-current="page">Services<\/span>/);
});

test('services.html structured data includes valid ItemList (9 exact services), BreadcrumbList, and synced FAQPage JSON-LD', () => {
  const ldBlocks = Array.from(
    servicesHtml.matchAll(/<script type="application\/ld\+json">([\s\S]*?)<\/script>/g)
  ).map((m) => JSON.parse(m[1]));

  assert.equal(ldBlocks.length, 3, 'Expected ItemList + BreadcrumbList + FAQPage JSON-LD blocks');

  const itemList = ldBlocks.find((b) => b['@type'] === 'ItemList');
  assert.ok(itemList, 'Missing ItemList JSON-LD');
  assert.equal(itemList.numberOfItems, 9);
  assert.equal(itemList.itemListElement.length, 9);
  for (let i = 0; i < APPROVED_NINE_SERVICES.length; i += 1) {
    assert.equal(itemList.itemListElement[i].name, APPROVED_NINE_SERVICES[i].name);
    assert.equal(
      itemList.itemListElement[i].url,
      `https://dgmfacilityservices.com/${APPROVED_NINE_SERVICES[i].href.replace(/^\//, '')}`
    );
  }

  const breadcrumb = ldBlocks.find((b) => b['@type'] === 'BreadcrumbList');
  assert.ok(breadcrumb, 'Missing BreadcrumbList JSON-LD');
  assert.equal(breadcrumb.itemListElement.length, 2);
  assert.equal(breadcrumb.itemListElement[1].name, 'Services');
  assert.equal(breadcrumb.itemListElement[1].item, 'https://dgmfacilityservices.com/services.html');

  const faq = ldBlocks.find((b) => b['@type'] === 'FAQPage');
  assert.ok(faq, 'Missing FAQPage JSON-LD');
  assert.equal(faq.mainEntity.length, 5);
  for (const item of faq.mainEntity) {
    assert.ok(servicesHtml.includes(item.name), `FAQ JSON-LD question missing from HTML: ${item.name}`);
    assert.ok(servicesHtml.includes(item.acceptedAnswer.text), `FAQ JSON-LD answer missing from HTML: ${item.acceptedAnswer.text}`);
  }
});

test('services.html displays all 9 approved services with distinct visuals, unique descriptions, and planned internal routes', () => {
  const catalogCards = servicesHtml.match(/<li class="c-catalog-card"(?:\s[^>]*)?>/g) || [];
  assert.equal(catalogCards.length, 9, `Expected exactly 9 catalogue service cards, found ${catalogCards.length}`);

  // Confirm all 9 service descriptions are genuinely distinct
  const descs = Array.from(servicesHtml.matchAll(/<p class="c-catalog-card__desc">([\s\S]*?)<\/p>/g)).map((m) =>
    m[1].replace(/\s+/g, ' ').trim()
  );
  assert.equal(descs.length, 9, 'Expected 9 service card descriptions');
  assert.equal(new Set(descs).size, 9, 'All 9 service card descriptions must be unique');
  for (const d of descs) {
    assert.ok(d.length >= 110, `Service description too short/generic (${d.length} chars): ${d}`);
  }

  const seenImages = new Set();
  for (const svc of APPROVED_NINE_SERVICES) {
    assert.ok(servicesHtml.includes(svc.name), `Missing service name: ${svc.name}`);
    const hrefMatches = `${servicesHtml}${sharedMarkup}`.match(new RegExp(`href="${svc.href.replace('.', '\\.')}"`, 'g')) || [];
    assert.ok(hrefMatches.length >= 4, `Expected ${svc.href} in desktop nav, mobile nav, catalogue card, and footer`);
    assert.ok(servicesHtml.includes(`src="${svc.img}"`), `Missing distinct service visual: ${svc.img}`);
    const detailHtml = fs.readFileSync(path.join(PUBLIC_DIR, svc.href), 'utf8');
    const detailHero = svc.img.replace('-1024w.webp', '-1600w.webp');
    assert.ok(detailHtml.includes(`src="assets/images/services/${path.basename(detailHero)}"`), `Catalogue image does not match ${svc.href}'s hero image`);
    assert.equal(seenImages.has(svc.img), false, `Duplicate service visual: ${svc.img}`);
    seenImages.add(svc.img);
  }

  for (const route of ['index.html', 'about.html', 'contact.html']) {
    assert.ok(`${servicesHtml}${sharedMarkup}`.includes(`href="${route}"`), `Missing internal route: ${route}`);
  }
  assert.doesNotMatch(servicesHtml, /href="\/contracts\.html"/, 'Outdated /contracts.html slug must not appear');
  assert.doesNotMatch(
    servicesHtml,
    /Complete Property Care|Residential Maintenance|Commercial Maintenance|From Requirement Understanding|Maintenance Contracts Spotlight|Explore Maintenance Contracts/,
    'Removed Services overview sections must not remain'
  );
});

test('all referenced local CSS, JS, and image assets on services.html exist on disk with proper LCP/lazy loading', () => {
  const stylesheets = [
    'assets/css/root.css',
    'assets/css/global.css',
    'assets/css/components.css',
    'assets/css/pages/services.css',
  ];
  let prevIdx = -1;
  for (const href of stylesheets) {
    const idx = servicesHtml.indexOf(`href="${href}"`);
    assert.ok(idx > prevIdx, `Stylesheet out of order or missing: ${href}`);
    prevIdx = idx;
  }

  // Services hero must use its own fresh asset, not homepage or about hero
  assert.doesNotMatch(servicesHtml, /dgm-hero-facility-team/);
  assert.doesNotMatch(servicesHtml, /dgm-about-hero-property/);

  const assetRefs = new Set();
  for (const match of servicesHtml.matchAll(/(?:src|href)="((?:assets|css|js)\/[^"#?]+)"/g)) {
    assetRefs.add(match[1]);
  }
  for (const match of servicesHtml.matchAll(/srcset="([^"]+)"/g)) {
    for (const part of match[1].split(',')) {
      const url = part.trim().split(/\s+/)[0];
      if (url.startsWith('assets/')) assetRefs.add(url);
    }
  }

  assert.ok(assetRefs.size >= 16, `Expected >= 16 local asset references on services.html, got ${assetRefs.size}`);
  for (const ref of assetRefs) {
    const diskPath = path.join(PUBLIC_DIR, decodeURIComponent(ref.replace(/^\//, '')));
    assert.ok(fs.existsSync(diskPath), `Referenced asset missing on disk: ${ref}`);
    assert.ok(fs.statSync(diskPath).size > 0, `Referenced asset is empty: ${ref}`);
  }

  assert.match(servicesHtml, /class="c-inner-banner__bg[^"]*"[\s\S]*?loading="eager"[\s\S]*?fetchpriority="high"/);

  for (const imgTag of servicesHtml.match(/<img\b[^>]*>/g) || []) {
    assert.match(imgTag, /\bwidth="\d+"/, `Missing width on img: ${imgTag}`);
    assert.match(imgTag, /\bheight="\d+"/, `Missing height on img: ${imgTag}`);
    assert.match(imgTag, /\balt="[^"]+"/, `Missing descriptive alt on img: ${imgTag}`);
  }
});

test('services.html strictly enforces factual boundaries, zero PHP, zero inline styles, and zero fabricated claims', () => {
  assert.ok(servicesHtml.includes('DGM Facility Services'));
  assert.ok(servicesHtml.includes('Doorstep General Maintenance'));
  assert.ok(servicesHtml.includes('Quality Work. Every Time.'));
  assert.ok(servicesHtml.includes('dgmfacilityservices@gmail.com'));
  assert.doesNotMatch(servicesHtml, /<\?php/i, 'Zero PHP allowed in HTML');
  assert.doesNotMatch(servicesHtml, /\sstyle="/i, 'Zero inline styles allowed');
  assert.doesNotMatch(servicesHtml, /\son(click|load|submit|change|mouseover)=/i, 'Zero inline JS handlers allowed');
  assert.doesNotMatch(servicesHtml, /href="tel:/i, 'Unconfirmed tel: link prohibited');
  assert.doesNotMatch(servicesHtml, /wa\.me/i, 'Unconfirmed WhatsApp link prohibited');
  assert.doesNotMatch(servicesHtml, /Managed by Certified Professionals/i, 'Embargoed certification phrase prohibited');
  assert.doesNotMatch(servicesHtml, /\b\d+\+\s*(years|clients|projects|technicians|employees)\b/i, 'Fabricated counts/years prohibited');
  assert.doesNotMatch(servicesHtml, /(₹|Rs\.?)\s*\d+/i, 'Unconfirmed pricing prohibited');
});
