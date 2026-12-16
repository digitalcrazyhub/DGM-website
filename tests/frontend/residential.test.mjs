import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

import { buildProject } from '../helpers/build-project.mjs';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const PROJECT_ROOT = path.resolve(__dirname, '../..');
const PUBLIC_DIR = path.join(PROJECT_ROOT, 'dist');
const RESIDENTIAL_PATH = path.join(PUBLIC_DIR, 'residential.html');
const PRIOR_PAGE_PATHS = [
  path.join(PUBLIC_DIR, 'index.html'),
  path.join(PUBLIC_DIR, 'about.html'),
  path.join(PUBLIC_DIR, 'services.html'),
  path.join(PUBLIC_DIR, 'electrical-services.html'),
  path.join(PUBLIC_DIR, 'plumbing-services.html'),
  path.join(PUBLIC_DIR, 'ac-services.html'),
  path.join(PUBLIC_DIR, 'deep-cleaning.html'),
  path.join(PUBLIC_DIR, 'pest-control-services.html'),
  path.join(PUBLIC_DIR, 'painting-services.html'),
  path.join(PUBLIC_DIR, 'carpentry-services.html'),
  path.join(PUBLIC_DIR, 'structural-repairs.html'),
  path.join(PUBLIC_DIR, 'waterproofing-services.html'),
];

const APPROVED_NINE_SERVICES = [
  { name: 'Electrical Services', href: 'electrical-services.html', img: 'assets/images/services/dgm-service-electrical-800w.svg' },
  { name: 'Plumbing Services', href: 'plumbing-services.html', img: 'assets/images/services/dgm-service-plumbing-800w.svg' },
  { name: 'AC Services', href: 'ac-services.html', img: 'assets/images/services/dgm-service-ac-800w.svg' },
  { name: 'Deep Cleaning', href: '/deep-cleaning.html', img: 'assets/images/services/dgm-service-deep-cleaning-800w.svg' },
  { name: 'Pest Control Services', href: 'pest-control-services.html', img: 'assets/images/services/dgm-service-pest-control-800w.svg' },
  { name: 'Painting Services', href: 'painting-services.html', img: 'assets/images/services/dgm-service-painting-800w.svg' },
  { name: 'Carpentry Services', href: 'carpentry-services.html', img: 'assets/images/services/dgm-service-carpentry-800w.svg' },
  { name: 'Structural Repairs', href: '/structural-repairs.html', img: 'assets/images/services/dgm-service-structural-repairs-800w.svg' },
  { name: 'Waterproofing Services', href: 'waterproofing-services.html', img: 'assets/images/services/dgm-service-waterproofing-800w.svg' },
];

let residentialHtml = '';
let priorPagesHtml = [];

test.before(() => {
  buildProject({ projectRoot: PROJECT_ROOT, includeFixtures: true });
  residentialHtml = fs.readFileSync(RESIDENTIAL_PATH, 'utf8');
  priorPagesHtml = PRIOR_PAGE_PATHS.map((p) => fs.readFileSync(p, 'utf8'));
});

test('residential.html has unique SEO metadata distinct from all 12 prior pages, canonical URL, 2-level breadcrumb, active Residential nav, and exact single H1', () => {
  const getTitle = (html) => html.match(/<title>([^<]+)<\/title>/)?.[1];
  const getDesc = (html) => html.match(/<meta name="description" content="([^"]+)">/)?.[1];

  const pageTitle = getTitle(residentialHtml);
  assert.ok(pageTitle, 'Missing <title> on residential.html');
  assert.ok(pageTitle.length >= 45 && pageTitle.length <= 65, `Title length out of range: ${pageTitle.length}`);
  assert.match(pageTitle, /Residential Property Maintenance/i);
  assert.match(pageTitle, /Chennai/);
  assert.match(pageTitle, /DGM Facility Services/);
  for (const priorHtml of priorPagesHtml) {
    assert.notEqual(pageTitle, getTitle(priorHtml));
  }

  const pageDesc = getDesc(residentialHtml);
  assert.ok(pageDesc, 'Missing meta description on residential.html');
  assert.ok(pageDesc.length >= 120 && pageDesc.length <= 165, `Meta description length out of range: ${pageDesc.length}`);
  for (const priorHtml of priorPagesHtml) {
    assert.notEqual(pageDesc, getDesc(priorHtml));
  }

  assert.match(residentialHtml, /<meta name="robots" content="index, follow">/);
  assert.match(residentialHtml, /<link rel="canonical" href="https:\/\/dgmfacilityservices\.com\/residential\.html">/);
  assert.match(residentialHtml, /<meta property="og:url" content="https:\/\/dgmfacilityservices\.com\/residential\.html">/);
  assert.match(residentialHtml, /<meta property="og:locale" content="en_IN">/);
  assert.match(residentialHtml, /<meta name="twitter:card" content="summary_large_image">/);

  // Exact single H1, active Residential nav link (NOT Services trigger), 2-level Home -> Residential breadcrumb
  const h1Matches = residentialHtml.match(/<h1\b[^>]*>([\s\S]*?)<\/h1>/g) || [];
  assert.equal(h1Matches.length, 1, `Expected exactly 1 <h1>, found ${h1Matches.length}`);
  assert.match(h1Matches[0], />Residential Property Maintenance in Chennai<\/h1>/);
  assert.match(residentialHtml, /data-nav="residential" aria-current="page"/);
  assert.doesNotMatch(residentialHtml, /c-nav-desktop__trigger is-active/);
  assert.match(residentialHtml, /aria-label="Breadcrumb"/);
  assert.match(residentialHtml, /<a class="c-breadcrumb__link" href="index\.html">Home<\/a>/);
  assert.match(residentialHtml, /<span class="c-breadcrumb__current" aria-current="page">Residential<\/span>/);
});

