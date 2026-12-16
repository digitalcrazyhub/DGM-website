import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

import { buildProject } from '../helpers/build-project.mjs';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const PROJECT_ROOT = path.resolve(__dirname, '../..');
const PUBLIC_DIR = path.join(PROJECT_ROOT, 'dist');
const PLUMBING_PATH = path.join(PUBLIC_DIR, 'plumbing-services.html');
const INDEX_PATH = path.join(PUBLIC_DIR, 'index.html');
const ABOUT_PATH = path.join(PUBLIC_DIR, 'about.html');
const SERVICES_PATH = path.join(PUBLIC_DIR, 'services.html');
const ELECTRICAL_PATH = path.join(PUBLIC_DIR, 'electrical-services.html');

const RELATED_SERVICES = [
  { name: 'Electrical Services', href: 'electrical-services.html', img: 'assets/images/services/dgm-service-electrical-800w.svg' },
  { name: 'AC Services', href: 'ac-services.html', img: 'assets/images/services/dgm-service-ac-800w.svg' },
  { name: 'Deep Cleaning', href: '/deep-cleaning.html', img: 'assets/images/services/dgm-service-deep-cleaning-800w.svg' },
  { name: 'Waterproofing Services', href: 'waterproofing-services.html', img: 'assets/images/services/dgm-service-waterproofing-800w.svg' },
];

let plumbingHtml = '';
let indexHtml = '';
let aboutHtml = '';
let servicesHtml = '';
let electricalHtml = '';

test.before(() => {
  buildProject({ projectRoot: PROJECT_ROOT, includeFixtures: true });
  plumbingHtml = fs.readFileSync(PLUMBING_PATH, 'utf8');
  indexHtml = fs.readFileSync(INDEX_PATH, 'utf8');
  aboutHtml = fs.readFileSync(ABOUT_PATH, 'utf8');
  servicesHtml = fs.readFileSync(SERVICES_PATH, 'utf8');
  electricalHtml = fs.readFileSync(ELECTRICAL_PATH, 'utf8');
});

test('plumbing-services.html has exact unique SEO metadata distinct from all prior pages, canonical URL, 3-level breadcrumb, and single H1', () => {
  const getTitle = (html) => html.match(/<title>([^<]+)<\/title>/)?.[1];
  const getDesc = (html) => html.match(/<meta name="description" content="([^"]+)">/)?.[1];

  const plumbTitle = getTitle(plumbingHtml);
  assert.equal(plumbTitle, 'Plumbing Services in Chennai | DGM Facility Services');
  assert.notEqual(plumbTitle, getTitle(indexHtml));
  assert.notEqual(plumbTitle, getTitle(aboutHtml));
  assert.notEqual(plumbTitle, getTitle(servicesHtml));
  assert.notEqual(plumbTitle, getTitle(electricalHtml));

  const plumbDesc = getDesc(plumbingHtml);
  assert.ok(plumbDesc, 'Missing meta description on plumbing-services.html');
  assert.ok(plumbDesc.length >= 120 && plumbDesc.length <= 165, `Meta description length out of range: ${plumbDesc.length}`);
  assert.notEqual(plumbDesc, getDesc(indexHtml));
  assert.notEqual(plumbDesc, getDesc(aboutHtml));
  assert.notEqual(plumbDesc, getDesc(servicesHtml));
  assert.notEqual(plumbDesc, getDesc(electricalHtml));

  assert.match(plumbingHtml, /<meta name="robots" content="index, follow">/);
  assert.match(plumbingHtml, /<link rel="canonical" href="https:\/\/dgmfacilityservices\.com\/plumbing-services\.html">/);
  assert.match(plumbingHtml, /<meta property="og:url" content="https:\/\/dgmfacilityservices\.com\/plumbing-services\.html">/);
  assert.match(plumbingHtml, /<meta property="og:locale" content="en_IN">/);
  assert.match(plumbingHtml, /<meta name="twitter:card" content="summary_large_image">/);

  // Single H1, active Services nav + active Plumbing Services dropdown link, 3-level breadcrumb
  const h1Matches = plumbingHtml.match(/<h1\b/g) || [];
  assert.equal(h1Matches.length, 1, `Expected exactly 1 <h1>, found ${h1Matches.length}`);
  assert.match(plumbingHtml, /c-nav-desktop__trigger is-active/);
  assert.match(plumbingHtml, /data-nav="plumbing-services" aria-current="page"/);
  assert.match(plumbingHtml, /aria-label="Breadcrumb"/);
  assert.match(plumbingHtml, /<a class="c-breadcrumb__link" href="index\.html">Home<\/a>/);
  assert.match(plumbingHtml, /<a class="c-breadcrumb__link" href="services\.html">Services<\/a>/);
  assert.match(plumbingHtml, /<span class="c-breadcrumb__current" aria-current="page">Plumbing Services<\/span>/);
});

