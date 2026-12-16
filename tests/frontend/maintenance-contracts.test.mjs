import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

import { buildProject } from '../helpers/build-project.mjs';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const PROJECT_ROOT = path.resolve(__dirname, '../..');
const PUBLIC_DIR = path.join(PROJECT_ROOT, 'dist');
const CONTRACTS_PATH = path.join(PUBLIC_DIR, 'maintenance-contracts.html');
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
  path.join(PUBLIC_DIR, 'commercial.html'),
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

let contractsHtml = '';
let priorPagesHtml = [];

test.before(() => {
  buildProject({ projectRoot: PROJECT_ROOT, includeFixtures: true });
  contractsHtml = fs.readFileSync(CONTRACTS_PATH, 'utf8');
  priorPagesHtml = PRIOR_PAGE_PATHS.map((p) => fs.readFileSync(p, 'utf8'));
});

test('maintenance-contracts.html has unique SEO metadata distinct from all 14 prior pages, canonical URL, 2-level breadcrumb, active Contracts nav, and exact single H1', () => {
  const getTitle = (html) => html.match(/<title>([^<]+)<\/title>/)?.[1];
  const getDesc = (html) => html.match(/<meta name="description" content="([^"]+)">/)?.[1];

  const pageTitle = getTitle(contractsHtml);
  assert.ok(pageTitle, 'Missing <title> on maintenance-contracts.html');
  assert.ok(pageTitle.length >= 45 && pageTitle.length <= 65, `Title length out of range: ${pageTitle.length}`);
  assert.match(pageTitle, /Property Maintenance Contracts/i);
  assert.match(pageTitle, /Chennai/);
  assert.match(pageTitle, /DGM Facility Services/);
  for (const priorHtml of priorPagesHtml) {
    assert.notEqual(pageTitle, getTitle(priorHtml));
  }

  const pageDesc = getDesc(contractsHtml);
  assert.ok(pageDesc, 'Missing meta description on maintenance-contracts.html');
  assert.ok(pageDesc.length >= 120 && pageDesc.length <= 165, `Meta description length out of range: ${pageDesc.length}`);
  for (const priorHtml of priorPagesHtml) {
    assert.notEqual(pageDesc, getDesc(priorHtml));
  }

  assert.match(contractsHtml, /<meta name="robots" content="index, follow">/);
  assert.match(contractsHtml, /<link rel="canonical" href="https:\/\/dgmfacilityservices\.com\/maintenance-contracts\.html">/);
  assert.match(contractsHtml, /<meta property="og:url" content="https:\/\/dgmfacilityservices\.com\/maintenance-contracts\.html">/);
  assert.match(contractsHtml, /<meta property="og:locale" content="en_IN">/);
  assert.match(contractsHtml, /<meta name="twitter:card" content="summary_large_image">/);

  // Exact single H1, active Contracts nav link (NOT Services trigger), 2-level Home -> Maintenance Contracts breadcrumb
  const h1Matches = contractsHtml.match(/<h1\b[^>]*>([\s\S]*?)<\/h1>/g) || [];
  assert.equal(h1Matches.length, 1, `Expected exactly 1 <h1>, found ${h1Matches.length}`);
  assert.match(h1Matches[0], />Property Maintenance Contracts in Chennai<\/h1>/);
  assert.match(contractsHtml, /data-nav="maintenance-contracts" aria-current="page"/);
  assert.doesNotMatch(contractsHtml, /c-nav-desktop__trigger is-active/);
  assert.match(contractsHtml, /aria-label="Breadcrumb"/);
  assert.match(contractsHtml, /<a class="c-breadcrumb__link" href="index\.html">Home<\/a>/);
  assert.match(contractsHtml, /<span class="c-breadcrumb__current" aria-current="page">Maintenance Contracts<\/span>/);
});

