import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

import { buildProject } from '../helpers/build-project.mjs';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const PROJECT_ROOT = path.resolve(__dirname, '../..');
const PUBLIC_DIR = path.join(PROJECT_ROOT, 'dist');
const AC_PATH = path.join(PUBLIC_DIR, 'ac-services.html');
const INDEX_PATH = path.join(PUBLIC_DIR, 'index.html');
const ABOUT_PATH = path.join(PUBLIC_DIR, 'about.html');
const SERVICES_PATH = path.join(PUBLIC_DIR, 'services.html');
const ELECTRICAL_PATH = path.join(PUBLIC_DIR, 'electrical-services.html');
const PLUMBING_PATH = path.join(PUBLIC_DIR, 'plumbing-services.html');

const RELATED_SERVICES = [
  { name: 'Electrical Services', href: 'electrical-services.html', img: 'assets/images/services/dgm-service-electrical-800w.svg' },
  { name: 'Plumbing Services', href: 'plumbing-services.html', img: 'assets/images/services/dgm-service-plumbing-800w.svg' },
  { name: 'Deep Cleaning', href: '/deep-cleaning.html', img: 'assets/images/services/dgm-service-deep-cleaning-800w.svg' },
  { name: 'Waterproofing Services', href: 'waterproofing-services.html', img: 'assets/images/services/dgm-service-waterproofing-800w.svg' },
];

let acHtml = '';
let indexHtml = '';
let aboutHtml = '';
let servicesHtml = '';
let electricalHtml = '';
let plumbingHtml = '';

test.before(() => {
  buildProject({ projectRoot: PROJECT_ROOT, includeFixtures: true });
  acHtml = fs.readFileSync(AC_PATH, 'utf8');
  indexHtml = fs.readFileSync(INDEX_PATH, 'utf8');
  aboutHtml = fs.readFileSync(ABOUT_PATH, 'utf8');
  servicesHtml = fs.readFileSync(SERVICES_PATH, 'utf8');
  electricalHtml = fs.readFileSync(ELECTRICAL_PATH, 'utf8');
  plumbingHtml = fs.readFileSync(PLUMBING_PATH, 'utf8');
});

test('ac-services.html has exact unique SEO metadata distinct from all prior pages, canonical URL, 3-level breadcrumb, and single H1', () => {
  const getTitle = (html) => html.match(/<title>([^<]+)<\/title>/)?.[1];
  const getDesc = (html) => html.match(/<meta name="description" content="([^"]+)">/)?.[1];

  const acTitle = getTitle(acHtml);
  assert.equal(acTitle, 'AC Services in Chennai | DGM Facility Services');
  for (const priorHtml of [indexHtml, aboutHtml, servicesHtml, electricalHtml, plumbingHtml]) {
    assert.notEqual(acTitle, getTitle(priorHtml));
  }

  const acDesc = getDesc(acHtml);
  assert.ok(acDesc, 'Missing meta description on ac-services.html');
  assert.ok(acDesc.length >= 120 && acDesc.length <= 165, `Meta description length out of range: ${acDesc.length}`);
  for (const priorHtml of [indexHtml, aboutHtml, servicesHtml, electricalHtml, plumbingHtml]) {
    assert.notEqual(acDesc, getDesc(priorHtml));
  }

  assert.match(acHtml, /<meta name="robots" content="index, follow">/);
  assert.match(acHtml, /<link rel="canonical" href="https:\/\/dgmfacilityservices\.com\/ac-services\.html">/);
  assert.match(acHtml, /<meta property="og:url" content="https:\/\/dgmfacilityservices\.com\/ac-services\.html">/);
  assert.match(acHtml, /<meta property="og:locale" content="en_IN">/);
  assert.match(acHtml, /<meta name="twitter:card" content="summary_large_image">/);

  // Single H1, active Services nav + active AC Services dropdown link, 3-level breadcrumb
  const h1Matches = acHtml.match(/<h1\b/g) || [];
  assert.equal(h1Matches.length, 1, `Expected exactly 1 <h1>, found ${h1Matches.length}`);
  assert.match(acHtml, /c-nav-desktop__trigger is-active/);
  assert.match(acHtml, /data-nav="ac-services" aria-current="page"/);
  assert.match(acHtml, /aria-label="Breadcrumb"/);
  assert.match(acHtml, /<a class="c-breadcrumb__link" href="index\.html">Home<\/a>/);
  assert.match(acHtml, /<a class="c-breadcrumb__link" href="services\.html">Services<\/a>/);
  assert.match(acHtml, /<span class="c-breadcrumb__current" aria-current="page">AC Services<\/span>/);
});