test('plumbing-services.html structured data includes valid Service, 3-level BreadcrumbList, and synced FAQPage JSON-LD', () => {
  const ldBlocks = Array.from(
    plumbingHtml.matchAll(/<script type="application\/ld\+json">([\s\S]*?)<\/script>/g)
  ).map((m) => JSON.parse(m[1]));

  assert.equal(ldBlocks.length, 3, 'Expected Service + BreadcrumbList + FAQPage JSON-LD blocks');

  const serviceSchema = ldBlocks.find((b) => b['@type'] === 'Service');
  assert.ok(serviceSchema, 'Missing Service JSON-LD');
  assert.equal(serviceSchema.serviceType, 'Plumbing Services');
  assert.equal(serviceSchema.url, 'https://dgmfacilityservices.com/plumbing-services.html');
  assert.equal(serviceSchema.areaServed?.name, 'Chennai');
  assert.equal(serviceSchema.provider?.name, 'DGM Facility Services');

  const breadcrumb = ldBlocks.find((b) => b['@type'] === 'BreadcrumbList');
  assert.ok(breadcrumb, 'Missing BreadcrumbList JSON-LD');
  assert.equal(breadcrumb.itemListElement.length, 3);
  assert.equal(breadcrumb.itemListElement[0].name, 'Home');
  assert.equal(breadcrumb.itemListElement[1].name, 'Services');
  assert.equal(breadcrumb.itemListElement[1].item, 'https://dgmfacilityservices.com/services.html');
  assert.equal(breadcrumb.itemListElement[2].name, 'Plumbing Services');
  assert.equal(breadcrumb.itemListElement[2].item, 'https://dgmfacilityservices.com/plumbing-services.html');

  const faq = ldBlocks.find((b) => b['@type'] === 'FAQPage');
  assert.ok(faq, 'Missing FAQPage JSON-LD');
  assert.equal(faq.mainEntity.length, 5);
  for (const item of faq.mainEntity) {
    assert.ok(plumbingHtml.includes(item.name), `FAQ JSON-LD question missing from HTML: ${item.name}`);
    assert.ok(plumbingHtml.includes(item.acceptedAnswer.text), `FAQ JSON-LD answer missing from HTML: ${item.acceptedAnswer.text}`);
  }
});

test('plumbing-services.html covers all 8 plumbing work types, water/electrical advisory, 4-stage approach, and exact related service links', () => {
  const scopeCards = plumbingHtml.match(/<li class="c-scope-card">/g) || [];
  assert.equal(scopeCards.length, 8, `Expected 8 plumbing scope cards, found ${scopeCards.length}`);

  for (const topic of [
    'Tap and Faucet Maintenance',
    'Water Leakage Inspection',
    'Pipe and Fitting Maintenance',
    'Wash Basin and Sink Maintenance',
    'Toilet and Bathroom Plumbing',
    'Drainage and Blockage Inspection',
    'Water Tank and Water Supply Checks',
    'Plumbing Fixture Installation and Maintenance',
  ]) {
    assert.ok(plumbingHtml.includes(topic), `Missing plumbing work topic: ${topic}`);
  }

  // Residential, commercial, and water/electrical leak safety advisory
  assert.ok(plumbingHtml.includes('Independent Houses'));
  assert.ok(plumbingHtml.includes('Apartments'));
  assert.ok(plumbingHtml.includes('Residential Associations'));
  assert.ok(plumbingHtml.includes('Offices'));
  assert.ok(plumbingHtml.includes('Commercial Properties'));
  assert.ok(plumbingHtml.includes('Building Managers'));
  assert.match(plumbingHtml, /Severe Leaks &amp; Water Near Electrical Equipment/i);
  assert.match(plumbingHtml, /role="note"/);

  // 4-step process
  const steps = plumbingHtml.match(/<li class="c-process-step">/g) || [];
  assert.equal(steps.length, 4, `Expected 4 DGM Service Approach steps, found ${steps.length}`);

  // 4 related service cards with exact Prompt 09 approved URLs
  const relatedCards = plumbingHtml.match(/<li class="c-related-card">/g) || [];
  assert.equal(relatedCards.length, 4, `Expected 4 related service cards, found ${relatedCards.length}`);
  for (const rel of RELATED_SERVICES) {
    assert.ok(plumbingHtml.includes(rel.name), `Missing related service: ${rel.name}`);
    assert.ok(plumbingHtml.includes(`href="${rel.href}"`), `Missing related service href: ${rel.href}`);
    assert.ok(plumbingHtml.includes(`src="${rel.img}"`), `Missing related service image: ${rel.img}`);
  }

  for (const route of ['/index.html', '/services.html', '/residential.html', '/commercial.html', '/maintenance-contracts.html', '/contact.html']) {
    assert.ok(plumbingHtml.includes(`href="${route}"`), `Missing internal route: ${route}`);
  }
});

