import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

import { buildProject } from '../helpers/build-project.mjs';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const PROJECT_ROOT = path.resolve(__dirname, '../..');
const PUBLIC_DIR = path.join(PROJECT_ROOT, 'dist');
const ABOUT_PATH = path.join(PUBLIC_DIR, 'about.html');
const INDEX_PATH = path.join(PUBLIC_DIR, 'index.html');
const HEADER_COMPONENT_PATH = path.join(PUBLIC_DIR, 'components', 'header.html');
const FOOTER_COMPONENT_PATH = path.join(PUBLIC_DIR, 'components', 'footer.html');

const APPROVED_NINE_SERVICES = [
  { name: 'Electrical Services', href: 'electrical-services.html' },
  { name: 'Plumbing Services', href: 'plumbing-services.html' },
  { name: 'AC Services', href: 'ac-services.html' },
  { name: 'Deep Cleaning', href: 'deep-cleaning.html' },
  { name: 'Pest Control Services', href: 'pest-control-services.html' },
  { name: 'Painting Services', href: 'painting-services.html' },
  { name: 'Carpentry Services', href: 'carpentry-services.html' },
  { name: 'Structural Repairs', href: 'structural-repairs.html' },
  { name: 'Waterproofing Services', href: 'waterproofing-services.html' },
];

const CUSTOMER_SEGMENTS = [
  'Residential Maintenance',
  'Commercial Facility Management',
  'Hospital Facility Maintenance',
  'Corporate Office Maintenance',
];

let aboutHtml = '';
let indexHtml = '';
let sharedMarkup = '';

test.before(() => {
  buildProject({ projectRoot: PROJECT_ROOT, includeFixtures: true });
  aboutHtml = fs.readFileSync(ABOUT_PATH, 'utf8');
  indexHtml = fs.readFileSync(INDEX_PATH, 'utf8');
  sharedMarkup = fs.readFileSync(HEADER_COMPONENT_PATH, 'utf8') +
    fs.readFileSync(FOOTER_COMPONENT_PATH, 'utf8');
});

test('about.html has unique SEO metadata distinct from homepage, exact canonical URL, breadcrumb, and single H1', () => {
  const aboutTitle = aboutHtml.match(/<title>([^<]+)<\/title>/);
  const indexTitle = indexHtml.match(/<title>([^<]+)<\/title>/);
  assert.ok(aboutTitle, 'Missing <title> on about.html');
  assert.ok(
    aboutTitle[1].length >= 45 && aboutTitle[1].length <= 65,
    `About title length out of optimal range: ${aboutTitle[1].length}`
  );
  assert.notEqual(aboutTitle[1], indexTitle?.[1], 'about.html title must be unique and not duplicate homepage');
  assert.match(aboutTitle[1], /DGM Facility Services/);
  assert.match(aboutTitle[1], /Chennai/);

  const aboutDesc = aboutHtml.match(/<meta name="description" content="([^"]+)">/);
  const indexDesc = indexHtml.match(/<meta name="description" content="([^"]+)">/);
  assert.ok(aboutDesc, 'Missing meta description on about.html');
  assert.ok(
    aboutDesc[1].length >= 120 && aboutDesc[1].length <= 165,
    `About meta description length out of range: ${aboutDesc[1].length}`
  );
  assert.notEqual(aboutDesc[1], indexDesc?.[1], 'about.html meta description must not duplicate homepage');

  assert.match(aboutHtml, /<meta name="robots" content="index, follow">/);
  assert.match(aboutHtml, /<link rel="canonical" href="https:\/\/dgmfacilityservices\.com\/about\.html">/);
  assert.match(aboutHtml, /<meta property="og:url" content="https:\/\/dgmfacilityservices\.com\/about\.html">/);
  assert.match(aboutHtml, /<meta property="og:locale" content="en_IN">/);

  // Single H1 and proper active nav + breadcrumb
  const h1Matches = aboutHtml.match(/<h1\b/g) || [];
  assert.equal(h1Matches.length, 1, `Expected exactly 1 <h1>, found ${h1Matches.length}`);
  assert.match(aboutHtml, /<header id="navbar-container" class="site-header"><\/header>/);
  assert.match(aboutHtml, /aria-label="Breadcrumb"/);
  assert.match(aboutHtml, /<span class="c-breadcrumb__current" aria-current="page">About Us<\/span>/);
});