test('residential.html structured data includes valid CollectionPage (with exact 9-service ItemList), BreadcrumbList, and synced 5-item FAQPage JSON-LD', () => {
  const ldBlocks = Array.from(
    residentialHtml.matchAll(/<script type="application\/ld\+json">([\s\S]*?)<\/script>/g)
  ).map((m) => JSON.parse(m[1]));

  assert.equal(ldBlocks.length, 3, 'Expected CollectionPage + BreadcrumbList + FAQPage JSON-LD blocks');

  const collectionPage = ldBlocks.find((b) => b['@type'] === 'CollectionPage');
  assert.ok(collectionPage, 'Missing CollectionPage JSON-LD');
  assert.equal(collectionPage.url, 'https://dgmfacilityservices.com/residential.html');
  assert.equal(collectionPage.mainEntity?.['@type'], 'ItemList');
  assert.equal(collectionPage.mainEntity?.numberOfItems, 9, 'Structured data must list exactly 9 approved services');
  assert.equal(collectionPage.mainEntity?.itemListElement?.length, 9);
  for (let i = 0; i < APPROVED_NINE_SERVICES.length; i += 1) {
    assert.equal(collectionPage.mainEntity.itemListElement[i].name, APPROVED_NINE_SERVICES[i].name);
    assert.equal(
      collectionPage.mainEntity.itemListElement[i].url,
      `https://dgmfacilityservices.com${APPROVED_NINE_SERVICES[i].href}`
    );
  }

  const breadcrumb = ldBlocks.find((b) => b['@type'] === 'BreadcrumbList');
  assert.ok(breadcrumb, 'Missing BreadcrumbList JSON-LD');
  assert.equal(breadcrumb.itemListElement.length, 2);
  assert.equal(breadcrumb.itemListElement[0].name, 'Home');
  assert.equal(breadcrumb.itemListElement[1].name, 'Residential');
  assert.equal(breadcrumb.itemListElement[1].item, 'https://dgmfacilityservices.com/residential.html');

  const faq = ldBlocks.find((b) => b['@type'] === 'FAQPage');
  assert.ok(faq, 'Missing FAQPage JSON-LD');
  assert.equal(faq.mainEntity.length, 5);
  for (const item of faq.mainEntity) {
    assert.ok(residentialHtml.includes(item.name), `FAQ JSON-LD question missing from HTML: ${item.name}`);
    assert.ok(residentialHtml.includes(item.acceptedAnswer.text), `FAQ JSON-LD answer missing from HTML: ${item.acceptedAnswer.text}`);
  }
});

