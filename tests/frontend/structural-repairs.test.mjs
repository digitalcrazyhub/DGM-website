import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

import { buildProject } from '../helpers/build-project.mjs';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const PROJECT_ROOT = path.resolve(__dirname, '../..');
const PUBLIC_DIR = path.join(PROJECT_ROOT, 'dist');
const STRUCTURAL_PATH = path.join(PUBLIC_DIR, 'structural-repairs.html');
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
];

const RELATED_SERVICES = [
  { name: 'Painting Services', href: 'painting-services.html', img: 'assets/images/services/dgm-service-painting-800w.svg' },
  { name: 'Waterproofing Services', href: 'waterproofing-services.html', img: 'assets/images/services/dgm-service-waterproofing-800w.svg' },
  { name: 'Plumbing Services', href: 'plumbing-services.html', img: 'assets/images/services/dgm-service-plumbing-800w.svg' },
  { name: 'Carpentry Services', href: 'carpentry-services.html', img: 'assets/images/services/dgm-service-carpentry-800w.svg' },
];

let structuralHtml = '';
let priorPagesHtml = [];

test.before(() => {
  buildProject({ projectRoot: PROJECT_ROOT, includeFixtures: true });
  structuralHtml = fs.readFileSync(STRUCTURAL_PATH, 'utf8');
  priorPagesHtml = PRIOR_PAGE_PATHS.map((p) => fs.readFileSync(p, 'utf8'));
});

test('structural-repairs.html has exact unique SEO metadata distinct from all 10 prior pages, canonical URL, 3-level breadcrumb, and single H1', () => {
  const getTitle = (html) => html.match(/<title>([^<]+)<\/title>/)?.[1];
  const getDesc = (html) => html.match(/<meta name="description" content="([^"]+)">/)?.[1];

  const pageTitle = getTitle(structuralHtml);
  assert.equal(pageTitle, 'Structural Repair Services in Chennai | DGM Facility Services');
  for (const priorHtml of priorPagesHtml) {
    assert.notEqual(pageTitle, getTitle(priorHtml));
  }

  const pageDesc = getDesc(structuralHtml);
  assert.ok(pageDesc, 'Missing meta description on structural-repairs.html');
  assert.ok(pageDesc.length >= 120 && pageDesc.length <= 165, `Meta description length out of range: ${pageDesc.length}`);
  for (const priorHtml of priorPagesHtml) {
    assert.notEqual(pageDesc, getDesc(priorHtml));
  }

  assert.match(structuralHtml, /<meta name="robots" content="index, follow">/);
  assert.match(structuralHtml, /<link rel="canonical" href="https:\/\/dgmfacilityservices\.com\/structural-repairs\.html">/);
  assert.match(structuralHtml, /<meta property="og:url" content="https:\/\/dgmfacilityservices\.com\/structural-repairs\.html">/);
  assert.match(structuralHtml, /<meta property="og:locale" content="en_IN">/);
  assert.match(structuralHtml, /<meta name="twitter:card" content="summary_large_image">/);

  // Single H1, active Services nav + active Structural Repairs dropdown link, 3-level breadcrumb
  const h1Matches = structuralHtml.match(/<h1\b/g) || [];
  assert.equal(h1Matches.length, 1, `Expected exactly 1 <h1>, found ${h1Matches.length}`);
  assert.match(structuralHtml, /c-nav-desktop__trigger is-active/);
  assert.match(structuralHtml, /data-nav="structural-repairs" aria-current="page"/);
  assert.match(structuralHtml, /aria-label="Breadcrumb"/);
  assert.match(structuralHtml, /<a class="c-breadcrumb__link" href="index\.html">Home<\/a>/);
  assert.match(structuralHtml, /<a class="c-breadcrumb__link" href="services\.html">Services<\/a>/);
  assert.match(structuralHtml, /<span class="c-breadcrumb__current" aria-current="page">Structural Repairs<\/span>/);
});