test('about.html structured data parses cleanly with verified facts only and matches visible breadcrumb', () => {
  const ldBlocks = Array.from(
    aboutHtml.matchAll(/<script type="application\/ld\+json">([\s\S]*?)<\/script>/g)
  ).map((m) => JSON.parse(m[1]));

  assert.equal(ldBlocks.length, 2, 'Expected AboutPage + BreadcrumbList JSON-LD blocks');

  const aboutPage = ldBlocks.find((b) => b['@type'] === 'AboutPage');
  assert.ok(aboutPage, 'Missing AboutPage JSON-LD');
  assert.equal(aboutPage.url, 'https://dgmfacilityservices.com/about.html');
  assert.equal(aboutPage.mainEntity.name, 'DGM Facility Services');
  assert.equal(aboutPage.mainEntity.alternateName, 'Doorstep General Maintenance');
  assert.equal(aboutPage.mainEntity.email, 'dgmfacilityservices@gmail.com');
  assert.equal(aboutPage.mainEntity.address.postalCode, '600064');
  assert.equal(aboutPage.mainEntity.telephone, undefined, 'Must not include unconfirmed telephone');
  assert.equal(aboutPage.mainEntity.openingHoursSpecification, undefined, 'Must not include unconfirmed hours');
  assert.equal(aboutPage.mainEntity.foundingDate, undefined, 'Must not invent foundingDate');
  assert.equal(aboutPage.mainEntity.numberOfEmployees, undefined, 'Must not invent technician headcount');
  assert.equal(aboutPage.mainEntity.aggregateRating, undefined, 'Must not fabricate ratings');

  const breadcrumb = ldBlocks.find((b) => b['@type'] === 'BreadcrumbList');
  assert.ok(breadcrumb, 'Missing BreadcrumbList JSON-LD');
  assert.equal(breadcrumb.itemListElement.length, 2);
  assert.equal(breadcrumb.itemListElement[0].name, 'Home');
  assert.equal(breadcrumb.itemListElement[1].name, 'About Us');
  assert.equal(breadcrumb.itemListElement[1].item, 'https://dgmfacilityservices.com/about.html');
});

test('about.html presents Homepage About DGM, all 9 approved services, 4 property sectors, and verified company info', () => {
  const aboutServiceCards = aboutHtml.match(/<li class="c-about-service-card">/g) || [];
  assert.equal(aboutServiceCards.length, 9, `Expected exactly 9 service cards on about.html, found ${aboutServiceCards.length}`);

  for (const svc of APPROVED_NINE_SERVICES) {
    assert.ok(aboutHtml.includes(svc.name), `Missing approved service name: ${svc.name}`);
    const hrefCount = (`${aboutHtml}${sharedMarkup}`.match(new RegExp(`href="${svc.href.replace('.', '\\.')}"`, 'g')) || []).length;
    assert.ok(
      hrefCount >= 4,
      `Expected ${svc.href} in desktop nav, mobile nav, About Services section, and footer (found ${hrefCount})`
    );
  }

  for (const segment of CUSTOMER_SEGMENTS) {
    assert.ok(aboutHtml.includes(segment), `Missing customer segment: ${segment}`);
  }

  // Verified company details & tagline
  assert.ok(aboutHtml.includes('DGM Facility Services'));
  assert.ok(aboutHtml.includes('Doorstep General Maintenance'));
  assert.ok(aboutHtml.includes('Quality Work. Every Time.'));
  assert.ok(aboutHtml.includes('dgmfacilityservices@gmail.com'));
  assert.doesNotMatch(aboutHtml, /Who We Are|Our Commitment|Structured Ongoing Property Upkeep|Explore Maintenance Contracts/);
  assert.doesNotMatch(aboutHtml, /Our Business Approach|approach-heading|dgm-about-approach-inspection|c-approach-pillars/);

  // Key internal routes
  for (const route of [
    'index.html',
    'services.html',
    'contact.html',
  ]) {
    assert.ok(aboutHtml.includes(`href="${route}"`), `Missing internal route: ${route}`);
  }
  assert.doesNotMatch(aboutHtml, /href="\/contracts\.html"/, 'Outdated /contracts.html slug must not appear');
});