test('maintenance-contracts.html structured data includes valid WebPage (with exact 9-service ItemList and zero Product/Offer/pricing schema), BreadcrumbList, and synced 5-item FAQPage JSON-LD', () => {
  const ldRawBlocks = Array.from(
    contractsHtml.matchAll(/<script type="application\/ld\+json">([\s\S]*?)<\/script>/g)
  ).map((m) => m[1]);
  const ldBlocks = ldRawBlocks.map((raw) => JSON.parse(raw));

  assert.equal(ldBlocks.length, 3, 'Expected WebPage + BreadcrumbList + FAQPage JSON-LD blocks');

  // Strict prohibition on Product, Offer, PriceSpecification schema
  for (const raw of ldRawBlocks) {
    assert.doesNotMatch(raw, /"@type"\s*:\s*"(Product|Offer|AggregateOffer|PriceSpecification)"/i);
  }

  const webPage = ldBlocks.find((b) => b['@type'] === 'WebPage');
  assert.ok(webPage, 'Missing WebPage JSON-LD');
  assert.equal(webPage.url, 'https://dgmfacilityservices.com/maintenance-contracts.html');
  assert.equal(webPage.mainEntity?.['@type'], 'ItemList');
  assert.equal(webPage.mainEntity?.numberOfItems, 9, 'Structured data must list exactly 9 approved services');
  assert.equal(webPage.mainEntity?.itemListElement?.length, 9);
  for (let i = 0; i < APPROVED_NINE_SERVICES.length; i += 1) {
    assert.equal(webPage.mainEntity.itemListElement[i].name, APPROVED_NINE_SERVICES[i].name);
    assert.equal(
      webPage.mainEntity.itemListElement[i].url,
      `https://dgmfacilityservices.com${APPROVED_NINE_SERVICES[i].href}`
    );
  }

  const breadcrumb = ldBlocks.find((b) => b['@type'] === 'BreadcrumbList');
  assert.ok(breadcrumb, 'Missing BreadcrumbList JSON-LD');
  assert.equal(breadcrumb.itemListElement.length, 2);
  assert.equal(breadcrumb.itemListElement[0].name, 'Home');
  assert.equal(breadcrumb.itemListElement[1].name, 'Maintenance Contracts');
  assert.equal(breadcrumb.itemListElement[1].item, 'https://dgmfacilityservices.com/maintenance-contracts.html');

  const faq = ldBlocks.find((b) => b['@type'] === 'FAQPage');
  assert.ok(faq, 'Missing FAQPage JSON-LD');
  assert.equal(faq.mainEntity.length, 5);
  for (const item of faq.mainEntity) {
    assert.ok(contractsHtml.includes(item.name), `FAQ JSON-LD question missing from HTML: ${item.name}`);
    assert.ok(contractsHtml.includes(item.acceptedAnswer.text), `FAQ JSON-LD answer missing from HTML: ${item.acceptedAnswer.text}`);
  }
});