test('structural-repairs.html structured data includes valid Service, 3-level BreadcrumbList, and synced FAQPage JSON-LD', () => {
  const ldBlocks = Array.from(
    structuralHtml.matchAll(/<script type="application\/ld\+json">([\s\S]*?)<\/script>/g)
  ).map((m) => JSON.parse(m[1]));

  assert.equal(ldBlocks.length, 3, 'Expected Service + BreadcrumbList + FAQPage JSON-LD blocks');

  const serviceSchema = ldBlocks.find((b) => b['@type'] === 'Service');
  assert.ok(serviceSchema, 'Missing Service JSON-LD');
  assert.equal(serviceSchema.serviceType, 'Structural Repairs');
  assert.equal(serviceSchema.url, 'https://dgmfacilityservices.com/structural-repairs.html');
  assert.equal(serviceSchema.areaServed?.name, 'Chennai');
  assert.equal(serviceSchema.provider?.name, 'DGM Facility Services');

  const breadcrumb = ldBlocks.find((b) => b['@type'] === 'BreadcrumbList');
  assert.ok(breadcrumb, 'Missing BreadcrumbList JSON-LD');
  assert.equal(breadcrumb.itemListElement.length, 3);
  assert.equal(breadcrumb.itemListElement[0].name, 'Home');
  assert.equal(breadcrumb.itemListElement[1].name, 'Services');
  assert.equal(breadcrumb.itemListElement[1].item, 'https://dgmfacilityservices.com/services.html');
  assert.equal(breadcrumb.itemListElement[2].name, 'Structural Repairs');
  assert.equal(breadcrumb.itemListElement[2].item, 'https://dgmfacilityservices.com/structural-repairs.html');

  const faq = ldBlocks.find((b) => b['@type'] === 'FAQPage');
  assert.ok(faq, 'Missing FAQPage JSON-LD');
  assert.equal(faq.mainEntity.length, 5);
  for (const item of faq.mainEntity) {
    assert.ok(structuralHtml.includes(item.name), `FAQ JSON-LD question missing from HTML: ${item.name}`);
    assert.ok(structuralHtml.includes(item.acceptedAnswer.text), `FAQ JSON-LD answer missing from HTML: ${item.acceptedAnswer.text}`);
  }
});

