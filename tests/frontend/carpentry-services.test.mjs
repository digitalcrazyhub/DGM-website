import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

import { buildProject } from '../helpers/build-project.mjs';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const PROJECT_ROOT = path.resolve(__dirname, '../..');
const PUBLIC_DIR = path.join(PROJECT_ROOT, 'dist');
const CARPENTRY_PATH = path.join(PUBLIC_DIR, 'carpentry-services.html');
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
];

const RELATED_SERVICES = [
  { name: 'Painting Services', href: 'painting-services.html', img: 'assets/images/services/dgm-service-painting-800w.svg' },
  { name: 'Structural Repairs', href: '/structural-repairs.html', img: 'assets/images/services/dgm-service-structural-repairs-800w.svg' },
  { name: 'Electrical Services', href: 'electrical-services.html', img: 'assets/images/services/dgm-service-electrical-800w.svg' },
  { name: 'Deep Cleaning', href: '/deep-cleaning.html', img: 'assets/images/services/dgm-service-deep-cleaning-800w.svg' },
];

let carpentryHtml = '';
let priorPagesHtml = [];

test.before(() => {
  buildProject({ projectRoot: PROJECT_ROOT, includeFixtures: true });
  carpentryHtml = fs.readFileSync(CARPENTRY_PATH, 'utf8');
  priorPagesHtml = PRIOR_PAGE_PATHS.map((p) => fs.readFileSync(p, 'utf8'));
});

test('carpentry-services.html has exact unique SEO metadata distinct from all 9 prior pages, canonical URL, 3-level breadcrumb, and single H1', () => {
  const getTitle = (html) => html.match(/<title>([^<]+)<\/title>/)?.[1];
  const getDesc = (html) => html.match(/<meta name="description" content="([^"]+)">/)?.[1];

  const pageTitle = getTitle(carpentryHtml);
  assert.equal(pageTitle, 'Carpentry Services in Chennai | DGM Facility Services');
  for (const priorHtml of priorPagesHtml) {
    assert.notEqual(pageTitle, getTitle(priorHtml));
  }

  const pageDesc = getDesc(carpentryHtml);
  assert.ok(pageDesc, 'Missing meta description on carpentry-services.html');
  assert.ok(pageDesc.length >= 120 && pageDesc.length <= 165, `Meta description length out of range: ${pageDesc.length}`);
  for (const priorHtml of priorPagesHtml) {
    assert.notEqual(pageDesc, getDesc(priorHtml));
  }

  assert.match(carpentryHtml, /<meta name="robots" content="index, follow">/);
  assert.match(carpentryHtml, /<link rel="canonical" href="https:\/\/dgmfacilityservices\.com\/carpentry-services\.html">/);
  assert.match(carpentryHtml, /<meta property="og:url" content="https:\/\/dgmfacilityservices\.com\/carpentry-services\.html">/);
  assert.match(carpentryHtml, /<meta property="og:locale" content="en_IN">/);
  assert.match(carpentryHtml, /<meta name="twitter:card" content="summary_large_image">/);

  // Single H1, active Services nav + active Carpentry Services dropdown link, 3-level breadcrumb
  const h1Matches = carpentryHtml.match(/<h1\b/g) || [];
  assert.equal(h1Matches.length, 1, `Expected exactly 1 <h1>, found ${h1Matches.length}`);
  assert.match(carpentryHtml, /c-nav-desktop__trigger is-active/);
  assert.match(carpentryHtml, /data-nav="carpentry-services" aria-current="page"/);
  assert.match(carpentryHtml, /aria-label="Breadcrumb"/);
  assert.match(carpentryHtml, /<a class="c-breadcrumb__link" href="index\.html">Home<\/a>/);
  assert.match(carpentryHtml, /<a class="c-breadcrumb__link" href="services\.html">Services<\/a>/);
  assert.match(carpentryHtml, /<span class="c-breadcrumb__current" aria-current="page">Carpentry Services<\/span>/);
});

