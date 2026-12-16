import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

import { buildProject } from '../helpers/build-project.mjs';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const PROJECT_ROOT = path.resolve(__dirname, '../..');
const PUBLIC_DIR = path.join(PROJECT_ROOT, 'dist');
const DEEP_CLEANING_PATH = path.join(PUBLIC_DIR, 'deep-cleaning.html');
const INDEX_PATH = path.join(PUBLIC_DIR, 'index.html');
const ABOUT_PATH = path.join(PUBLIC_DIR, 'about.html');
const SERVICES_PATH = path.join(PUBLIC_DIR, 'services.html');
const ELECTRICAL_PATH = path.join(PUBLIC_DIR, 'electrical-services.html');
const PLUMBING_PATH = path.join(PUBLIC_DIR, 'plumbing-services.html');
const AC_PATH = path.join(PUBLIC_DIR, 'ac-services.html');

const RELATED_SERVICES = [
  { name: 'Plumbing Services', href: 'plumbing-services.html', img: 'assets/images/services/dgm-service-plumbing-800w.svg' },
  { name: 'Pest Control Services', href: 'pest-control-services.html', img: 'assets/images/services/dgm-service-pest-control-800w.svg' },
  { name: 'Painting Services', href: 'painting-services.html', img: 'assets/images/services/dgm-service-painting-800w.svg' },
  { name: 'Electrical Services', href: 'electrical-services.html', img: 'assets/images/services/dgm-service-electrical-800w.svg' },
];

let cleaningHtml = '';
let priorPagesHtml = [];

test.before(() => {
  buildProject({ projectRoot: PROJECT_ROOT, includeFixtures: true });
  cleaningHtml = fs.readFileSync(DEEP_CLEANING_PATH, 'utf8');
  priorPagesHtml = [
    INDEX_PATH,
    ABOUT_PATH,
    SERVICES_PATH,
    ELECTRICAL_PATH,
    PLUMBING_PATH,
    AC_PATH,
  ].map((p) => fs.readFileSync(p, 'utf8'));
});

test('deep-cleaning.html has exact unique SEO metadata distinct from all prior pages, canonical URL, 3-level breadcrumb, and single H1', () => {
  const getTitle = (html) => html.match(/<title>([^<]+)<\/title>/)?.[1];
  const getDesc = (html) => html.match(/<meta name="description" content="([^"]+)">/)?.[1];

  const pageTitle = getTitle(cleaningHtml);
  assert.equal(pageTitle, 'Deep Cleaning Services in Chennai | DGM Facility Services');
  for (const priorHtml of priorPagesHtml) {
    assert.notEqual(pageTitle, getTitle(priorHtml));
  }

  const pageDesc = getDesc(cleaningHtml);
  assert.ok(pageDesc, 'Missing meta description on deep-cleaning.html');
  assert.ok(pageDesc.length >= 120 && pageDesc.length <= 165, `Meta description length out of range: ${pageDesc.length}`);
  for (const priorHtml of priorPagesHtml) {
    assert.notEqual(pageDesc, getDesc(priorHtml));
  }

  assert.match(cleaningHtml, /<meta name="robots" content="index, follow">/);
  assert.match(cleaningHtml, /<link rel="canonical" href="https:\/\/dgmfacilityservices\.com\/deep-cleaning\.html">/);
  assert.match(cleaningHtml, /<meta property="og:url" content="https:\/\/dgmfacilityservices\.com\/deep-cleaning\.html">/);
  assert.match(cleaningHtml, /<meta property="og:locale" content="en_IN">/);
  assert.match(cleaningHtml, /<meta name="twitter:card" content="summary_large_image">/);

  // Single H1, active Services nav + active Deep Cleaning dropdown link, 3-level breadcrumb
  const h1Matches = cleaningHtml.match(/<h1\b/g) || [];
  assert.equal(h1Matches.length, 1, `Expected exactly 1 <h1>, found ${h1Matches.length}`);
  assert.match(cleaningHtml, /c-nav-desktop__trigger is-active/);
  assert.match(cleaningHtml, /data-nav="deep-cleaning" aria-current="page"/);
  assert.match(cleaningHtml, /aria-label="Breadcrumb"/);
  assert.match(cleaningHtml, /<a class="c-breadcrumb__link" href="index\.html">Home<\/a>/);
  assert.match(cleaningHtml, /<a class="c-breadcrumb__link" href="services\.html">Services<\/a>/);
  assert.match(cleaningHtml, /<span class="c-breadcrumb__current" aria-current="page">Deep Cleaning<\/span>/);
});

