import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

import { buildProject } from '../helpers/build-project.mjs';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const PROJECT_ROOT = path.resolve(__dirname, '../..');
const PUBLIC_DIR = path.join(PROJECT_ROOT, 'dist');
const ELECTRICAL_PATH = path.join(PUBLIC_DIR, 'electrical-services.html');
const INDEX_PATH = path.join(PUBLIC_DIR, 'index.html');
const ABOUT_PATH = path.join(PUBLIC_DIR, 'about.html');
const SERVICES_PATH = path.join(PUBLIC_DIR, 'services.html');

const RELATED_SERVICES = [
  { name: 'Plumbing Services', href: 'plumbing-services.html', img: 'assets/images/services/dgm-service-plumbing-800w.svg' },
  { name: 'AC Services', href: 'ac-services.html', img: 'assets/images/services/dgm-service-ac-800w.svg' },
  { name: 'Structural Repairs', href: '/structural-repairs.html', img: 'assets/images/services/dgm-service-structural-repairs-800w.svg' },
  { name: 'Waterproofing Services', href: 'waterproofing-services.html', img: 'assets/images/services/dgm-service-waterproofing-800w.svg' },
];

let electricalHtml = '';
let indexHtml = '';
let aboutHtml = '';
let servicesHtml = '';

test.before(() => {
  buildProject({ projectRoot: PROJECT_ROOT, includeFixtures: true });
  electricalHtml = fs.readFileSync(ELECTRICAL_PATH, 'utf8');
  indexHtml = fs.readFileSync(INDEX_PATH, 'utf8');
  aboutHtml = fs.readFileSync(ABOUT_PATH, 'utf8');
  servicesHtml = fs.readFileSync(SERVICES_PATH, 'utf8');
});

test('electrical-services.html has unique SEO metadata distinct from all prior pages, exact canonical URL, 3-level breadcrumb, and single H1', () => {
  const getTitle = (html) => html.match(/<title>([^<]+)<\/title>/)?.[1];
  const getDesc = (html) => html.match(/<meta name="description" content="([^"]+)">/)?.[1];

  const elecTitle = getTitle(electricalHtml);
  assert.ok(elecTitle, 'Missing <title> on electrical-services.html');
  assert.ok(elecTitle.length >= 45 && elecTitle.length <= 65, `Title length out of range: ${elecTitle.length}`);
  assert.notEqual(elecTitle, getTitle(indexHtml), 'Title must not duplicate homepage');
  assert.notEqual(elecTitle, getTitle(aboutHtml), 'Title must not duplicate about page');
  assert.notEqual(elecTitle, getTitle(servicesHtml), 'Title must not duplicate services page');
  assert.match(elecTitle, /Electrical Services/);
  assert.match(elecTitle, /Chennai/);
  assert.match(elecTitle, /DGM Facility Services/);

  const elecDesc = getDesc(electricalHtml);
  assert.ok(elecDesc, 'Missing meta description on electrical-services.html');
  assert.ok(elecDesc.length >= 120 && elecDesc.length <= 165, `Meta description length out of range: ${elecDesc.length}`);
  assert.notEqual(elecDesc, getDesc(indexHtml), 'Meta description must not duplicate homepage');
  assert.notEqual(elecDesc, getDesc(aboutHtml), 'Meta description must not duplicate about page');
  assert.notEqual(elecDesc, getDesc(servicesHtml), 'Meta description must not duplicate services page');

  assert.match(electricalHtml, /<meta name="robots" content="index, follow">/);
  assert.match(electricalHtml, /<link rel="canonical" href="https:\/\/dgmfacilityservices\.com\/electrical-services\.html">/);
  assert.match(electricalHtml, /<meta property="og:url" content="https:\/\/dgmfacilityservices\.com\/electrical-services\.html">/);
  assert.match(electricalHtml, /<meta property="og:locale" content="en_IN">/);

  // Single H1, active Services nav + active Electrical Services dropdown link, 3-level breadcrumb
  const h1Matches = electricalHtml.match(/<h1\b/g) || [];
  assert.equal(h1Matches.length, 1, `Expected exactly 1 <h1>, found ${h1Matches.length}`);
  assert.match(electricalHtml, /c-nav-desktop__trigger is-active/);
  assert.match(electricalHtml, /data-nav="electrical-services" aria-current="page"/);
  assert.match(electricalHtml, /aria-label="Breadcrumb"/);
  assert.match(electricalHtml, /<a class="c-breadcrumb__link" href="index\.html">Home<\/a>/);
  assert.match(electricalHtml, /<a class="c-breadcrumb__link" href="services\.html">Services<\/a>/);
  assert.match(electricalHtml, /<span class="c-breadcrumb__current" aria-current="page">Electrical Services<\/span>/);
});

