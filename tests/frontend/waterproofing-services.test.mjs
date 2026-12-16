import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

import { buildProject } from '../helpers/build-project.mjs';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const PROJECT_ROOT = path.resolve(__dirname, '../..');
const PUBLIC_DIR = path.join(PROJECT_ROOT, 'dist');
const WATERPROOFING_PATH = path.join(PUBLIC_DIR, 'waterproofing-services.html');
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
];

const RELATED_SERVICES = [
  { name: 'Plumbing Services', href: 'plumbing-services.html', img: 'assets/images/services/dgm-service-plumbing-800w.svg' },
  { name: 'Painting Services', href: 'painting-services.html', img: 'assets/images/services/dgm-service-painting-800w.svg' },
  { name: 'Structural Repairs', href: '/structural-repairs.html', img: 'assets/images/services/dgm-service-structural-repairs-800w.svg' },
  { name: 'Deep Cleaning', href: '/deep-cleaning.html', img: 'assets/images/services/dgm-service-deep-cleaning-800w.svg' },
];

let waterproofingHtml = '';
let priorPagesHtml = [];

test.before(() => {
  buildProject({ projectRoot: PROJECT_ROOT, includeFixtures: true });
  waterproofingHtml = fs.readFileSync(WATERPROOFING_PATH, 'utf8');
  priorPagesHtml = PRIOR_PAGE_PATHS.map((p) => fs.readFileSync(p, 'utf8'));
});

test('waterproofing-services.html has exact unique SEO metadata distinct from all 11 prior pages, canonical URL, 3-level breadcrumb, and single H1', () => {
  const getTitle = (html) => html.match(/<title>([^<]+)<\/title>/)?.[1];
  const getDesc = (html) => html.match(/<meta name="description" content="([^"]+)">/)?.[1];

  const pageTitle = getTitle(waterproofingHtml);
  assert.equal(pageTitle, 'Waterproofing Services in Chennai | DGM Facility Services');
  for (const priorHtml of priorPagesHtml) {
    assert.notEqual(pageTitle, getTitle(priorHtml));
  }

  const pageDesc = getDesc(waterproofingHtml);
  assert.ok(pageDesc, 'Missing meta description on waterproofing-services.html');
  assert.ok(pageDesc.length >= 120 && pageDesc.length <= 165, `Meta description length out of range: ${pageDesc.length}`);
  for (const priorHtml of priorPagesHtml) {
    assert.notEqual(pageDesc, getDesc(priorHtml));
  }

  assert.match(waterproofingHtml, /<meta name="robots" content="index, follow">/);
  assert.match(waterproofingHtml, /<link rel="canonical" href="https:\/\/dgmfacilityservices\.com\/waterproofing-services\.html">/);
  assert.match(waterproofingHtml, /<meta property="og:url" content="https:\/\/dgmfacilityservices\.com\/waterproofing-services\.html">/);
  assert.match(waterproofingHtml, /<meta property="og:locale" content="en_IN">/);
  assert.match(waterproofingHtml, /<meta name="twitter:card" content="summary_large_image">/);

  // Single H1, active Services nav + active Waterproofing Services dropdown link, 3-level breadcrumb
  const h1Matches = waterproofingHtml.match(/<h1\b/g) || [];
  assert.equal(h1Matches.length, 1, `Expected exactly 1 <h1>, found ${h1Matches.length}`);
  assert.match(waterproofingHtml, /c-nav-desktop__trigger is-active/);
  assert.match(waterproofingHtml, /data-nav="waterproofing-services" aria-current="page"/);
  assert.match(waterproofingHtml, /aria-label="Breadcrumb"/);
  assert.match(waterproofingHtml, /<a class="c-breadcrumb__link" href="index\.html">Home<\/a>/);
  assert.match(waterproofingHtml, /<a class="c-breadcrumb__link" href="services\.html">Services<\/a>/);
  assert.match(waterproofingHtml, /<span class="c-breadcrumb__current" aria-current="page">Waterproofing Services<\/span>/);
});