test('deep-cleaning.html structured data includes valid Service, 3-level BreadcrumbList, and synced FAQPage JSON-LD', () => {
  const ldBlocks = Array.from(
    cleaningHtml.matchAll(/<script type="application\/ld\+json">([\s\S]*?)<\/script>/g)
  ).map((m) => JSON.parse(m[1]));

  assert.equal(ldBlocks.length, 3, 'Expected Service + BreadcrumbList + FAQPage JSON-LD blocks');

  const serviceSchema = ldBlocks.find((b) => b['@type'] === 'Service');
  assert.ok(serviceSchema, 'Missing Service JSON-LD');
  assert.equal(serviceSchema.serviceType, 'Deep Cleaning');
  assert.equal(serviceSchema.url, 'https://dgmfacilityservices.com/deep-cleaning.html');
  assert.equal(serviceSchema.areaServed?.name, 'Chennai');
  assert.equal(serviceSchema.provider?.name, 'DGM Facility Services');

  const breadcrumb = ldBlocks.find((b) => b['@type'] === 'BreadcrumbList');
  assert.ok(breadcrumb, 'Missing BreadcrumbList JSON-LD');
  assert.equal(breadcrumb.itemListElement.length, 3);
  assert.equal(breadcrumb.itemListElement[0].name, 'Home');
  assert.equal(breadcrumb.itemListElement[1].name, 'Services');
  assert.equal(breadcrumb.itemListElement[1].item, 'https://dgmfacilityservices.com/services.html');
  assert.equal(breadcrumb.itemListElement[2].name, 'Deep Cleaning');
  assert.equal(breadcrumb.itemListElement[2].item, 'https://dgmfacilityservices.com/deep-cleaning.html');

  const faq = ldBlocks.find((b) => b['@type'] === 'FAQPage');
  assert.ok(faq, 'Missing FAQPage JSON-LD');
  assert.equal(faq.mainEntity.length, 5);
  for (const item of faq.mainEntity) {
    assert.ok(cleaningHtml.includes(item.name), `FAQ JSON-LD question missing from HTML: ${item.name}`);
    assert.ok(cleaningHtml.includes(item.acceptedAnswer.text), `FAQ JSON-LD answer missing from HTML: ${item.acceptedAnswer.text}`);
  }
});