test('electrical-services.html structured data includes valid Service, 3-level BreadcrumbList, and synced FAQPage JSON-LD', () => {
  const ldBlocks = Array.from(
    electricalHtml.matchAll(/<script type="application\/ld\+json">([\s\S]*?)<\/script>/g)
  ).map((m) => JSON.parse(m[1]));

  assert.equal(ldBlocks.length, 3, 'Expected Service + BreadcrumbList + FAQPage JSON-LD blocks');

  const serviceSchema = ldBlocks.find((b) => b['@type'] === 'Service');
  assert.ok(serviceSchema, 'Missing Service JSON-LD');
  assert.equal(serviceSchema.serviceType, 'Electrical Services');
  assert.equal(serviceSchema.url, 'https://dgmfacilityservices.com/electrical-services.html');
  assert.equal(serviceSchema.areaServed?.name, 'Chennai');
  assert.equal(serviceSchema.provider?.name, 'DGM Facility Services');

  const breadcrumb = ldBlocks.find((b) => b['@type'] === 'BreadcrumbList');
  assert.ok(breadcrumb, 'Missing BreadcrumbList JSON-LD');
  assert.equal(breadcrumb.itemListElement.length, 3);
  assert.equal(breadcrumb.itemListElement[0].name, 'Home');
  assert.equal(breadcrumb.itemListElement[1].name, 'Services');
  assert.equal(breadcrumb.itemListElement[1].item, 'https://dgmfacilityservices.com/services.html');
  assert.equal(breadcrumb.itemListElement[2].name, 'Electrical Services');
  assert.equal(breadcrumb.itemListElement[2].item, 'https://dgmfacilityservices.com/electrical-services.html');

  const faq = ldBlocks.find((b) => b['@type'] === 'FAQPage');
  assert.ok(faq, 'Missing FAQPage JSON-LD');
  assert.equal(faq.mainEntity.length, 5);
  for (const item of faq.mainEntity) {
    assert.ok(electricalHtml.includes(item.name), `FAQ JSON-LD question missing from HTML: ${item.name}`);
    assert.ok(electricalHtml.includes(item.acceptedAnswer.text), `FAQ JSON-LD answer missing from HTML: ${item.acceptedAnswer.text}`);
  }
});

test('electrical-services.html covers all 6 general work types, safety advisory, 4-stage approach, and exact related service links', () => {
  const scopeCards = electricalHtml.match(/<li class="c-scope-card">/g) || [];
  assert.equal(scopeCards.length, 6, `Expected 6 electrical scope cards, found ${scopeCards.length}`);

  for (const topic of [
    'Electrical Fault Inspection',
    'Switch &amp; Socket Maintenance',
    'Lighting &amp; Fixture Maintenance',
    'Fan Installation &amp; Maintenance',
    'Wiring Inspection &amp; Repair',
    'Distribution Board Inspection &amp; Maintenance',
  ]) {
    assert.ok(electricalHtml.includes(topic), `Missing electrical work topic: ${topic}`);
  }

  // Residential, commercial, and live-circuit safety advisory
  assert.ok(electricalHtml.includes('Independent Houses'));
  assert.ok(electricalHtml.includes('Apartments'));
  assert.ok(electricalHtml.includes('Residential Associations'));
  assert.ok(electricalHtml.includes('Offices'));
  assert.ok(electricalHtml.includes('Commercial Properties'));
  assert.ok(electricalHtml.includes('Building Managers'));
  assert.match(electricalHtml, /Do Not Attempt Work on Live Circuits/i);
  assert.match(electricalHtml, /role="note"/);

  // 4-step process
  const steps = electricalHtml.match(/<li class="c-process-step">/g) || [];
  assert.equal(steps.length, 4, `Expected 4 DGM Service Approach steps, found ${steps.length}`);

  // 4 related service cards with exact approved URLs
  const relatedCards = electricalHtml.match(/<li class="c-related-card">/g) || [];
  assert.equal(relatedCards.length, 4, `Expected 4 related service cards, found ${relatedCards.length}`);
  for (const rel of RELATED_SERVICES) {
    assert.ok(electricalHtml.includes(rel.name), `Missing related service: ${rel.name}`);
    assert.ok(electricalHtml.includes(`href="${rel.href}"`), `Missing related service href: ${rel.href}`);
    assert.ok(electricalHtml.includes(`src="${rel.img}"`), `Missing related service image: ${rel.img}`);
  }

  for (const route of ['/index.html', '/services.html', '/residential.html', '/commercial.html', '/maintenance-contracts.html', '/contact.html']) {
    assert.ok(electricalHtml.includes(`href="${route}"`), `Missing internal route: ${route}`);
  }
});