test('waterproofing-services.html structured data includes valid Service, 3-level BreadcrumbList, and synced FAQPage JSON-LD', () => {
  const ldBlocks = Array.from(
    waterproofingHtml.matchAll(/<script type="application\/ld\+json">([\s\S]*?)<\/script>/g)
  ).map((m) => JSON.parse(m[1]));

  assert.equal(ldBlocks.length, 3, 'Expected Service + BreadcrumbList + FAQPage JSON-LD blocks');

  const serviceSchema = ldBlocks.find((b) => b['@type'] === 'Service');
  assert.ok(serviceSchema, 'Missing Service JSON-LD');
  assert.equal(serviceSchema.serviceType, 'Waterproofing Services');
  assert.equal(serviceSchema.url, 'https://dgmfacilityservices.com/waterproofing-services.html');
  assert.equal(serviceSchema.areaServed?.name, 'Chennai');
  assert.equal(serviceSchema.provider?.name, 'DGM Facility Services');

  const breadcrumb = ldBlocks.find((b) => b['@type'] === 'BreadcrumbList');
  assert.ok(breadcrumb, 'Missing BreadcrumbList JSON-LD');
  assert.equal(breadcrumb.itemListElement.length, 3);
  assert.equal(breadcrumb.itemListElement[0].name, 'Home');
  assert.equal(breadcrumb.itemListElement[1].name, 'Services');
  assert.equal(breadcrumb.itemListElement[1].item, 'https://dgmfacilityservices.com/services.html');
  assert.equal(breadcrumb.itemListElement[2].name, 'Waterproofing Services');
  assert.equal(breadcrumb.itemListElement[2].item, 'https://dgmfacilityservices.com/waterproofing-services.html');

  const faq = ldBlocks.find((b) => b['@type'] === 'FAQPage');
  assert.ok(faq, 'Missing FAQPage JSON-LD');
  assert.equal(faq.mainEntity.length, 5);
  for (const item of faq.mainEntity) {
    assert.ok(waterproofingHtml.includes(item.name), `FAQ JSON-LD question missing from HTML: ${item.name}`);
    assert.ok(waterproofingHtml.includes(item.acceptedAnswer.text), `FAQ JSON-LD answer missing from HTML: ${item.acceptedAnswer.text}`);
  }
});