test('structural-repairs.html covers all 8 general maintenance enquiry categories, 5 common concerns + 5-point Structural Safety Advisory, 4-stage approach, and exact related service links', () => {
  const scopeCards = structuralHtml.match(/<li class="c-scope-card">/g) || [];
  assert.equal(scopeCards.length, 8, `Expected 8 general repair enquiry cards, found ${scopeCards.length}`);

  for (const topic of [
    'Minor Wall Surface Damage',
    'Plaster Surface Deterioration',
    'Small Non-Structural Surface Cracks',
    'Damaged Floor and Tile Finishes',
    'Minor Masonry Surface Repairs',
    'Ceiling Surface Damage',
    'General Property Repair Assessment',
    'Maintenance Coordination for Specialist Repairs',
  ]) {
    assert.ok(structuralHtml.includes(topic), `Missing general maintenance category: ${topic}`);
  }

  // Prominent scope & safety limitation boundaries
  assert.match(structuralHtml, /Important Scope &amp; Safety Limitation/i);
  assert.match(structuralHtml, /cause and severity of any visible damage must be assessed/i);
  assert.match(structuralHtml, /visible cracks are never automatically non-structural/i);
  assert.match(structuralHtml, /qualified structural engineer/i);

  // Residential, commercial, 5 common concerns, and 5-point Structural Safety Advisory
  for (const segment of [
    'Independent Houses',
    'Apartments',
    'Residential Associations',
    'Offices',
    'Commercial Properties',
    'Building Managers',
  ]) {
    assert.ok(structuralHtml.includes(segment), `Missing customer segment: ${segment}`);
  }

  const situationCards = structuralHtml.match(/<li class="c-situation-card\b/g) || [];
  assert.equal(situationCards.length, 5, `Expected 5 common property concern cards, found ${situationCards.length}`);
  for (const sit of [
    'Peeling or Deteriorated Plaster',
    'Small Surface Cracks Requiring Assessment',
    'Damaged Floor or Wall Tile Finishes',
    'Ceiling Surface Deterioration',
    'Visible Water-Related Surface Damage',
  ]) {
    assert.ok(structuralHtml.includes(sit), `Missing common property damage concern: ${sit}`);
  }

  assert.match(structuralHtml, /Structural Safety Advisory/i);
  assert.match(structuralHtml, /Do not attempt DIY repairs on potentially structural damage/i);
  assert.match(structuralHtml, /Do not remove or alter load-bearing walls, columns, beams, or slabs/i);
  assert.match(structuralHtml, /visibly unstable surfaces or falling material/i);
  assert.match(structuralHtml, /significant cracks, sagging, major settlement, exposed reinforcement/i);
  assert.match(structuralHtml, /immediate risk of collapse or falling material/i);
  assert.match(structuralHtml, /role="note"/);

  // 4-step realistic DGM Service Approach
  const steps = structuralHtml.match(/<li class="c-process-step">/g) || [];
  assert.equal(steps.length, 4, `Expected 4 DGM Service Approach steps, found ${steps.length}`);
  for (const stage of [
    'Share the Visible Concern',
    'Discuss the Property and Required Assessment',
    'Confirm the Appropriate Repair Scope',
    'Coordinate the Agreed Maintenance Work',
  ]) {
    assert.ok(structuralHtml.includes(stage), `Missing DGM Service Approach stage: ${stage}`);
  }

  // 4 related service cards with exact Prompt 15 approved URLs
  const relatedCards = structuralHtml.match(/<li class="c-related-card">/g) || [];
  assert.equal(relatedCards.length, 4, `Expected 4 related service cards, found ${relatedCards.length}`);
  for (const rel of RELATED_SERVICES) {
    assert.ok(structuralHtml.includes(rel.name), `Missing related service: ${rel.name}`);
    assert.ok(structuralHtml.includes(`href="${rel.href}"`), `Missing related service href: ${rel.href}`);
    assert.ok(structuralHtml.includes(`src="${rel.img}"`), `Missing related service image: ${rel.img}`);
  }

  for (const route of ['/index.html', '/services.html', '/residential.html', '/commercial.html', '/maintenance-contracts.html', '/contact.html']) {
    assert.ok(structuralHtml.includes(`href="${route}"`), `Missing internal route: ${route}`);
  }
});

test('all referenced local CSS, JS, and distinct structural maintenance image assets exist on disk with proper LCP and lazy loading', () => {
  const stylesheets = [
    'assets/css/root.css',
    'assets/css/global.css',
    'assets/css/components.css',
    'assets/css/pages/structural-repairs.css',
  ];
  let prevIdx = -1;
  for (const href of stylesheets) {
    const idx = structuralHtml.indexOf(`href="${href}"`);
    assert.ok(idx > prevIdx, `Stylesheet out of order or missing: ${href}`);
    prevIdx = idx;
  }

  // Must use fresh structural maintenance visuals, never reusing prior page hero images
  assert.ok(structuralHtml.includes('dgm-structural-hero-wall-inspection'));
  assert.ok(structuralHtml.includes('dgm-structural-residential-chennai'));
  assert.ok(structuralHtml.includes('dgm-structural-commercial-office'));
  assert.doesNotMatch(structuralHtml, /dgm-hero-facility-team/);
  assert.doesNotMatch(structuralHtml, /dgm-about-hero-property/);
  assert.doesNotMatch(structuralHtml, /dgm-services-hero-chennai/);
  assert.doesNotMatch(structuralHtml, /dgm-electrical-hero-distribution-board/);
  assert.doesNotMatch(structuralHtml, /dgm-plumbing-hero-fittings/);
  assert.doesNotMatch(structuralHtml, /dgm-ac-hero-unit/);
  assert.doesNotMatch(structuralHtml, /dgm-deep-cleaning-hero-kitchen/);
  assert.doesNotMatch(structuralHtml, /dgm-pest-control-hero-inspection/);
  assert.doesNotMatch(structuralHtml, /dgm-painting-hero-interior/);
  assert.doesNotMatch(structuralHtml, /dgm-carpentry-hero-door-hinge/);

  const assetRefs = new Set();
  for (const match of structuralHtml.matchAll(/(?:src|href)="((?:assets|css|js)\/[^"#?]+)"/g)) {
    assetRefs.add(match[1]);
  }
  for (const match of structuralHtml.matchAll(/srcset="([^"]+)"/g)) {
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

  assert.match(structuralHtml, /class="c-inner-banner__bg[^"]*"[\s\S]*?loading="eager"[\s\S]*?fetchpriority="high"/);

  for (const imgTag of structuralHtml.match(/<img\b[^>]*>/g) || []) {
    assert.match(imgTag, /\bwidth="\d+"/, `Missing width on img: ${imgTag}`);
    assert.match(imgTag, /\bheight="\d+"/, `Missing height on img: ${imgTag}`);
    assert.match(imgTag, /\balt="[^"]+"/, `Missing descriptive alt on img: ${imgTag}`);
  }
});

test('structural-repairs.html strictly enforces factual & structural-engineering boundaries, zero SLA/warranty/certification claims, zero PHP, and zero inline styles', () => {
  assert.ok(structuralHtml.includes('DGM Facility Services'));
  assert.ok(structuralHtml.includes('Doorstep General Maintenance'));
  assert.ok(structuralHtml.includes('Quality Work. Every Time.'));
  assert.ok(structuralHtml.includes('dgmfacilityservices@gmail.com'));
  assert.doesNotMatch(structuralHtml, /<\?php/i, 'Zero PHP allowed in HTML');
  assert.doesNotMatch(structuralHtml, /\sstyle="/i, 'Zero inline styles allowed');
  assert.doesNotMatch(structuralHtml, /\son(click|load|submit|change|mouseover)=/i, 'Zero inline JS handlers allowed');
  assert.doesNotMatch(structuralHtml, /href="tel:/i, 'Unconfirmed tel: link prohibited');
  assert.doesNotMatch(structuralHtml, /wa\.me/i, 'Unconfirmed WhatsApp link prohibited');
  assert.doesNotMatch(structuralHtml, /Managed by Certified Professionals/i, 'Embargoed certification phrase prohibited');
  assert.doesNotMatch(
    structuralHtml,
    /\b(structural engineering consultancy|certified structural contractor|licensed structural engineer|we certify structural|RCC rehabilitation|epoxy injection|carbon fiber wrapping|micro[- ]concrete jacketing|underpinning|guaranteed completion|structural warranty)\b/i,
    'Unverified engineering consultancy, structural certification, or heavy RCC rehabilitation claims prohibited'
  );
  assert.doesNotMatch(
    structuralHtml,
    /\b(24x7|24\/7|same[- ]day guarantee|30[- ]minute|1[- ]hour response|ISO \d+|warranty)\b/i,
    'Unconfirmed SLA, certification, or warranty claims prohibited'
  );
  assert.doesNotMatch(structuralHtml, /\b\d+\+\s*(years|clients|projects|technicians|employees)\b/i, 'Fabricated counts/years prohibited');
  assert.doesNotMatch(structuralHtml, /(₹|Rs\.?)\s*\d+/i, 'Unconfirmed pricing prohibited');
  assert.ok(structuralHtml.includes('Not a completed client project photograph'), 'Service visuals must disclose illustrative status');
});