test('residential.html renders all 12 sections, exact 9 approved service cards with exact links, 9 residential concern examples, 4-stage approach, and 6 verified strengths', () => {
  // Section 3: Exact 9 approved service cards (no 10th service!)
  const serviceCards = residentialHtml.match(/<li class="c-catalog-card">/g) || [];
  assert.equal(serviceCards.length, 9, `Expected exactly 9 service cards, found ${serviceCards.length}`);

  const descs = Array.from(residentialHtml.matchAll(/<p class="c-catalog-card__desc">([\s\S]*?)<\/p>/g)).map((m) =>
    m[1].replace(/\s+/g, ' ').trim()
  );
  assert.equal(descs.length, 9);
  assert.equal(new Set(descs).size, 9, 'All 9 residential service descriptions must be unique');

  const seenImages = new Set();
  for (const svc of APPROVED_NINE_SERVICES) {
    assert.ok(residentialHtml.includes(`<h3 class="c-catalog-card__title">${svc.name}</h3>`), `Missing exact service card title: ${svc.name}`);
    assert.ok(residentialHtml.includes(`href="${svc.href}"`), `Missing service detail link: ${svc.href}`);
    assert.ok(residentialHtml.includes(`src="${svc.img}"`), `Missing service SVG visual: ${svc.img}`);
    assert.equal(seenImages.has(svc.img), false, `Duplicate service SVG visual: ${svc.img}`);
    seenImages.add(svc.img);
  }

  // Sections 4 & 5: Target residential segments
  for (const segment of [
    'Independent Houses',
    'Individual Apartments',
    'Villas and Residential Properties',
    'Apartments &amp; Residential Associations',
  ]) {
    assert.ok(residentialHtml.includes(segment), `Missing residential audience section/segment: ${segment}`);
  }

  // Section 6: Common Residential Maintenance Concerns (9 examples mapped to existing 9 services)
  const concernCards = residentialHtml.match(/<li class="c-concern-card\b/g) || [];
  assert.equal(concernCards.length, 9, `Expected 9 common residential concern cards, found ${concernCards.length}`);
  for (const concern of [
    'Electrical Maintenance Requirements',
    'Plumbing Leaks and Fixture Issues',
    'AC Maintenance',
    'Cleaning Requirements',
    'Pest Concerns',
    'Painting and Surface Upkeep',
    'Carpentry Requirements',
    'General Property Repair Concerns',
    'Water Seepage Concerns',
  ]) {
    assert.ok(residentialHtml.includes(concern), `Missing common residential concern: ${concern}`);
  }

  // Section 7: Exact 4-step DGM Residential Maintenance Approach
  const steps = residentialHtml.match(/<li class="c-process-step">/g) || [];
  assert.equal(steps.length, 4, `Expected 4 approach steps, found ${steps.length}`);
  for (const stepTitle of [
    'Share Your Property Maintenance Requirement',
    'Discuss the Property and Required Services',
    'Confirm the Scope of Work',
    'Coordinate the Agreed Maintenance Work',
  ]) {
    assert.ok(residentialHtml.includes(stepTitle), `Missing residential approach step: ${stepTitle}`);
  }

  // Section 8: 6 verified strengths + /about.html & /maintenance-contracts.html links
  const whyCards = residentialHtml.match(/<li class="c-why-card">/g) || [];
  assert.equal(whyCards.length, 6, `Expected 6 verified strength cards, found ${whyCards.length}`);
  for (const strength of [
    'Chennai-Based Business',
    'Own Technician Team',
    'Residential &amp; Commercial Maintenance Focus',
    'Nine Approved Maintenance Services',
    'Maintenance Contract Model',
    'Clear Scope Discussion',
  ]) {
    assert.ok(residentialHtml.includes(strength), `Missing verified strength: ${strength}`);
  }

  // Section 9: Residential Maintenance Planning & required internal routes
  assert.ok(residentialHtml.includes('Residential Maintenance Planning'));
  for (const route of ['/index.html', '/about.html', '/services.html', '/maintenance-contracts.html', '/contact.html']) {
    assert.ok(residentialHtml.includes(`href="${route}"`), `Missing required internal route: ${route}`);
  }
});

test('all referenced local CSS, JS, and fresh residential image assets exist on disk with proper LCP, dimensions, and lazy loading', () => {
  const stylesheets = [
    'assets/css/root.css',
    'assets/css/global.css',
    'assets/css/components.css',
    'assets/css/pages/residential.css',
  ];
  let prevIdx = -1;
  for (const href of stylesheets) {
    const idx = residentialHtml.indexOf(`href="${href}"`);
    assert.ok(idx > prevIdx, `Stylesheet out of order or missing: ${href}`);
    prevIdx = idx;
  }

  // Must use original residential visuals, never repeating service hero images
  assert.ok(residentialHtml.includes('dgm-residential-hero-chennai'));
  assert.ok(residentialHtml.includes('dgm-residential-homeowner-interior'));
  assert.ok(residentialHtml.includes('dgm-residential-association-commons'));
  for (const reusedHero of [
    /dgm-hero-facility-team/,
    /dgm-about-hero-property/,
    /dgm-services-hero-chennai/,
    /dgm-electrical-hero-distribution-board/,
    /dgm-plumbing-hero-fittings/,
    /dgm-ac-hero-unit/,
    /dgm-deep-cleaning-hero-kitchen/,
    /dgm-pest-control-hero-inspection/,
    /dgm-painting-hero-interior/,
    /dgm-carpentry-hero-door-hinge/,
    /dgm-structural-hero-wall-inspection/,
    /dgm-waterproofing-hero-terrace/,
  ]) {
    assert.doesNotMatch(residentialHtml, reusedHero, `Must not repeat existing hero image: ${reusedHero}`);
  }

  const assetRefs = new Set();
  for (const match of residentialHtml.matchAll(/(?:src|href)="((?:assets|css|js)\/[^"#?]+)"/g)) {
    assetRefs.add(match[1]);
  }
  for (const match of residentialHtml.matchAll(/srcset="([^"]+)"/g)) {
    for (const part of match[1].split(',')) {
      const url = part.trim().split(/\s+/)[0];
      if (url.startsWith('assets/')) assetRefs.add(url);
    }
  }

  assert.ok(assetRefs.size >= 22, `Expected >= 22 local asset references, got ${assetRefs.size}`);
  for (const ref of assetRefs) {
    const diskPath = path.join(PUBLIC_DIR, decodeURIComponent(ref.replace(/^\//, '')));
    assert.ok(fs.existsSync(diskPath), `Referenced asset missing on disk: ${ref}`);
    assert.ok(fs.statSync(diskPath).size > 0, `Referenced asset is empty: ${ref}`);
  }

  // Common Inner Page Banner eager + fetchpriority="high"; below-the-fold lazy
  assert.match(residentialHtml, /class="c-inner-banner__bg[^"]*"[\s\S]*?loading="eager"[\s\S]*?fetchpriority="high"/);

  for (const imgTag of residentialHtml.match(/<img\b[^>]*>/g) || []) {
    assert.match(imgTag, /\bwidth="\d+"/, `Missing width on img: ${imgTag}`);
    assert.match(imgTag, /\bheight="\d+"/, `Missing height on img: ${imgTag}`);
    assert.match(imgTag, /\balt="[^"]+"/, `Missing descriptive alt on img: ${imgTag}`);
  }
});

test('residential.html strictly enforces verified facts, zero unconfirmed promises/prices/plans/SLAs, zero PHP, and zero inline styles', () => {
  assert.ok(residentialHtml.includes('DGM Facility Services'));
  assert.ok(residentialHtml.includes('Doorstep General Maintenance'));
  assert.ok(residentialHtml.includes('Quality Work. Every Time.'));
  assert.ok(residentialHtml.includes('dgmfacilityservices@gmail.com'));
  assert.doesNotMatch(residentialHtml, /<\?php/i, 'Zero PHP allowed in HTML');
  assert.doesNotMatch(residentialHtml, /\sstyle="/i, 'Zero inline styles allowed');
  assert.doesNotMatch(residentialHtml, /\son(click|load|submit|change|mouseover)=/i, 'Zero inline JS handlers allowed');
  assert.doesNotMatch(residentialHtml, /href="tel:/i, 'Unconfirmed tel: link prohibited');
  assert.doesNotMatch(residentialHtml, /wa\.me/i, 'Unconfirmed WhatsApp link prohibited');
  assert.doesNotMatch(residentialHtml, /Managed by Certified Professionals/i, 'Embargoed certification phrase prohibited');
  assert.doesNotMatch(
    residentialHtml,
    /\b(24x7|24\/7|same[- ]day guarantee|30[- ]minute|1[- ]hour response|ISO \d+|warranty|Silver Plan|Gold Plan|Platinum Plan|Basic Plan|Premium Plan)\b/i,
    'Unconfirmed SLA, certification, warranty, or invented package plan names prohibited'
  );
  assert.doesNotMatch(residentialHtml, /\b\d+\+\s*(years|clients|projects|technicians|employees|homes|apartments)\b/i, 'Fabricated counts/years prohibited');
  assert.doesNotMatch(residentialHtml, /(₹|Rs\.?)\s*\d+/i, 'Unconfirmed pricing prohibited');
  assert.ok(residentialHtml.includes('Not a completed client project photograph'), 'Illustrative images must be transparently labeled');
});
