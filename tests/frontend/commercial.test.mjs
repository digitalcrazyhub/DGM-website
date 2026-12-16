import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

import { buildProject } from '../helpers/build-project.mjs';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const PROJECT_ROOT = path.resolve(__dirname, '../..');
const PUBLIC_DIR = path.join(PROJECT_ROOT, 'dist');
const COMMERCIAL_PATH = path.join(PUBLIC_DIR, 'commercial.html');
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
  path.join(PUBLIC_DIR, 'residential.html'),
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

let commercialHtml = '';
let priorPagesHtml = [];

test.before(() => {
  buildProject({ projectRoot: PROJECT_ROOT, includeFixtures: true });
  commercialHtml = fs.readFileSync(COMMERCIAL_PATH, 'utf8');
  priorPagesHtml = PRIOR_PAGE_PATHS.map((p) => fs.readFileSync(p, 'utf8'));
});

test('commercial.html has unique SEO metadata distinct from all 13 prior pages, canonical URL, 2-level breadcrumb, active Commercial nav, and exact single H1', () => {
  const getTitle = (html) => html.match(/<title>([^<]+)<\/title>/)?.[1];
  const getDesc = (html) => html.match(/<meta name="description" content="([^"]+)">/)?.[1];

  const pageTitle = getTitle(commercialHtml);
  assert.ok(pageTitle, 'Missing <title> on commercial.html');
  assert.ok(pageTitle.length >= 45 && pageTitle.length <= 65, `Title length out of range: ${pageTitle.length}`);
  assert.match(pageTitle, /Commercial Property Maintenance/i);
  assert.match(pageTitle, /Chennai/);
  assert.match(pageTitle, /DGM Facility Services/);
  for (const priorHtml of priorPagesHtml) {
    assert.notEqual(pageTitle, getTitle(priorHtml));
  }

  const pageDesc = getDesc(commercialHtml);
  assert.ok(pageDesc, 'Missing meta description on commercial.html');
  assert.ok(pageDesc.length >= 120 && pageDesc.length <= 165, `Meta description length out of range: ${pageDesc.length}`);
  for (const priorHtml of priorPagesHtml) {
    assert.notEqual(pageDesc, getDesc(priorHtml));
  }

  assert.match(commercialHtml, /<meta name="robots" content="index, follow">/);
  assert.match(commercialHtml, /<link rel="canonical" href="https:\/\/dgmfacilityservices\.com\/commercial\.html">/);
  assert.match(commercialHtml, /<meta property="og:url" content="https:\/\/dgmfacilityservices\.com\/commercial\.html">/);
  assert.match(commercialHtml, /<meta property="og:locale" content="en_IN">/);
  assert.match(commercialHtml, /<meta name="twitter:card" content="summary_large_image">/);

  // Exact single H1, active Commercial nav link (NOT Services trigger), 2-level Home -> Commercial breadcrumb
  const h1Matches = commercialHtml.match(/<h1\b[^>]*>([\s\S]*?)<\/h1>/g) || [];
  assert.equal(h1Matches.length, 1, `Expected exactly 1 <h1>, found ${h1Matches.length}`);
  assert.match(h1Matches[0], />Commercial Property Maintenance in Chennai<\/h1>/);
  assert.match(commercialHtml, /data-nav="commercial" aria-current="page"/);
  assert.doesNotMatch(commercialHtml, /c-nav-desktop__trigger is-active/);
  assert.match(commercialHtml, /aria-label="Breadcrumb"/);
  assert.match(commercialHtml, /<a class="c-breadcrumb__link" href="index\.html">Home<\/a>/);
  assert.match(commercialHtml, /<span class="c-breadcrumb__current" aria-current="page">Commercial<\/span>/);
});

test('commercial.html structured data includes valid CollectionPage (with exact 9-service ItemList), BreadcrumbList, and synced 5-item FAQPage JSON-LD', () => {
  const ldBlocks = Array.from(
    commercialHtml.matchAll(/<script type="application\/ld\+json">([\s\S]*?)<\/script>/g)
  ).map((m) => JSON.parse(m[1]));

  assert.equal(ldBlocks.length, 3, 'Expected CollectionPage + BreadcrumbList + FAQPage JSON-LD blocks');

  const collectionPage = ldBlocks.find((b) => b['@type'] === 'CollectionPage');
  assert.ok(collectionPage, 'Missing CollectionPage JSON-LD');
  assert.equal(collectionPage.url, 'https://dgmfacilityservices.com/commercial.html');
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
  assert.equal(breadcrumb.itemListElement[1].name, 'Commercial');
  assert.equal(breadcrumb.itemListElement[1].item, 'https://dgmfacilityservices.com/commercial.html');

  const faq = ldBlocks.find((b) => b['@type'] === 'FAQPage');
  assert.ok(faq, 'Missing FAQPage JSON-LD');
  assert.equal(faq.mainEntity.length, 5);
  for (const item of faq.mainEntity) {
    assert.ok(commercialHtml.includes(item.name), `FAQ JSON-LD question missing from HTML: ${item.name}`);
    assert.ok(commercialHtml.includes(item.acceptedAnswer.text), `FAQ JSON-LD answer missing from HTML: ${item.acceptedAnswer.text}`);
  }
});

