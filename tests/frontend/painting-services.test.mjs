import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

import { buildProject } from '../helpers/build-project.mjs';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const PROJECT_ROOT = path.resolve(__dirname, '../..');
const PUBLIC_DIR = path.join(PROJECT_ROOT, 'dist');
const PAINTING_PATH = path.join(PUBLIC_DIR, 'painting-services.html');
const PRIOR_PAGE_PATHS = [
  path.join(PUBLIC_DIR, 'index.html'),
  path.join(PUBLIC_DIR, 'about.html'),
  path.join(PUBLIC_DIR, 'services.html'),
  path.join(PUBLIC_DIR, 'electrical-services.html'),
  path.join(PUBLIC_DIR, 'plumbing-services.html'),
  path.join(PUBLIC_DIR, 'ac-services.html'),
  path.join(PUBLIC_DIR, 'deep-cleaning.html'),
  path.join(PUBLIC_DIR, 'pest-control-services.html'),
];

const RELATED_SERVICES = [
  { name: 'Waterproofing Services', href: 'waterproofing-services.html', img: 'assets/images/services/dgm-service-waterproofing-800w.svg' },
  { name: 'Structural Repairs', href: '/structural-repairs.html', img: 'assets/images/services/dgm-service-structural-repairs-800w.svg' },
  { name: 'Carpentry Services', href: 'carpentry-services.html', img: 'assets/images/services/dgm-service-carpentry-800w.svg' },
  { name: 'Deep Cleaning', href: '/deep-cleaning.html', img: 'assets/images/services/dgm-service-deep-cleaning-800w.svg' },
];

let paintingHtml = '';
let priorPagesHtml = [];

test.before(() => {
  buildProject({ projectRoot: PROJECT_ROOT, includeFixtures: true });
  paintingHtml = fs.readFileSync(PAINTING_PATH, 'utf8');
  priorPagesHtml = PRIOR_PAGE_PATHS.map((p) => fs.readFileSync(p, 'utf8'));
});

test('painting-services.html has exact unique SEO metadata distinct from all prior pages, canonical URL, 3-level breadcrumb, and single H1', () => {
  const getTitle = (html) => html.match(/<title>([^<]+)<\/title>/)?.[1];
  const getDesc = (html) => html.match(/<meta name="description" content="([^"]+)">/)?.[1];

  const pageTitle = getTitle(paintingHtml);
  assert.equal(pageTitle, 'Painting Services in Chennai | DGM Facility Services');
  for (const priorHtml of priorPagesHtml) {
    assert.notEqual(pageTitle, getTitle(priorHtml));
  }

  const pageDesc = getDesc(paintingHtml);
  assert.ok(pageDesc, 'Missing meta description on painting-services.html');
  assert.ok(pageDesc.length >= 120 && pageDesc.length <= 165, `Meta description length out of range: ${pageDesc.length}`);
  for (const priorHtml of priorPagesHtml) {
    assert.notEqual(pageDesc, getDesc(priorHtml));
  }

  assert.match(paintingHtml, /<meta name="robots" content="index, follow">/);
  assert.match(paintingHtml, /<link rel="canonical" href="https:\/\/dgmfacilityservices\.com\/painting-services\.html">/);
  assert.match(paintingHtml, /<meta property="og:url" content="https:\/\/dgmfacilityservices\.com\/painting-services\.html">/);
  assert.match(paintingHtml, /<meta property="og:locale" content="en_IN">/);
  assert.match(paintingHtml, /<meta name="twitter:card" content="summary_large_image">/);

  // Single H1, active Services nav + active Painting Services dropdown link, 3-level breadcrumb
  const h1Matches = paintingHtml.match(/<h1\b/g) || [];
  assert.equal(h1Matches.length, 1, `Expected exactly 1 <h1>, found ${h1Matches.length}`);
  assert.match(paintingHtml, /c-nav-desktop__trigger is-active/);
  assert.match(paintingHtml, /data-nav="painting-services" aria-current="page"/);
  assert.match(paintingHtml, /aria-label="Breadcrumb"/);
  assert.match(paintingHtml, /<a class="c-breadcrumb__link" href="index\.html">Home<\/a>/);
  assert.match(paintingHtml, /<a class="c-breadcrumb__link" href="services\.html">Services<\/a>/);
  assert.match(paintingHtml, /<span class="c-breadcrumb__current" aria-current="page">Painting Services<\/span>/);
});