test('all referenced local CSS, JS, and image assets on about.html exist on disk and hero uses fresh imagery', () => {
  const stylesheets = [
    'assets/css/root.css',
    'assets/css/global.css',
    'assets/css/components.css',
    'assets/css/pages/about.css',
  ];
  let prevIdx = -1;
  for (const href of stylesheets) {
    const idx = aboutHtml.indexOf(`href="${href}"`);
    assert.ok(idx > prevIdx, `Stylesheet out of order or missing: ${href}`);
    prevIdx = idx;
  }

  // Ensure homepage hero image is NOT reused as the About hero
  assert.doesNotMatch(aboutHtml, /dgm-hero-facility-team/, 'About page should use its own dedicated hero visual rather than reusing the homepage hero');

  const assetRefs = new Set();
  for (const match of aboutHtml.matchAll(/(?:src|href)="((?:assets|css|js)\/[^"#?]+)"/g)) {
    assetRefs.add(match[1]);
  }
  for (const match of aboutHtml.matchAll(/srcset="([^"]+)"/g)) {
    for (const part of match[1].split(',')) {
      const url = part.trim().split(/\s+/)[0];
      if (url.startsWith('assets/')) assetRefs.add(url);
    }
  }

  assert.ok(assetRefs.size >= 15, `Expected >= 15 local asset references on about.html, got ${assetRefs.size}`);
  for (const ref of assetRefs) {
    const diskPath = path.join(PUBLIC_DIR, decodeURIComponent(ref.replace(/^\//, '')));
    assert.ok(fs.existsSync(diskPath), `Referenced asset missing on disk: ${ref}`);
    assert.ok(fs.statSync(diskPath).size > 0, `Referenced asset is empty: ${ref}`);
  }

  // Common Inner Page Banner LCP image must be eager + fetchpriority="high"
  assert.match(aboutHtml, /class="c-inner-banner__bg[^"]*"[\s\S]*?loading="eager"[\s\S]*?fetchpriority="high"/);

  // Every <img> must have explicit width, height, and descriptive alt
  for (const imgTag of aboutHtml.match(/<img\b[^>]*>/g) || []) {
    assert.match(imgTag, /\bwidth="\d+"/, `Missing width on img: ${imgTag}`);
    assert.match(imgTag, /\bheight="\d+"/, `Missing height on img: ${imgTag}`);
    assert.match(imgTag, /\balt="[^"]+"/, `Missing descriptive alt on img: ${imgTag}`);
  }
});

test('about.html strictly enforces factual boundaries, zero PHP, zero inline styles, and zero fabricated claims', () => {
  assert.doesNotMatch(aboutHtml, /<\?php/i, 'Zero PHP allowed in HTML');
  assert.doesNotMatch(aboutHtml, /\sstyle="/i, 'Zero inline styles allowed');
  assert.doesNotMatch(aboutHtml, /\son(click|load|submit|change|mouseover)=/i, 'Zero inline JS handlers allowed');
  assert.doesNotMatch(aboutHtml, /href="tel:/i, 'Unconfirmed tel: link prohibited');
  assert.doesNotMatch(aboutHtml, /wa\.me/i, 'Unconfirmed WhatsApp link prohibited');
  assert.doesNotMatch(aboutHtml, /Managed by Certified Professionals/i, 'Embargoed certification phrase prohibited');
  assert.doesNotMatch(aboutHtml, /\b(No\.?\s*1|India'?s leading|most trusted)\b/i, 'Generic hype claims prohibited');
  assert.doesNotMatch(aboutHtml, /\b\d+\+\s*(years|clients|projects|technicians|employees)\b/i, 'Fabricated counts/years prohibited');
  assert.doesNotMatch(aboutHtml, /\b(founded in|established in|since 19\d\d|since 20\d\d)\b/i, 'Invented founding year prohibited');
  assert.ok(aboutHtml.includes('Not a photograph of actual DGM employees'), 'Team visual must honestly disclose illustrative representation');
});