test('all referenced local CSS, JS, and distinct electrical image assets exist on disk with proper LCP and lazy loading', () => {
  const stylesheets = [
    'assets/css/root.css',
    'assets/css/global.css',
    'assets/css/components.css',
    'assets/css/pages/electrical-services.css',
  ];
  let prevIdx = -1;
  for (const href of stylesheets) {
    const idx = electricalHtml.indexOf(`href="${href}"`);
    assert.ok(idx > prevIdx, `Stylesheet out of order or missing: ${href}`);
    prevIdx = idx;
  }

  // Must use fresh electrical visuals, never reusing homepage/about/services hero images
  assert.ok(electricalHtml.includes('dgm-electrical-hero-distribution-board'));
  assert.ok(electricalHtml.includes('dgm-electrical-residential-chennai'));
  assert.ok(electricalHtml.includes('dgm-electrical-commercial-office'));
  assert.doesNotMatch(electricalHtml, /dgm-hero-facility-team/);
  assert.doesNotMatch(electricalHtml, /dgm-about-hero-property/);
  assert.doesNotMatch(electricalHtml, /dgm-services-hero-chennai/);

  const assetRefs = new Set();
  for (const match of electricalHtml.matchAll(/(?:src|href)="((?:assets|css|js)\/[^"#?]+)"/g)) {
    assetRefs.add(match[1]);
  }
  for (const match of electricalHtml.matchAll(/srcset="([^"]+)"/g)) {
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

  assert.match(electricalHtml, /class="c-inner-banner__bg[^"]*"[\s\S]*?loading="eager"[\s\S]*?fetchpriority="high"/);

  for (const imgTag of electricalHtml.match(/<img\b[^>]*>/g) || []) {
    assert.match(imgTag, /\bwidth="\d+"/, `Missing width on img: ${imgTag}`);
    assert.match(imgTag, /\bheight="\d+"/, `Missing height on img: ${imgTag}`);
    assert.match(imgTag, /\balt="[^"]+"/, `Missing descriptive alt on img: ${imgTag}`);
  }
});

test('electrical-services.html strictly enforces factual boundaries, zero PHP, zero inline styles, and zero fabricated electrical claims', () => {
  assert.ok(electricalHtml.includes('DGM Facility Services'));
  assert.ok(electricalHtml.includes('Doorstep General Maintenance'));
  assert.ok(electricalHtml.includes('Quality Work. Every Time.'));
  assert.ok(electricalHtml.includes('dgmfacilityservices@gmail.com'));
  assert.doesNotMatch(electricalHtml, /<\?php/i, 'Zero PHP allowed in HTML');
  assert.doesNotMatch(electricalHtml, /\sstyle="/i, 'Zero inline styles allowed');
  assert.doesNotMatch(electricalHtml, /\son(click|load|submit|change|mouseover)=/i, 'Zero inline JS handlers allowed');
  assert.doesNotMatch(electricalHtml, /href="tel:/i, 'Unconfirmed tel: link prohibited');
  assert.doesNotMatch(electricalHtml, /wa\.me/i, 'Unconfirmed WhatsApp link prohibited');
  assert.doesNotMatch(electricalHtml, /Managed by Certified Professionals/i, 'Embargoed certification phrase prohibited');
  assert.doesNotMatch(electricalHtml, /\b(24x7|24\/7|same[- ]day guarantee|30[- ]minute|1[- ]hour response)\b/i, 'Unconfirmed emergency/SLA promises prohibited');
  assert.doesNotMatch(electricalHtml, /\b(licensed electrician|government[- ]certified|ISO \d+)\b/i, 'Unverified licensing/certifications prohibited');
  assert.doesNotMatch(electricalHtml, /\b\d+\+\s*(years|clients|projects|technicians|employees)\b/i, 'Fabricated counts/years prohibited');
  assert.doesNotMatch(electricalHtml, /(₹|Rs\.?)\s*\d+/i, 'Unconfirmed pricing prohibited');
  assert.ok(electricalHtml.includes('Not a completed client project photograph'), 'Service visuals must disclose illustrative status');
});