test('ac-services.html structured data includes valid Service, 3-level BreadcrumbList, and synced FAQPage JSON-LD', () => {
  const ldBlocks = Array.from(
    acHtml.matchAll(/<script type="application\/ld\+json">([\s\S]*?)<\/script>/g)
  ).map((m) => JSON.parse(m[1]));

  assert.equal(ldBlocks.length, 3, 'Expected Service + BreadcrumbList + FAQPage JSON-LD blocks');

  const serviceSchema = ldBlocks.find((b) => b['@type'] === 'Service');
  assert.ok(serviceSchema, 'Missing Service JSON-LD');
  assert.equal(serviceSchema.serviceType, 'AC Services');
  assert.equal(serviceSchema.url, 'https://dgmfacilityservices.com/ac-services.html');
  assert.equal(serviceSchema.areaServed?.name, 'Chennai');
  assert.equal(serviceSchema.provider?.name, 'DGM Facility Services');

  const breadcrumb = ldBlocks.find((b) => b['@type'] === 'BreadcrumbList');
  assert.ok(breadcrumb, 'Missing BreadcrumbList JSON-LD');
  assert.equal(breadcrumb.itemListElement.length, 3);
  assert.equal(breadcrumb.itemListElement[0].name, 'Home');
  assert.equal(breadcrumb.itemListElement[1].name, 'Services');
  assert.equal(breadcrumb.itemListElement[1].item, 'https://dgmfacilityservices.com/services.html');
  assert.equal(breadcrumb.itemListElement[2].name, 'AC Services');
  assert.equal(breadcrumb.itemListElement[2].item, 'https://dgmfacilityservices.com/ac-services.html');

  const faq = ldBlocks.find((b) => b['@type'] === 'FAQPage');
  assert.ok(faq, 'Missing FAQPage JSON-LD');
  assert.equal(faq.mainEntity.length, 5);
  for (const item of faq.mainEntity) {
    assert.ok(acHtml.includes(item.name), `FAQ JSON-LD question missing from HTML: ${item.name}`);
    assert.ok(acHtml.includes(item.acceptedAnswer.text), `FAQ JSON-LD answer missing from HTML: ${item.acceptedAnswer.text}`);
  }
});