test('all referenced local CSS, JS, and distinct plumbing image assets exist on disk with proper LCP and lazy loading', () => {
  const stylesheets = [
    'assets/css/root.css',
    'assets/css/global.css',
    'assets/css/components.css',
    'assets/css/pages/plumbing-services.css',
  ];
  let prevIdx = -1;
  for (const href of stylesheets) {
    const idx = plumbingHtml.indexOf(`href="${href}"`);
    assert.ok(idx > prevIdx, `Stylesheet out of order or missing: ${href}`);
    prevIdx = idx;
  }

  // Must use fresh plumbing visuals, never reusing homepage/about/services/electrical hero images
  assert.ok(plumbingHtml.includes('dgm-plumbing-hero-fittings'));
  assert.ok(plumbingHtml.includes('dgm-plumbing-residential-chennai'));
  assert.ok(plumbingHtml.includes('dgm-plumbing-commercial-office'));
  assert.doesNotMatch(plumbingHtml, /dgm-hero-facility-team/);
  assert.doesNotMatch(plumbingHtml, /dgm-about-hero-property/);
  assert.doesNotMatch(plumbingHtml, /dgm-services-hero-chennai/);
  assert.doesNotMatch(plumbingHtml, /dgm-electrical-hero-distribution-board/);

  const assetRefs = new Set();
  for (const match of plumbingHtml.matchAll(/(?:src|href)="((?:assets|css|js)\/[^"#?]+)"/g)) {
    assetRefs.add(match[1]);
  }
  for (const match of plumbingHtml.matchAll(/srcset="([^"]+)"/g)) {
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

  assert.match(plumbingHtml, /class="c-inner-banner__bg[^"]*"[\s\S]*?loading="eager"[\s\S]*?fetchpriority="high"/);

  for (const imgTag of plumbingHtml.match(/<img\b[^>]*>/g) || []) {
    assert.match(imgTag, /\bwidth="\d+"/, `Missing width on img: ${imgTag}`);
    assert.match(imgTag, /\bheight="\d+"/, `Missing height on img: ${imgTag}`);
    assert.match(imgTag, /\balt="[^"]+"/, `Missing descriptive alt on img: ${imgTag}`);
  }
});

test('plumbing-services.html strictly enforces factual boundaries, zero PHP, zero inline styles, and zero fabricated claims', () => {
  assert.ok(plumbingHtml.includes('DGM Facility Services'));
  assert.ok(plumbingHtml.includes('Doorstep General Maintenance'));
  assert.ok(plumbingHtml.includes('Quality Work. Every Time.'));
  assert.ok(plumbingHtml.includes('dgmfacilityservices@gmail.com'));
  assert.doesNotMatch(plumbingHtml, /<\?php/i, 'Zero PHP allowed in HTML');
  assert.doesNotMatch(plumbingHtml, /\sstyle="/i, 'Zero inline styles allowed');
  assert.doesNotMatch(plumbingHtml, /\son(click|load|submit|change|mouseover)=/i, 'Zero inline JS handlers allowed');
  assert.doesNotMatch(plumbingHtml, /href="tel:/i, 'Unconfirmed tel: link prohibited');
  assert.doesNotMatch(plumbingHtml, /wa\.me/i, 'Unconfirmed WhatsApp link prohibited');
  assert.doesNotMatch(plumbingHtml, /Managed by Certified Professionals/i, 'Embargoed certification phrase prohibited');
  assert.doesNotMatch(plumbingHtml, /\b(24x7|24\/7|same[- ]day guarantee|30[- ]minute|1[- ]hour response)\b/i, 'Unconfirmed emergency/SLA promises prohibited');
  assert.doesNotMatch(plumbingHtml, /\b(licensed plumber|government[- ]certified|ISO \d+)\b/i, 'Unverified licensing/certifications prohibited');
  assert.doesNotMatch(plumbingHtml, /\b\d+\+\s*(years|clients|projects|technicians|employees)\b/i, 'Fabricated counts/years prohibited');
  assert.doesNotMatch(plumbingHtml, /(₹|Rs\.?)\s*\d+/i, 'Unconfirmed pricing prohibited');
  assert.ok(plumbingHtml.includes('Not a completed client project photograph'), 'Service visuals must disclose illustrative status');
});