test('deep-cleaning.html covers all 8 deep cleaning types, 5 common requirements + cleaning safety advisory, 4-stage approach, and exact related service links', () => {
  const scopeCards = cleaningHtml.match(/<li class="c-scope-card">/g) || [];
  assert.equal(scopeCards.length, 8, `Expected 8 deep cleaning scope cards, found ${scopeCards.length}`);

  for (const topic of [
    'Full Home Deep Cleaning',
    'Kitchen Deep Cleaning',
    'Bathroom and Toilet Deep Cleaning',
    'Floor and Surface Cleaning',
    'Window and Glass Surface Cleaning',
    'Bedroom and Living Area Cleaning',
    'Office and Commercial Space Cleaning',
    'Common Area Cleaning',
  ]) {
    assert.ok(cleaningHtml.includes(topic), `Missing deep cleaning category: ${topic}`);
  }

  // Residential, commercial, 5 common cleaning situations, and chemical/ventilation safety advisory
  assert.ok(cleaningHtml.includes('Independent Houses'));
  assert.ok(cleaningHtml.includes('Apartments'));
  assert.ok(cleaningHtml.includes('Residential Associations'));
  assert.ok(cleaningHtml.includes('Offices'));
  assert.ok(cleaningHtml.includes('Commercial Properties'));
  assert.ok(cleaningHtml.includes('Shared Building Spaces'));
  assert.ok(cleaningHtml.includes('Building Managers'));

  const situationCards = cleaningHtml.match(/<li class="c-situation-card\b/g) || [];
  assert.equal(situationCards.length, 5, `Expected 5 common cleaning situation cards, found ${situationCards.length}`);
  for (const sit of [
    'Dust and Dirt Accumulation',
    'Kitchen Grease and Surface Residue',
    'Bathroom and Washroom Cleaning Requirements',
    'Floor and Frequently Used Surface Cleaning',
    'Periodic Deep Cleaning for Occupied Properties',
  ]) {
    assert.ok(cleaningHtml.includes(sit), `Missing common cleaning situation: ${sit}`);
  }

  assert.match(cleaningHtml, /Safety Advisory: Household &amp; Workplace Cleaning Precautions/i);
  assert.match(cleaningHtml, /children and pets/i);
  assert.match(cleaningHtml, /never mix different cleaning chemicals/i);
  assert.match(cleaningHtml, /ventilation/i);
  assert.match(cleaningHtml, /role="note"/);

  // 4-step realistic DGM Service Approach
  const steps = cleaningHtml.match(/<li class="c-process-step">/g) || [];
  assert.equal(steps.length, 4, `Expected 4 DGM Service Approach steps, found ${steps.length}`);
  for (const stage of [
    'Share the Requirement',
    'Discuss the Requirement',
    'Coordinate Service',
    'Proceed to Agreed Scope',
  ]) {
    assert.ok(cleaningHtml.includes(stage), `Missing DGM Service Approach stage: ${stage}`);
  }

  // 4 related service cards with exact Prompt 11 approved URLs
  const relatedCards = cleaningHtml.match(/<li class="c-related-card">/g) || [];
  assert.equal(relatedCards.length, 4, `Expected 4 related service cards, found ${relatedCards.length}`);
  for (const rel of RELATED_SERVICES) {
    assert.ok(cleaningHtml.includes(rel.name), `Missing related service: ${rel.name}`);
    assert.ok(cleaningHtml.includes(`href="${rel.href}"`), `Missing related service href: ${rel.href}`);
    assert.ok(cleaningHtml.includes(`src="${rel.img}"`), `Missing related service image: ${rel.img}`);
  }

  for (const route of ['/index.html', '/services.html', '/residential.html', '/commercial.html', '/maintenance-contracts.html', '/contact.html']) {
    assert.ok(cleaningHtml.includes(`href="${route}"`), `Missing internal route: ${route}`);
  }
});

test('all referenced local CSS, JS, and distinct deep cleaning image assets exist on disk with proper LCP and lazy loading', () => {
  const stylesheets = [
    'assets/css/root.css',
    'assets/css/global.css',
    'assets/css/components.css',
    'assets/css/pages/deep-cleaning.css',
  ];
  let prevIdx = -1;
  for (const href of stylesheets) {
    const idx = cleaningHtml.indexOf(`href="${href}"`);
    assert.ok(idx > prevIdx, `Stylesheet out of order or missing: ${href}`);
    prevIdx = idx;
  }

  // Must use fresh deep cleaning visuals, never reusing prior page hero images
  assert.ok(cleaningHtml.includes('dgm-deep-cleaning-hero-kitchen'));
  assert.ok(cleaningHtml.includes('dgm-deep-cleaning-residential-chennai'));
  assert.ok(cleaningHtml.includes('dgm-deep-cleaning-commercial-office'));
  assert.doesNotMatch(cleaningHtml, /dgm-hero-facility-team/);
  assert.doesNotMatch(cleaningHtml, /dgm-about-hero-property/);
  assert.doesNotMatch(cleaningHtml, /dgm-services-hero-chennai/);
  assert.doesNotMatch(cleaningHtml, /dgm-electrical-hero-distribution-board/);
  assert.doesNotMatch(cleaningHtml, /dgm-plumbing-hero-fittings/);
  assert.doesNotMatch(cleaningHtml, /dgm-ac-hero-unit/);

  const assetRefs = new Set();
  for (const match of cleaningHtml.matchAll(/(?:src|href)="((?:assets|css|js)\/[^"#?]+)"/g)) {
    assetRefs.add(match[1]);
  }
  for (const match of cleaningHtml.matchAll(/srcset="([^"]+)"/g)) {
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

  assert.match(cleaningHtml, /class="c-inner-banner__bg[^"]*"[\s\S]*?loading="eager"[\s\S]*?fetchpriority="high"/);

  for (const imgTag of cleaningHtml.match(/<img\b[^>]*>/g) || []) {
    assert.match(imgTag, /\bwidth="\d+"/, `Missing width on img: ${imgTag}`);
    assert.match(imgTag, /\bheight="\d+"/, `Missing height on img: ${imgTag}`);
    assert.match(imgTag, /\balt="[^"]+"/, `Missing descriptive alt on img: ${imgTag}`);
  }
});

test('deep-cleaning.html strictly enforces factual boundaries, zero unconfirmed sanitisation/biohazard claims, zero PHP, and zero inline styles', () => {
  assert.ok(cleaningHtml.includes('DGM Facility Services'));
  assert.ok(cleaningHtml.includes('Doorstep General Maintenance'));
  assert.ok(cleaningHtml.includes('Quality Work. Every Time.'));
  assert.ok(cleaningHtml.includes('dgmfacilityservices@gmail.com'));
  assert.doesNotMatch(cleaningHtml, /<\?php/i, 'Zero PHP allowed in HTML');
  assert.doesNotMatch(cleaningHtml, /\sstyle="/i, 'Zero inline styles allowed');
  assert.doesNotMatch(cleaningHtml, /\son(click|load|submit|change|mouseover)=/i, 'Zero inline JS handlers allowed');
  assert.doesNotMatch(cleaningHtml, /href="tel:/i, 'Unconfirmed tel: link prohibited');
  assert.doesNotMatch(cleaningHtml, /wa\.me/i, 'Unconfirmed WhatsApp link prohibited');
  assert.doesNotMatch(cleaningHtml, /Managed by Certified Professionals/i, 'Embargoed certification phrase prohibited');
  assert.doesNotMatch(cleaningHtml, /\b(hospital[- ]grade|100%\s*germ|99\.9%|sterilis|steriliz|disinfecting guarantee|sanitising guarantee|sanitizing guarantee|chemical[- ]free|biohazard|hazardous waste|facade cleaning)\b/i, 'Unverified sanitisation, biohazard, chemical-free, or high-rise facade claims prohibited');
  assert.doesNotMatch(cleaningHtml, /\b(24x7|24\/7|same[- ]day guarantee|30[- ]minute|1[- ]hour response|guaranteed completion)\b/i, 'Unconfirmed emergency/SLA promises prohibited');
  assert.doesNotMatch(cleaningHtml, /\b(ISO \d+|government[- ]certified|warranty)\b/i, 'Unverified certifications/warranties prohibited');
  assert.doesNotMatch(cleaningHtml, /\b\d+\+\s*(years|clients|projects|technicians|employees)\b/i, 'Fabricated counts/years prohibited');
  assert.doesNotMatch(cleaningHtml, /(₹|Rs\.?)\s*\d+/i, 'Unconfirmed pricing prohibited');
  assert.ok(cleaningHtml.includes('Not a completed client project photograph'), 'Service visuals must disclose illustrative status');
});