test('carpentry-services.html structured data includes valid Service, 3-level BreadcrumbList, and synced FAQPage JSON-LD', () => {
  const ldBlocks = Array.from(
    carpentryHtml.matchAll(/<script type="application\/ld\+json">([\s\S]*?)<\/script>/g)
  ).map((m) => JSON.parse(m[1]));

  assert.equal(ldBlocks.length, 3, 'Expected Service + BreadcrumbList + FAQPage JSON-LD blocks');

  const serviceSchema = ldBlocks.find((b) => b['@type'] === 'Service');
  assert.ok(serviceSchema, 'Missing Service JSON-LD');
  assert.equal(serviceSchema.serviceType, 'Carpentry Services');
  assert.equal(serviceSchema.url, 'https://dgmfacilityservices.com/carpentry-services.html');
  assert.equal(serviceSchema.areaServed?.name, 'Chennai');
  assert.equal(serviceSchema.provider?.name, 'DGM Facility Services');

  const breadcrumb = ldBlocks.find((b) => b['@type'] === 'BreadcrumbList');
  assert.ok(breadcrumb, 'Missing BreadcrumbList JSON-LD');
  assert.equal(breadcrumb.itemListElement.length, 3);
  assert.equal(breadcrumb.itemListElement[0].name, 'Home');
  assert.equal(breadcrumb.itemListElement[1].name, 'Services');
  assert.equal(breadcrumb.itemListElement[1].item, 'https://dgmfacilityservices.com/services.html');
  assert.equal(breadcrumb.itemListElement[2].name, 'Carpentry Services');
  assert.equal(breadcrumb.itemListElement[2].item, 'https://dgmfacilityservices.com/carpentry-services.html');

  const faq = ldBlocks.find((b) => b['@type'] === 'FAQPage');
  assert.ok(faq, 'Missing FAQPage JSON-LD');
  assert.equal(faq.mainEntity.length, 5);
  for (const item of faq.mainEntity) {
    assert.ok(carpentryHtml.includes(item.name), `FAQ JSON-LD question missing from HTML: ${item.name}`);
    assert.ok(carpentryHtml.includes(item.acceptedAnswer.text), `FAQ JSON-LD answer missing from HTML: ${item.acceptedAnswer.text}`);
  }
});