test('waterproofing-services.html covers all 8 enquiry categories, 5 visible signs + 6-point Waterproofing Safety Advisory, 4-stage approach, and exact 4 related service links', () => {
  const scopeCards = waterproofingHtml.match(/<li class="c-scope-card">/g) || [];
  assert.equal(scopeCards.length, 8, `Expected 8 waterproofing enquiry cards, found ${scopeCards.length}`);

  for (const topic of [
    'Terrace and Roof Leakage Concerns',
    'Bathroom and Toilet Seepage',
    'Balcony and Utility Area Leakage',
    'External Wall Dampness and Water Seepage',
    'Ceiling Damp Patches and Water Stains',
    'Window and Door Perimeter Leakage',
    'Plumbing-Related Water Seepage Coordination',
    'General Waterproofing Inspection and Repair Scope Discussion',
  ]) {
    assert.ok(waterproofingHtml.includes(topic), `Missing waterproofing enquiry category: ${topic}`);
  }

  // Prominent scope & assessment limitation boundaries
  assert.match(waterproofingHtml, /Important Scope &amp; Assessment Limitation/i);
  assert.match(waterproofingHtml, /Not every damp patch is caused by failed waterproofing/i);
  assert.match(waterproofingHtml, /excludes specialist industrial waterproofing, high-rise rope access, swimming-pool treatment, and below-ground engineering/i);

  // Residential, commercial, 5 visible seepage signs, and 6-point Waterproofing Safety Advisory
  for (const segment of [
    'Independent Houses',
    'Apartments',
    'Residential Associations',
    'Offices',
    'Commercial Properties',
    'Building Managers',
  ]) {
    assert.ok(waterproofingHtml.includes(segment), `Missing customer segment: ${segment}`);
  }

  const situationCards = waterproofingHtml.match(/<li class="c-situation-card\b/g) || [];
  assert.equal(situationCards.length, 5, `Expected 5 visible water seepage sign cards, found ${situationCards.length}`);
  for (const sign of [
    'Damp Patches on Walls or Ceilings',
    'Persistent Water Stains or Salt Efflorescence',
    'Peeling Paint or Bubbling Plaster Near Wet Areas',
    'Standing Water or Slow Drainage on Terraces &amp; Balconies',
    'Dampness Around Window &amp; Door Perimeters',
  ]) {
    assert.ok(waterproofingHtml.includes(sign), `Missing visible water seepage sign: ${sign}`);
  }

  assert.match(waterproofingHtml, /Waterproofing Safety Advisory/i);
  assert.match(waterproofingHtml, /Assess the source of water ingress before selecting any repair approach/i);
  assert.match(waterproofingHtml, /Painting over dampness or covering visible stains does not necessarily resolve the underlying water source/i);
  assert.match(waterproofingHtml, /Electrical fittings, wiring, and water ingress create serious hazards/i);
  assert.match(waterproofingHtml, /Never attempt unprotected roof or terrace access, unsafe heights, or DIY waterproofing application/i);
  assert.match(waterproofingHtml, /Do not mix chemicals or apply unknown waterproofing products/i);
  assert.match(waterproofingHtml, /waterproofing is not a structural repair solution/i);
  assert.match(waterproofingHtml, /role="note"/);

  // 4-step realistic DGM Service Approach
  const steps = waterproofingHtml.match(/<li class="c-process-step">/g) || [];
  assert.equal(steps.length, 4, `Expected 4 DGM Service Approach steps, found ${steps.length}`);
  for (const stage of [
    'Share the Visible Leakage or Dampness Concern',
    'Discuss the Property and Affected Area',
    'Assess and Confirm the Appropriate Repair Scope',
    'Coordinate the Agreed Maintenance Work',
  ]) {
    assert.ok(waterproofingHtml.includes(stage), `Missing DGM Service Approach stage: ${stage}`);
  }

  // 4 related service cards with exact Prompt 16 approved URLs
  const relatedCards = waterproofingHtml.match(/<li class="c-related-card">/g) || [];
  assert.equal(relatedCards.length, 4, `Expected 4 related service cards, found ${relatedCards.length}`);
  for (const rel of RELATED_SERVICES) {
    assert.ok(waterproofingHtml.includes(rel.name), `Missing related service: ${rel.name}`);
    assert.ok(waterproofingHtml.includes(`href="${rel.href}"`), `Missing related service href: ${rel.href}`);
    assert.ok(waterproofingHtml.includes(`src="${rel.img}"`), `Missing related service image: ${rel.img}`);
  }

  for (const route of ['/index.html', '/services.html', '/residential.html', '/commercial.html', '/maintenance-contracts.html', '/contact.html']) {
    assert.ok(waterproofingHtml.includes(`href="${route}"`), `Missing internal route: ${route}`);
  }
});

test('all referenced local CSS, JS, and distinct waterproofing image assets exist on disk with proper LCP and lazy loading', () => {
  const stylesheets = [
    'assets/css/root.css',
    'assets/css/global.css',
    'assets/css/components.css',
    'assets/css/pages/waterproofing-services.css',
  ];
  let prevIdx = -1;
  for (const href of stylesheets) {
    const idx = waterproofingHtml.indexOf(`href="${href}"`);
    assert.ok(idx > prevIdx, `Stylesheet out of order or missing: ${href}`);
    prevIdx = idx;
  }

  // Must use fresh waterproofing visuals, never reusing prior page hero images
  assert.ok(waterproofingHtml.includes('dgm-waterproofing-hero-terrace'));
  assert.ok(waterproofingHtml.includes('dgm-waterproofing-residential-chennai'));
  assert.ok(waterproofingHtml.includes('dgm-waterproofing-commercial-office'));
  assert.doesNotMatch(waterproofingHtml, /dgm-hero-facility-team/);
  assert.doesNotMatch(waterproofingHtml, /dgm-about-hero-property/);
  assert.doesNotMatch(waterproofingHtml, /dgm-services-hero-chennai/);
  assert.doesNotMatch(waterproofingHtml, /dgm-electrical-hero-distribution-board/);
  assert.doesNotMatch(waterproofingHtml, /dgm-plumbing-hero-fittings/);
  assert.doesNotMatch(waterproofingHtml, /dgm-ac-hero-unit/);
  assert.doesNotMatch(waterproofingHtml, /dgm-deep-cleaning-hero-kitchen/);
  assert.doesNotMatch(waterproofingHtml, /dgm-pest-control-hero-inspection/);
  assert.doesNotMatch(waterproofingHtml, /dgm-painting-hero-interior/);
  assert.doesNotMatch(waterproofingHtml, /dgm-carpentry-hero-door-hinge/);
  assert.doesNotMatch(waterproofingHtml, /dgm-structural-hero-wall-inspection/);

  const assetRefs = new Set();
  for (const match of waterproofingHtml.matchAll(/(?:src|href)="((?:assets|css|js)\/[^"#?]+)"/g)) {
    assetRefs.add(match[1]);
  }
  for (const match of waterproofingHtml.matchAll(/srcset="([^"]+)"/g)) {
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

  assert.match(waterproofingHtml, /class="c-inner-banner__bg[^"]*"[\s\S]*?loading="eager"[\s\S]*?fetchpriority="high"/);

  for (const imgTag of waterproofingHtml.match(/<img\b[^>]*>/g) || []) {
    assert.match(imgTag, /\bwidth="\d+"/, `Missing width on img: ${imgTag}`);
    assert.match(imgTag, /\bheight="\d+"/, `Missing height on img: ${imgTag}`);
    assert.match(imgTag, /\balt="[^"]+"/, `Missing descriptive alt on img: ${imgTag}`);
  }
});

test('waterproofing-services.html strictly enforces factual boundaries, zero waterproofing brand/guarantee/warranty/certification claims, zero PHP, and zero inline styles', () => {
  assert.ok(waterproofingHtml.includes('DGM Facility Services'));
  assert.ok(waterproofingHtml.includes('Doorstep General Maintenance'));
  assert.ok(waterproofingHtml.includes('Quality Work. Every Time.'));
  assert.ok(waterproofingHtml.includes('dgmfacilityservices@gmail.com'));
  assert.doesNotMatch(waterproofingHtml, /<\?php/i, 'Zero PHP allowed in HTML');
  assert.doesNotMatch(waterproofingHtml, /\sstyle="/i, 'Zero inline styles allowed');
  assert.doesNotMatch(waterproofingHtml, /\son(click|load|submit|change|mouseover)=/i, 'Zero inline JS handlers allowed');
  assert.doesNotMatch(waterproofingHtml, /href="tel:/i, 'Unconfirmed tel: link prohibited');
  assert.doesNotMatch(waterproofingHtml, /wa\.me/i, 'Unconfirmed WhatsApp link prohibited');
  assert.doesNotMatch(waterproofingHtml, /Managed by Certified Professionals/i, 'Embargoed certification phrase prohibited');
  assert.doesNotMatch(
    waterproofingHtml,
    /\b(Dr\.?\s*Fixit|Fosroc|Sika|Pidilite|SmartCare|MYK\s+Laticrete|Weber|Asian\s+Paints|Berger|CICO|Roff)\b/i,
    'Unconfirmed waterproofing product brand claims prohibited'
  );
  assert.doesNotMatch(
    waterproofingHtml,
    /\b(100%\s*waterproof|leak[- ]proof\s*guarantee|guaranteed\s*(results|outcomes|leak|waterproofing|completion)|authorized\s*applicator|certified\s*applicator|\d+[- ]year\s*(warranty|guarantee|lifespan))\b/i,
    'Unverified waterproofing guarantee, lifespan, or applicator certification claims prohibited'
  );
  assert.doesNotMatch(
    waterproofingHtml,
    /\b(24x7|24\/7|same[- ]day guarantee|30[- ]minute|1[- ]hour response|ISO \d+|warranty)\b/i,
    'Unconfirmed SLA, certification, or warranty claims prohibited'
  );
  assert.doesNotMatch(waterproofingHtml, /\b\d+\+\s*(years|clients|projects|technicians|employees)\b/i, 'Fabricated counts/years prohibited');
  assert.doesNotMatch(waterproofingHtml, /(₹|Rs\.?)\s*\d+/i, 'Unconfirmed pricing prohibited');
  assert.ok(waterproofingHtml.includes('Not a completed client project photograph'), 'Service visuals must disclose illustrative status');
});