test('maintenance-contracts.html renders all 12 sections, 6 target audiences, exact 9 approved service cards, 5 non-guaranteed benefits, 4-stage discussion process, and 6 verified strengths', () => {
  // Section 3: 6 target audiences linking to residential.html and commercial.html
  const audienceCards = contractsHtml.match(/<li class="c-audience-card">/g) || [];
  assert.equal(audienceCards.length, 6, `Expected 6 audience cards, found ${audienceCards.length}`);
  for (const audience of [
    'Homeowners',
    'Apartment Owners',
    'Residential Associations',
    'Commercial Property Owners',
    'Office Managers',
    'Building Managers',
  ]) {
    assert.ok(contractsHtml.includes(`<h3 class="c-audience-card__title">${audience}</h3>`), `Missing audience card: ${audience}`);
  }

  // Section 4: Exact 9 approved service cards (no 10th service!)
  const serviceCards = contractsHtml.match(/<li class="c-catalog-card">/g) || [];
  assert.equal(serviceCards.length, 9, `Expected exactly 9 service cards, found ${serviceCards.length}`);
  const seenImages = new Set();
  for (const svc of APPROVED_NINE_SERVICES) {
    assert.ok(contractsHtml.includes(`<h3 class="c-catalog-card__title">${svc.name}</h3>`), `Missing exact service card title: ${svc.name}`);
    assert.ok(contractsHtml.includes(`href="${svc.href}"`), `Missing service detail link: ${svc.href}`);
    assert.ok(contractsHtml.includes(`src="${svc.img}"`), `Missing service SVG visual: ${svc.img}`);
    assert.equal(seenImages.has(svc.img), false, `Duplicate service SVG visual: ${svc.img}`);
    seenImages.add(svc.img);
  }

  // Sections 5 & 6: Residential & Commercial contract sections
  assert.ok(contractsHtml.includes('Residential Maintenance Contracts'));
  assert.ok(contractsHtml.includes('Commercial Maintenance Contracts'));

  // Section 7: Exact 5 general, non-guaranteed planning benefits
  const benefitCards = contractsHtml.match(/<li class="c-benefit-card\b/g) || [];
  assert.equal(benefitCards.length, 5, `Expected 5 benefit cards, found ${benefitCards.length}`);
  for (const benefit of [
    'A Clearer View of Property Maintenance Requirements',
    'Better Understanding of Recurring Maintenance Concerns',
    'Opportunity to Discuss Relevant Services Together',
    'Clearer Discussion of Work Scope and Expectations',
    'A Defined Discussion Process Before Agreeing to Work',
  ]) {
    assert.ok(contractsHtml.includes(benefit), `Missing planning benefit: ${benefit}`);
  }

  // Section 8: Exact 4-stage DGM Maintenance Contract Discussion Process
  const steps = contractsHtml.match(/<li class="c-process-step">/g) || [];
  assert.equal(steps.length, 4, `Expected 4 discussion stages, found ${steps.length}`);
  for (const stepTitle of [
    'Share Your Property Details and Requirements',
    'Discuss the Relevant Maintenance Services',
    'Review and Confirm the Proposed Scope and Terms',
    'Proceed with the Mutually Agreed Arrangement',
  ]) {
    assert.ok(contractsHtml.includes(stepTitle), `Missing process step: ${stepTitle}`);
  }

  // Section 9: 6 verified strengths + /about.html & /services.html links
  const whyCards = contractsHtml.match(/<li class="c-why-card">/g) || [];
  assert.equal(whyCards.length, 6, `Expected 6 verified strength cards, found ${whyCards.length}`);
  for (const strength of [
    'Chennai-Based Business',
    'Own Technician Team',
    'Residential &amp; Commercial Property Maintenance',
    'Nine Approved Services',
    'Maintenance Contract Model',
    'Clear Scope Discussion',
  ]) {
    assert.ok(contractsHtml.includes(strength), `Missing verified strength: ${strength}`);
  }

  // Required internal routes
  for (const route of ['/index.html', '/about.html', '/services.html', '/residential.html', '/commercial.html', '/contact.html']) {
    assert.ok(contractsHtml.includes(`href="${route}"`), `Missing required internal route: ${route}`);
  }
});

test('all referenced local CSS, JS, and fresh contract planning image assets exist on disk with proper LCP, dimensions, and lazy loading', () => {
  const stylesheets = [
    'assets/css/root.css',
    'assets/css/global.css',
    'assets/css/components.css',
    'assets/css/pages/maintenance-contracts.css',
  ];
  let prevIdx = -1;
  for (const href of stylesheets) {
    const idx = contractsHtml.indexOf(`href="${href}"`);
    assert.ok(idx > prevIdx, `Stylesheet out of order or missing: ${href}`);
    prevIdx = idx;
  }

  // Must use original contracts visuals, never repeating residential/commercial/service hero images
  assert.ok(contractsHtml.includes('dgm-contracts-hero-chennai'));
  assert.ok(contractsHtml.includes('dgm-contracts-residential-planning'));
  assert.ok(contractsHtml.includes('dgm-contracts-commercial-planning'));
  for (const reusedHero of [
    /dgm-residential-hero-chennai/,
    /dgm-commercial-hero-chennai/,
    /dgm-hero-facility-team/,
    /dgm-about-hero-property/,
    /dgm-services-hero-chennai/,
    /dgm-contracts-inspection/,
  ]) {
    assert.doesNotMatch(contractsHtml, reusedHero, `Must not repeat existing hero/sector image: ${reusedHero}`);
  }

  const assetRefs = new Set();
  for (const match of contractsHtml.matchAll(/(?:src|href)="((?:assets|css|js)\/[^"#?]+)"/g)) {
    assetRefs.add(match[1]);
  }
  for (const match of contractsHtml.matchAll(/srcset="([^"]+)"/g)) {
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

  // Common Inner Page Banner eager + fetchpriority="high"; explicit width/height/alt on every img
  assert.match(contractsHtml, /class="c-inner-banner__bg[^"]*"[\s\S]*?loading="eager"[\s\S]*?fetchpriority="high"/);

  for (const imgTag of contractsHtml.match(/<img\b[^>]*>/g) || []) {
    assert.match(imgTag, /\bwidth="\d+"/, `Missing width on img: ${imgTag}`);
    assert.match(imgTag, /\bheight="\d+"/, `Missing height on img: ${imgTag}`);
    assert.match(imgTag, /\balt="[^"]+"/, `Missing descriptive alt on img: ${imgTag}`);
  }
});

test('maintenance-contracts.html strictly enforces factual boundaries with zero fictional packages, prices, visit frequencies, schedules, SLAs, warranties, or guarantees', () => {
  assert.ok(contractsHtml.includes('DGM Facility Services'));
  assert.ok(contractsHtml.includes('Doorstep General Maintenance'));
  assert.ok(contractsHtml.includes('Quality Work. Every Time.'));
  assert.ok(contractsHtml.includes('dgmfacilityservices@gmail.com'));
  assert.ok(contractsHtml.includes('Not a completed client project photograph'));
  assert.doesNotMatch(contractsHtml, /<\?php/i, 'Zero PHP allowed in HTML');
  assert.doesNotMatch(contractsHtml, /\sstyle="/i, 'Zero inline styles allowed');
  assert.doesNotMatch(contractsHtml, /\son(click|load|submit|change|mouseover)=/i, 'Zero inline JS handlers allowed');
  assert.doesNotMatch(contractsHtml, /href="tel:/i, 'Unconfirmed tel: link prohibited');
  assert.doesNotMatch(contractsHtml, /wa\.me/i, 'Unconfirmed WhatsApp link prohibited');
  assert.doesNotMatch(contractsHtml, /Managed by Certified Professionals/i, 'Embargoed certification phrase prohibited');
  assert.doesNotMatch(
    contractsHtml,
    /\b(Basic Plan|Standard Plan|Premium Plan|Silver Plan|Gold Plan|Platinum Plan|Enterprise Plan|Basic Package|Standard Package|Premium Package|monthly fee|per month|quarterly visits?|monthly visits?|weekly visits?|12 visits|24x7|24\/7|emergency response|same[- ]day|30[- ]minute|1[- ]hour response|ISO \d+|warranty|auto[- ]renewal|lock[- ]in|guaranteed savings|zero breakdowns?|uninterrupted operations?|SLA)\b/i,
    'Unconfirmed packages, fees, visit frequencies, schedules, SLAs, warranties, or guarantees prohibited'
  );
  assert.doesNotMatch(contractsHtml, /\b\d+\+\s*(years|clients|projects|technicians|employees|contracts|buildings)\b/i, 'Fabricated counts/years prohibited');
  assert.doesNotMatch(contractsHtml, /(₹|Rs\.?)\s*\d+/i, 'Unconfirmed pricing prohibited');
});