test('carpentry-services.html covers all 8 carpentry work types, 5 common requirements + 6-point safety advisory, 4-stage approach, and exact related service links', () => {
  const scopeCards = carpentryHtml.match(/<li class="c-scope-card">/g) || [];
  assert.equal(scopeCards.length, 8, `Expected 8 carpentry scope cards, found ${scopeCards.length}`);

  for (const topic of [
    'Door Repair and Adjustment',
    'Door Lock and Handle Fitting',
    'Cabinet and Cupboard Repairs',
    'Drawer and Hinge Maintenance',
    'Shelf and Storage Fitting',
    'Furniture Repair and Adjustment',
    'Window and Wooden Fixture Maintenance',
    'General Woodwork and Minor Carpentry Repairs',
  ]) {
    assert.ok(carpentryHtml.includes(topic), `Missing carpentry category: ${topic}`);
  }

  // Scope clarification distinguishing general carpentry from structural repairs & electrical work
  assert.match(carpentryHtml, /Scope Clarification/i);
  assert.match(carpentryHtml, /structural timber engineering/i);
  assert.match(carpentryHtml, /Structural Repairs/);
  assert.match(carpentryHtml, /Electrical Services/);

  // Residential, commercial, 5 common carpentry requirements, and 6-point safety advisory
  for (const segment of [
    'Independent Houses',
    'Apartments',
    'Residential Associations',
    'Offices',
    'Commercial Properties',
    'Building Managers',
  ]) {
    assert.ok(carpentryHtml.includes(segment), `Missing customer segment: ${segment}`);
  }

  const situationCards = carpentryHtml.match(/<li class="c-situation-card\b/g) || [];
  assert.equal(situationCards.length, 5, `Expected 5 common carpentry requirement cards, found ${situationCards.length}`);
  for (const sit of [
    'Loose Door Hinges or Handles',
    'Doors That Do Not Close Properly',
    'Cabinet Doors or Drawers Needing Adjustment',
    'Loose Shelves and Storage Fixtures',
    'Worn Furniture Fittings and Minor Wooden Fixture Damage',
  ]) {
    assert.ok(carpentryHtml.includes(sit), `Missing common carpentry requirement: ${sit}`);
  }

  assert.match(carpentryHtml, /Carpentry Safety Advisory/i);
  assert.match(carpentryHtml, /Keep children safely away/i);
  assert.match(carpentryHtml, /Do not operate power tools without proper training/i);
  assert.match(carpentryHtml, /Keep hands well away from cutting and drilling areas/i);
  assert.match(carpentryHtml, /workpieces are properly secured/i);
  assert.match(carpentryHtml, /concealed electrical wiring and plumbing lines before drilling/i);
  assert.match(carpentryHtml, /safely stored immediately after work/i);
  assert.match(carpentryHtml, /role="note"/);

  // 4-step realistic DGM Service Approach
  const steps = carpentryHtml.match(/<li class="c-process-step">/g) || [];
  assert.equal(steps.length, 4, `Expected 4 DGM Service Approach steps, found ${steps.length}`);
  for (const stage of [
    'Share the Requirement',
    'Discuss the Fixture and Repair Scope',
    'Coordinate the Agreed Work',
    'Review the Completed Scope',
  ]) {
    assert.ok(carpentryHtml.includes(stage), `Missing DGM Service Approach stage: ${stage}`);
  }

  // 4 related service cards with exact Prompt 14 approved URLs
  const relatedCards = carpentryHtml.match(/<li class="c-related-card">/g) || [];
  assert.equal(relatedCards.length, 4, `Expected 4 related service cards, found ${relatedCards.length}`);
  for (const rel of RELATED_SERVICES) {
    assert.ok(carpentryHtml.includes(rel.name), `Missing related service: ${rel.name}`);
    assert.ok(carpentryHtml.includes(`href="${rel.href}"`), `Missing related service href: ${rel.href}`);
    assert.ok(carpentryHtml.includes(`src="${rel.img}"`), `Missing related service image: ${rel.img}`);
  }

  for (const route of ['/index.html', '/services.html', '/residential.html', '/commercial.html', '/maintenance-contracts.html', '/contact.html']) {
    assert.ok(carpentryHtml.includes(`href="${route}"`), `Missing internal route: ${route}`);
  }
});

test('all referenced local CSS, JS, and distinct carpentry image assets exist on disk with proper LCP and lazy loading', () => {
  const stylesheets = [
    'assets/css/root.css',
    'assets/css/global.css',
    'assets/css/components.css',
    'assets/css/pages/carpentry-services.css',
  ];
  let prevIdx = -1;
  for (const href of stylesheets) {
    const idx = carpentryHtml.indexOf(`href="${href}"`);
    assert.ok(idx > prevIdx, `Stylesheet out of order or missing: ${href}`);
    prevIdx = idx;
  }

  // Must use fresh carpentry visuals, never reusing prior page hero images
  assert.ok(carpentryHtml.includes('dgm-carpentry-hero-door-hinge'));
  assert.ok(carpentryHtml.includes('dgm-carpentry-residential-chennai'));
  assert.ok(carpentryHtml.includes('dgm-carpentry-commercial-office'));
  assert.doesNotMatch(carpentryHtml, /dgm-hero-facility-team/);
  assert.doesNotMatch(carpentryHtml, /dgm-about-hero-property/);
  assert.doesNotMatch(carpentryHtml, /dgm-services-hero-chennai/);
  assert.doesNotMatch(carpentryHtml, /dgm-electrical-hero-distribution-board/);
  assert.doesNotMatch(carpentryHtml, /dgm-plumbing-hero-fittings/);
  assert.doesNotMatch(carpentryHtml, /dgm-ac-hero-unit/);
  assert.doesNotMatch(carpentryHtml, /dgm-deep-cleaning-hero-kitchen/);
  assert.doesNotMatch(carpentryHtml, /dgm-pest-control-hero-inspection/);
  assert.doesNotMatch(carpentryHtml, /dgm-painting-hero-interior/);

  const assetRefs = new Set();
  for (const match of carpentryHtml.matchAll(/(?:src|href)="((?:assets|css|js)\/[^"#?]+)"/g)) {
    assetRefs.add(match[1]);
  }
  for (const match of carpentryHtml.matchAll(/srcset="([^"]+)"/g)) {
    for (const part of match[1].split(',')) {
      const url = part.trim().split(/\s+/)[0];
      if (url.startsWith('assets/')) assetRefs.add(url);
    }
  }

  assert.ok(assetRefs.size >= 17, `Expected >= 17 local asset references, got ${assetRefs.size}`);
  for (const ref of assetRefs) {
    const diskPath = path.join(PUBLIC_DIR, decodeURIComponent(ref.replace(/^\//, '')));
    assert.ok(fs.existsSync(diskPath), `Referenced asset missing on disk: ${ref}`);
    assert.ok(fs.statSync(diskPath).size > 0, `Referenced asset is empty: ${ref}`);
  }

  assert.match(carpentryHtml, /class="c-inner-banner__bg[^"]*"[\s\S]*?loading="eager"[\s\S]*?fetchpriority="high"/);

  for (const imgTag of carpentryHtml.match(/<img\b[^>]*>/g) || []) {
    assert.match(imgTag, /\bwidth="\d+"/, `Missing width on img: ${imgTag}`);
    assert.match(imgTag, /\bheight="\d+"/, `Missing height on img: ${imgTag}`);
    assert.match(imgTag, /\balt="[^"]+"/, `Missing descriptive alt on img: ${imgTag}`);
  }
});

test('carpentry-services.html strictly enforces factual boundaries, zero hardware-brand/warranty/SLA claims, zero PHP, and zero inline styles', () => {
  assert.ok(carpentryHtml.includes('DGM Facility Services'));
  assert.ok(carpentryHtml.includes('Doorstep General Maintenance'));
  assert.ok(carpentryHtml.includes('Quality Work. Every Time.'));
  assert.ok(carpentryHtml.includes('dgmfacilityservices@gmail.com'));
  assert.doesNotMatch(carpentryHtml, /<\?php/i, 'Zero PHP allowed in HTML');
  assert.doesNotMatch(carpentryHtml, /\sstyle="/i, 'Zero inline styles allowed');
  assert.doesNotMatch(carpentryHtml, /\son(click|load|submit|change|mouseover)=/i, 'Zero inline JS handlers allowed');
  assert.doesNotMatch(carpentryHtml, /href="tel:/i, 'Unconfirmed tel: link prohibited');
  assert.doesNotMatch(carpentryHtml, /wa\.me/i, 'Unconfirmed WhatsApp link prohibited');
  assert.doesNotMatch(carpentryHtml, /Managed by Certified Professionals/i, 'Embargoed certification phrase prohibited');
  assert.doesNotMatch(
    carpentryHtml,
    /\b(Hettich|Hafele|Godrej|Greenply|CenturyPly|Ebco|Dorset|Europa|Yale|authorised dealer|authorized dealer|master carpenter|custom furniture design|guaranteed completion|lifetime warranty)\b/i,
    'Unverified wood/hardware brands, dealer status, custom design claims, or warranty claims prohibited'
  );
  assert.doesNotMatch(
    carpentryHtml,
    /\b(24x7|24\/7|same[- ]day guarantee|30[- ]minute|1[- ]hour response|ISO \d+|warranty)\b/i,
    'Unconfirmed SLA, certification, or warranty claims prohibited'
  );
  assert.doesNotMatch(carpentryHtml, /\b\d+\+\s*(years|clients|projects|technicians|employees)\b/i, 'Fabricated counts/years prohibited');
  assert.doesNotMatch(carpentryHtml, /(₹|Rs\.?)\s*\d+/i, 'Unconfirmed pricing prohibited');
  assert.ok(carpentryHtml.includes('Not a completed client project photograph'), 'Service visuals must disclose illustrative status');
});