test('commercial.html renders all 12 sections, exact 9 approved service cards with exact links, 9 commercial concern examples, 4-stage approach, and 6 verified strengths', () => {
  // Section 3: Exact 9 approved service cards (no 10th service!)
  const serviceCards = commercialHtml.match(/<li class="c-catalog-card">/g) || [];
  assert.equal(serviceCards.length, 9, `Expected exactly 9 service cards, found ${serviceCards.length}`);

  const descs = Array.from(commercialHtml.matchAll(/<p class="c-catalog-card__desc">([\s\S]*?)<\/p>/g)).map((m) =>
    m[1].replace(/\s+/g, ' ').trim()
  );
  assert.equal(descs.length, 9);
  assert.equal(new Set(descs).size, 9, 'All 9 commercial service descriptions must be unique');

  const seenImages = new Set();
  for (const svc of APPROVED_NINE_SERVICES) {
    assert.ok(commercialHtml.includes(`<h3 class="c-catalog-card__title">${svc.name}</h3>`), `Missing exact service card title: ${svc.name}`);
    assert.ok(commercialHtml.includes(`href="${svc.href}"`), `Missing service detail link: ${svc.href}`);
    assert.ok(commercialHtml.includes(`src="${svc.img}"`), `Missing service SVG visual: ${svc.img}`);
    assert.equal(seenImages.has(svc.img), false, `Duplicate service SVG visual: ${svc.img}`);
    seenImages.add(svc.img);
  }

  // Sections 4 & 5: Target commercial segments
  for (const segment of [
    'Offices &amp; Workspaces',
    'Business Premises &amp; Commercial Interiors',
    'Commercial Property Owners &amp; Building Managers',
    'Office Managers &amp; Business Owners',
  ]) {
    assert.ok(commercialHtml.includes(segment), `Missing commercial audience section/segment: ${segment}`);
  }

  // Section 6: Common Commercial Property Maintenance Concerns (9 examples mapped to existing 9 services)
  const concernCards = commercialHtml.match(/<li class="c-concern-card\b/g) || [];
  assert.equal(concernCards.length, 9, `Expected 9 common commercial concern cards, found ${concernCards.length}`);
  for (const concern of [
    'Electrical Maintenance Requirements',
    'Plumbing Leaks and Fixture Issues',
    'AC Maintenance Requirements',
    'Cleaning Requirements',
    'Pest Concerns',
    'Painting and Surface Upkeep',
    'Carpentry Requirements',
    'General Property Repair Concerns',
    'Water Seepage Concerns',
  ]) {
    assert.ok(commercialHtml.includes(concern), `Missing common commercial concern: ${concern}`);
  }

  // Section 7: Exact 4-step DGM Commercial Maintenance Approach
  const steps = commercialHtml.match(/<li class="c-process-step">/g) || [];
  assert.equal(steps.length, 4, `Expected 4 approach steps, found ${steps.length}`);
  for (const stepTitle of [
    'Share the Commercial Property Maintenance Requirement',
    'Discuss the Property and Required Services',
    'Confirm the Scope of Work',
    'Coordinate the Agreed Maintenance Work',
  ]) {
    assert.ok(commercialHtml.includes(stepTitle), `Missing commercial approach step: ${stepTitle}`);
  }

  // Section 8: 6 verified strengths + /about.html & /maintenance-contracts.html links
  const whyCards = commercialHtml.match(/<li class="c-why-card">/g) || [];
  assert.equal(whyCards.length, 6, `Expected 6 verified strength cards, found ${whyCards.length}`);
  for (const strength of [
    'Chennai-Based Business',
    'Own Technician Team',
    'Residential &amp; Commercial Maintenance Focus',
    'Nine Approved Maintenance Services',
    'Maintenance Contract Model',
    'Clear Scope Discussion',
  ]) {
    assert.ok(commercialHtml.includes(strength), `Missing verified strength: ${strength}`);
  }

  // Section 9: Commercial Maintenance Planning & required internal routes
  assert.ok(commercialHtml.includes('Commercial Maintenance Planning'));
  for (const route of ['/index.html', '/about.html', '/services.html', '/maintenance-contracts.html', '/contact.html']) {
    assert.ok(commercialHtml.includes(`href="${route}"`), `Missing required internal route: ${route}`);
  }
});

test('all referenced local CSS, JS, and fresh commercial image assets exist on disk with proper LCP, dimensions, and lazy loading', () => {
  const stylesheets = [
    'assets/css/root.css',
    'assets/css/global.css',
    'assets/css/components.css',
    'assets/css/pages/commercial.css',
  ];
  let prevIdx = -1;
  for (const href of stylesheets) {
    const idx = commercialHtml.indexOf(`href="${href}"`);
    assert.ok(idx > prevIdx, `Stylesheet out of order or missing: ${href}`);
    prevIdx = idx;
  }

  // Must use original commercial visuals, never repeating residential or service hero images
  assert.ok(commercialHtml.includes('dgm-commercial-hero-chennai'));
  assert.ok(commercialHtml.includes('dgm-commercial-office-workspace'));
  assert.ok(commercialHtml.includes('dgm-commercial-building-commons'));
  for (const reusedHero of [
    /dgm-residential-hero-chennai/,
    /dgm-residential-homeowner-interior/,
    /dgm-residential-association-commons/,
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
    assert.doesNotMatch(commercialHtml, reusedHero, `Must not repeat existing hero/sector image: ${reusedHero}`);
  }

  const assetRefs = new Set();
  for (const match of commercialHtml.matchAll(/(?:src|href)="((?:assets|css|js)\/[^"#?]+)"/g)) {
    assetRefs.add(match[1]);
  }
  for (const match of commercialHtml.matchAll(/srcset="([^"]+)"/g)) {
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
  assert.match(commercialHtml, /class="c-inner-banner__bg[^"]*"[\s\S]*?loading="eager"[\s\S]*?fetchpriority="high"/);

  for (const imgTag of commercialHtml.match(/<img\b[^>]*>/g) || []) {
    assert.match(imgTag, /\bwidth="\d+"/, `Missing width on img: ${imgTag}`);
    assert.match(imgTag, /\bheight="\d+"/, `Missing height on img: ${imgTag}`);
    assert.match(imgTag, /\balt="[^"]+"/, `Missing descriptive alt on img: ${imgTag}`);
  }
});

test('commercial.html strictly enforces verified facts, zero unconfirmed promises/prices/plans/SLAs, zero PHP, and zero inline styles', () => {
  assert.ok(commercialHtml.includes('DGM Facility Services'));
  assert.ok(commercialHtml.includes('Doorstep General Maintenance'));
  assert.ok(commercialHtml.includes('Quality Work. Every Time.'));
  assert.ok(commercialHtml.includes('dgmfacilityservices@gmail.com'));
  assert.doesNotMatch(commercialHtml, /<\?php/i, 'Zero PHP allowed in HTML');
  assert.doesNotMatch(commercialHtml, /\sstyle="/i, 'Zero inline styles allowed');
  assert.doesNotMatch(commercialHtml, /\son(click|load|submit|change|mouseover)=/i, 'Zero inline JS handlers allowed');
  assert.doesNotMatch(commercialHtml, /href="tel:/i, 'Unconfirmed tel: link prohibited');
  assert.doesNotMatch(commercialHtml, /wa\.me/i, 'Unconfirmed WhatsApp link prohibited');
  assert.doesNotMatch(commercialHtml, /Managed by Certified Professionals/i, 'Embargoed certification phrase prohibited');
  assert.doesNotMatch(
    commercialHtml,
    /\b(24x7|24\/7|same[- ]day guarantee|30[- ]minute|1[- ]hour response|ISO \d+|warranty|Silver Plan|Gold Plan|Platinum Plan|Basic Plan|Premium Plan|Enterprise Plan|SLA guarantee)\b/i,
    'Unconfirmed SLA, certification, warranty, or invented package plan names prohibited'
  );
  assert.doesNotMatch(commercialHtml, /\b\d+\+\s*(years|clients|projects|technicians|employees|offices|buildings)\b/i, 'Fabricated counts/years prohibited');
  assert.doesNotMatch(commercialHtml, /(₹|Rs\.?)\s*\d+/i, 'Unconfirmed pricing prohibited');
  assert.ok(commercialHtml.includes('Not a completed client project photograph'), 'Illustrative images must be transparently labeled');
});