test('painting-services.html structured data includes valid Service, 3-level BreadcrumbList, and synced FAQPage JSON-LD', () => {
  const ldBlocks = Array.from(
    paintingHtml.matchAll(/<script type="application\/ld\+json">([\s\S]*?)<\/script>/g)
  ).map((m) => JSON.parse(m[1]));

  assert.equal(ldBlocks.length, 3, 'Expected Service + BreadcrumbList + FAQPage JSON-LD blocks');

  const serviceSchema = ldBlocks.find((b) => b['@type'] === 'Service');
  assert.ok(serviceSchema, 'Missing Service JSON-LD');
  assert.equal(serviceSchema.serviceType, 'Painting Services');
  assert.equal(serviceSchema.url, 'https://dgmfacilityservices.com/painting-services.html');
  assert.equal(serviceSchema.areaServed?.name, 'Chennai');
  assert.equal(serviceSchema.provider?.name, 'DGM Facility Services');

  const breadcrumb = ldBlocks.find((b) => b['@type'] === 'BreadcrumbList');
  assert.ok(breadcrumb, 'Missing BreadcrumbList JSON-LD');
  assert.equal(breadcrumb.itemListElement.length, 3);
  assert.equal(breadcrumb.itemListElement[0].name, 'Home');
  assert.equal(breadcrumb.itemListElement[1].name, 'Services');
  assert.equal(breadcrumb.itemListElement[1].item, 'https://dgmfacilityservices.com/services.html');
  assert.equal(breadcrumb.itemListElement[2].name, 'Painting Services');
  assert.equal(breadcrumb.itemListElement[2].item, 'https://dgmfacilityservices.com/painting-services.html');

  const faq = ldBlocks.find((b) => b['@type'] === 'FAQPage');
  assert.ok(faq, 'Missing FAQPage JSON-LD');
  assert.equal(faq.mainEntity.length, 5);
  for (const item of faq.mainEntity) {
    assert.ok(paintingHtml.includes(item.name), `FAQ JSON-LD question missing from HTML: ${item.name}`);
    assert.ok(paintingHtml.includes(item.acceptedAnswer.text), `FAQ JSON-LD answer missing from HTML: ${item.acceptedAnswer.text}`);
  }
});