test('ac-services.html covers all 8 AC work types, 5 common requirements + electrical safety advisory, 4-stage approach, and exact related service links', () => {
  const scopeCards = acHtml.match(/<li class="c-scope-card">/g) || [];
  assert.equal(scopeCards.length, 8, `Expected 8 AC scope cards, found ${scopeCards.length}`);

  for (const topic of [
    'AC Inspection and Basic Troubleshooting',
    'Air Filter Cleaning and Maintenance',
    'Indoor Unit Cleaning',
    'Outdoor Unit Visual Inspection',
    'Cooling Performance Checks',
    'Drain Pipe and Water Leakage Inspection',
    'AC Installation and Relocation Coordination',
    'General AC Preventive Maintenance',
  ]) {
    assert.ok(acHtml.includes(topic), `Missing AC maintenance category: ${topic}`);
  }

  // Residential, commercial, 5 common situations, and safety advisory
  assert.ok(acHtml.includes('Independent Houses'));
  assert.ok(acHtml.includes('Apartments'));
  assert.ok(acHtml.includes('Residential Associations'));
  assert.ok(acHtml.includes('Offices'));
  assert.ok(acHtml.includes('Commercial Properties'));
  assert.ok(acHtml.includes('Building Managers'));

  const situationCards = acHtml.match(/<li class="c-situation-card\b/g) || [];
  assert.equal(situationCards.length, 5, `Expected 5 common AC situation cards, found ${situationCards.length}`);
  for (const sit of [
    'Reduced Cooling Performance',
    'Dust Accumulation in Filters',
    'Water Leakage from Indoor Units',
    'Unusual Noise or Airflow Problems',
    'Routine Preventive Maintenance',
  ]) {
    assert.ok(acHtml.includes(sit), `Missing common AC situation: ${sit}`);
  }

  assert.match(acHtml, /Safety Advisory: Electrical Compartments &amp; Unusual Smells/i);
  assert.match(acHtml, /burning smell/i);
  assert.match(acHtml, /role="note"/);

  // 4-step realistic DGM Service Approach
  const steps = acHtml.match(/<li class="c-process-step">/g) || [];
  assert.equal(steps.length, 4, `Expected 4 DGM Service Approach steps, found ${steps.length}`);
  for (const stage of [
    'Share the Requirement',
    'Discuss the Requirement',
    'Coordinate Service',
    'Proceed to Agreed Scope',
  ]) {
    assert.ok(acHtml.includes(stage), `Missing DGM Service Approach stage: ${stage}`);
  }

  // 4 related service cards with exact Prompt 10 approved URLs
  const relatedCards = acHtml.match(/<li class="c-related-card">/g) || [];
  assert.equal(relatedCards.length, 4, `Expected 4 related service cards, found ${relatedCards.length}`);
  for (const rel of RELATED_SERVICES) {
    assert.ok(acHtml.includes(rel.name), `Missing related service: ${rel.name}`);
    assert.ok(acHtml.includes(`href="${rel.href}"`), `Missing related service href: ${rel.href}`);
    assert.ok(acHtml.includes(`src="${rel.img}"`), `Missing related service image: ${rel.img}`);
  }

  for (const route of ['/index.html', '/services.html', '/residential.html', '/commercial.html', '/maintenance-contracts.html', '/contact.html']) {
    assert.ok(acHtml.includes(`href="${route}"`), `Missing internal route: ${route}`);
  }
});

test('all referenced local CSS, JS, and distinct AC image assets exist on disk with proper LCP and lazy loading', () => {
  const stylesheets = [
    'assets/css/root.css',
    'assets/css/global.css',
    'assets/css/components.css',
    'assets/css/pages/ac-services.css',
  ];
  let prevIdx = -1;
  for (const href of stylesheets) {
    const idx = acHtml.indexOf(`href="${href}"`);
    assert.ok(idx > prevIdx, `Stylesheet out of order or missing: ${href}`);
    prevIdx = idx;
  }

  // Must use fresh AC visuals, never reusing homepage/about/services/electrical/plumbing hero images
  assert.ok(acHtml.includes('dgm-ac-hero-unit'));
  assert.ok(acHtml.includes('dgm-ac-residential-chennai'));
  assert.ok(acHtml.includes('dgm-ac-commercial-office'));
  assert.doesNotMatch(acHtml, /dgm-hero-facility-team/);
  assert.doesNotMatch(acHtml, /dgm-about-hero-property/);
  assert.doesNotMatch(acHtml, /dgm-services-hero-chennai/);
  assert.doesNotMatch(acHtml, /dgm-electrical-hero-distribution-board/);
  assert.doesNotMatch(acHtml, /dgm-plumbing-hero-fittings/);

  const assetRefs = new Set();
  for (const match of acHtml.matchAll(/(?:src|href)="((?:assets|css|js)\/[^"#?]+)"/g)) {
    assetRefs.add(match[1]);
  }
  for (const match of acHtml.matchAll(/srcset="([^"]+)"/g)) {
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

  assert.match(acHtml, /class="c-inner-banner__bg[^"]*"[\s\S]*?loading="eager"[\s\S]*?fetchpriority="high"/);

  for (const imgTag of acHtml.match(/<img\b[^>]*>/g) || []) {
    assert.match(imgTag, /\bwidth="\d+"/, `Missing width on img: ${imgTag}`);
    assert.match(imgTag, /\bheight="\d+"/, `Missing height on img: ${imgTag}`);
    assert.match(imgTag, /\balt="[^"]+"/, `Missing descriptive alt on img: ${imgTag}`);
  }
});

test('ac-services.html strictly enforces factual boundaries, zero unconfirmed AC specialist claims, zero brand names, zero PHP, and zero inline styles', () => {
  assert.ok(acHtml.includes('DGM Facility Services'));
  assert.ok(acHtml.includes('Doorstep General Maintenance'));
  assert.ok(acHtml.includes('Quality Work. Every Time.'));
  assert.ok(acHtml.includes('dgmfacilityservices@gmail.com'));
  assert.doesNotMatch(acHtml, /<\?php/i, 'Zero PHP allowed in HTML');
  assert.doesNotMatch(acHtml, /\sstyle="/i, 'Zero inline styles allowed');
  assert.doesNotMatch(acHtml, /\son(click|load|submit|change|mouseover)=/i, 'Zero inline JS handlers allowed');
  assert.doesNotMatch(acHtml, /href="tel:/i, 'Unconfirmed tel: link prohibited');
  assert.doesNotMatch(acHtml, /wa\.me/i, 'Unconfirmed WhatsApp link prohibited');
  assert.doesNotMatch(acHtml, /Managed by Certified Professionals/i, 'Embargoed certification phrase prohibited');
  assert.doesNotMatch(acHtml, /\b(refrigerant|gas refill|gas refilling|gas charging|gas top-up|compressor repair|pcb repair|chiller plant|vrf|vrv)\b/i, 'Unconfirmed specialist refrigerant/compressor/industrial HVAC claims prohibited');
  const visibleText = acHtml.replace(/<script[\s\S]*?<\/script>/gi, ' ').replace(/<[^>]+>/g, ' ');
  assert.doesNotMatch(visibleText, /\b(Daikin|Voltas|Blue Star|Hitachi|O General|Mitsubishi|Carrier|Samsung|LG|Lloyd|Panasonic|Whirlpool|authorised service|authorized service)\b/i, 'Unconfirmed AC brand names or authorised service-centre claims prohibited');
  assert.doesNotMatch(acHtml, /\b(24x7|24\/7|same[- ]day guarantee|30[- ]minute|1[- ]hour response)\b/i, 'Unconfirmed emergency/SLA promises prohibited');
  assert.doesNotMatch(acHtml, /\b(licensed technician|government[- ]certified|ISO \d+|warranty)\b/i, 'Unverified licensing/certifications/warranties prohibited');
  assert.doesNotMatch(acHtml, /\b\d+\+\s*(years|clients|projects|technicians|employees)\b/i, 'Fabricated counts/years prohibited');
  assert.doesNotMatch(acHtml, /(₹|Rs\.?)\s*\d+/i, 'Unconfirmed pricing prohibited');
  assert.ok(acHtml.includes('Not a completed client project photograph'), 'Service visuals must disclose illustrative status');
});