test('painting-services.html covers all 8 painting work types, 5 common requirements + 6-point safety advisory, 4-stage approach, and exact related service links', () => {
  const scopeCards = paintingHtml.match(/<li class="c-scope-card">/g) || [];
  assert.equal(scopeCards.length, 8, `Expected 8 painting scope cards, found ${scopeCards.length}`);

  for (const topic of [
    'Interior Wall Painting',
    'Exterior Wall Painting',
    'Ceiling Painting',
    'Wall Surface Preparation',
    'Repainting and Touch-up Work',
    'Door and Window Painting',
    'Common Area Painting',
    'Office and Commercial Space Painting',
  ]) {
    assert.ok(paintingHtml.includes(topic), `Missing painting category: ${topic}`);
  }

  // Scope clarification distinguishing painting from waterproofing & structural repair
  assert.match(paintingHtml, /Scope Clarification/i);
  assert.match(paintingHtml, /appropriately accessible/i);
  assert.match(paintingHtml, /does not resolve active water seepage or structural wall cracks/i);

  // Residential, commercial, 5 common painting requirements, and 6-point safety advisory
  for (const segment of [
    'Independent Houses',
    'Apartments',
    'Residential Associations',
    'Offices',
    'Commercial Properties',
    'Building Managers',
  ]) {
    assert.ok(paintingHtml.includes(segment), `Missing customer segment: ${segment}`);
  }

  const situationCards = paintingHtml.match(/<li class="c-situation-card\b/g) || [];
  assert.equal(situationCards.length, 5, `Expected 5 common painting requirement cards, found ${situationCards.length}`);
  for (const sit of [
    'Faded or Discoloured Walls',
    'Peeling or Damaged Paint Surfaces',
    'Marks and Stains Requiring Repainting',
    'Ceiling Paint Deterioration',
    'Periodic Repainting for Occupied Properties',
  ]) {
    assert.ok(paintingHtml.includes(sit), `Missing common painting requirement: ${sit}`);
  }

  assert.match(paintingHtml, /Painting Safety Advisory/i);
  assert.match(paintingHtml, /ventilation/i);
  assert.match(paintingHtml, /children and pets/i);
  assert.match(paintingHtml, /manufacturer&rsquo;s product instructions/i);
  assert.match(paintingHtml, /furniture, flooring, and electrical fixtures/i);
  assert.match(paintingHtml, /ladders or access equipment/i);
  assert.match(paintingHtml, /role="note"/);

  // 4-step realistic DGM Service Approach
  const steps = paintingHtml.match(/<li class="c-process-step">/g) || [];
  assert.equal(steps.length, 4, `Expected 4 DGM Service Approach steps, found ${steps.length}`);
  for (const stage of [
    'Share the Requirement',
    'Discuss the Property and Painting Scope',
    'Coordinate the Agreed Work',
    'Review the Completed Scope',
  ]) {
    assert.ok(paintingHtml.includes(stage), `Missing DGM Service Approach stage: ${stage}`);
  }

  // 4 related service cards with exact Prompt 13 approved URLs
  const relatedCards = paintingHtml.match(/<li class="c-related-card">/g) || [];
  assert.equal(relatedCards.length, 4, `Expected 4 related service cards, found ${relatedCards.length}`);
  for (const rel of RELATED_SERVICES) {
    assert.ok(paintingHtml.includes(rel.name), `Missing related service: ${rel.name}`);
    assert.ok(paintingHtml.includes(`href="${rel.href}"`), `Missing related service href: ${rel.href}`);
    assert.ok(paintingHtml.includes(`src="${rel.img}"`), `Missing related service image: ${rel.img}`);
  }

  for (const route of ['/index.html', '/services.html', '/residential.html', '/commercial.html', '/maintenance-contracts.html', '/contact.html']) {
    assert.ok(paintingHtml.includes(`href="${route}"`), `Missing internal route: ${route}`);
  }
});

test('all referenced local CSS, JS, and distinct painting image assets exist on disk with proper LCP and lazy loading', () => {
  const stylesheets = [
    'assets/css/root.css',
    'assets/css/global.css',
    'assets/css/components.css',
    'assets/css/pages/painting-services.css',
  ];
  let prevIdx = -1;
  for (const href of stylesheets) {
    const idx = paintingHtml.indexOf(`href="${href}"`);
    assert.ok(idx > prevIdx, `Stylesheet out of order or missing: ${href}`);
    prevIdx = idx;
  }

  // Must use fresh painting visuals, never reusing prior page hero images
  assert.ok(paintingHtml.includes('dgm-painting-hero-interior'));
  assert.ok(paintingHtml.includes('dgm-painting-residential-chennai'));
  assert.ok(paintingHtml.includes('dgm-painting-commercial-office'));
  assert.doesNotMatch(paintingHtml, /dgm-hero-facility-team/);
  assert.doesNotMatch(paintingHtml, /dgm-about-hero-property/);
  assert.doesNotMatch(paintingHtml, /dgm-services-hero-chennai/);
  assert.doesNotMatch(paintingHtml, /dgm-electrical-hero-distribution-board/);
  assert.doesNotMatch(paintingHtml, /dgm-plumbing-hero-fittings/);
  assert.doesNotMatch(paintingHtml, /dgm-ac-hero-unit/);
  assert.doesNotMatch(paintingHtml, /dgm-deep-cleaning-hero-kitchen/);
  assert.doesNotMatch(paintingHtml, /dgm-pest-control-hero-inspection/);

  const assetRefs = new Set();
  for (const match of paintingHtml.matchAll(/(?:src|href)="((?:assets|css|js)\/[^"#?]+)"/g)) {
    assetRefs.add(match[1]);
  }
  for (const match of paintingHtml.matchAll(/srcset="([^"]+)"/g)) {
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

  assert.match(paintingHtml, /class="c-inner-banner__bg[^"]*"[\s\S]*?loading="eager"[\s\S]*?fetchpriority="high"/);

  for (const imgTag of paintingHtml.match(/<img\b[^>]*>/g) || []) {
    assert.match(imgTag, /\bwidth="\d+"/, `Missing width on img: ${imgTag}`);
    assert.match(imgTag, /\bheight="\d+"/, `Missing height on img: ${imgTag}`);
    assert.match(imgTag, /\balt="[^"]+"/, `Missing descriptive alt on img: ${imgTag}`);
  }
});

test('painting-services.html strictly enforces factual boundaries, zero paint-brand/VOC/warranty claims, zero PHP, and zero inline styles', () => {
  assert.ok(paintingHtml.includes('DGM Facility Services'));
  assert.ok(paintingHtml.includes('Doorstep General Maintenance'));
  assert.ok(paintingHtml.includes('Quality Work. Every Time.'));
  assert.ok(paintingHtml.includes('dgmfacilityservices@gmail.com'));
  assert.doesNotMatch(paintingHtml, /<\?php/i, 'Zero PHP allowed in HTML');
  assert.doesNotMatch(paintingHtml, /\sstyle="/i, 'Zero inline styles allowed');
  assert.doesNotMatch(paintingHtml, /\son(click|load|submit|change|mouseover)=/i, 'Zero inline JS handlers allowed');
  assert.doesNotMatch(paintingHtml, /href="tel:/i, 'Unconfirmed tel: link prohibited');
  assert.doesNotMatch(paintingHtml, /wa\.me/i, 'Unconfirmed WhatsApp link prohibited');
  assert.doesNotMatch(paintingHtml, /Managed by Certified Professionals/i, 'Embargoed certification phrase prohibited');
  assert.doesNotMatch(
    paintingHtml,
    /\b(Asian Paints|Berger|Nerolac|Dulux|Nippon|JSW Paints|authorised dealer|authorized dealer|low[- ]VOC|zero[- ]VOC|odour[- ]free|odor[- ]free|non[- ]toxic|chemical[- ]free|100%\s*eco[- ]friendly|guaranteed completion|paint warranty|weatherproof guarantee)\b/i,
    'Unverified paint brands, dealer status, VOC/odour-free/non-toxic, or warranty claims prohibited'
  );
  assert.doesNotMatch(
    paintingHtml,
    /\b(24x7|24\/7|same[- ]day guarantee|30[- ]minute|1[- ]hour response|ISO \d+|warranty)\b/i,
    'Unconfirmed SLA, certification, or warranty claims prohibited'
  );
  assert.doesNotMatch(paintingHtml, /\b\d+\+\s*(years|clients|projects|technicians|employees)\b/i, 'Fabricated counts/years prohibited');
  assert.doesNotMatch(paintingHtml, /(₹|Rs\.?)\s*\d+/i, 'Unconfirmed pricing prohibited');
  assert.ok(paintingHtml.includes('Not a completed client project photograph'), 'Service visuals must disclose illustrative status');
});
