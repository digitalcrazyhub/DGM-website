import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const PUBLIC_DIR = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..', 'dist');

const TWO_LEVEL_INNER_PAGES = [
  { file: 'about.html', h1: 'About Us', crumb: 'About Us' },
  { file: 'services.html', h1: 'Property Maintenance &amp; Facility Services in Chennai', crumb: 'Services' },
  { file: 'residential.html', h1: 'Residential Property Maintenance in Chennai', crumb: 'Residential' },
  { file: 'commercial.html', h1: 'Commercial Property Maintenance in Chennai', crumb: 'Commercial' },
  { file: 'maintenance-contracts.html', h1: 'Property Maintenance Contracts in Chennai', crumb: 'Maintenance Contracts' },
  { file: 'gallery.html', h1: 'DGM Facility Services Gallery', crumb: 'Gallery' },
  { file: 'contact.html', h1: 'Contact Us', crumb: 'Contact' },
  { file: 'privacy-policy.html', h1: 'Privacy Policy', crumb: 'Privacy Policy' },
  { file: 'terms.html', h1: 'Terms &amp; Conditions', crumb: 'Terms &amp; Conditions' },
];

const SERVICE_INNER_PAGES = [
  { file: 'electrical-services.html', crumb: 'Electrical Services' },
  { file: 'plumbing-services.html', crumb: 'Plumbing Services' },
  { file: 'ac-services.html', crumb: 'AC Services' },
  { file: 'deep-cleaning.html', crumb: 'Deep Cleaning' },
  { file: 'pest-control-services.html', crumb: 'Pest Control Services' },
  { file: 'painting-services.html', crumb: 'Painting Services' },
  { file: 'carpentry-services.html', crumb: 'Carpentry Services' },
  { file: 'structural-repairs.html', crumb: 'Structural Repairs' },
  { file: 'waterproofing-services.html', crumb: 'Waterproofing Services' },
];

test('Common Inner Page Banner CSS component defines required brand colors, modifiers, and gold divider', () => {
  const rootCss = fs.readFileSync(path.join(PUBLIC_DIR, 'assets/css/root.css'), 'utf8');
  assert.match(rootCss, /--color-midnight-navy:\s*#0A1E3B;/);
  const css = fs.readFileSync(path.join(PUBLIC_DIR, 'assets/css/components.css'), 'utf8');
  assert.match(css, /\.c-inner-banner\s*\{/);
  assert.match(css, /background-color:\s*var\(--color-midnight-navy\);/);
  assert.match(css, /rgba\(16,\s*45,\s*85,/);
  assert.match(css, /rgba\(37,\s*99,\s*235,/);
  assert.match(css, /\.c-inner-banner__rule[\s\S]*background-color:\s*var\(--color-gold-400\);/);
  assert.match(css, /\.c-inner-banner--height-compact/);
  assert.match(css, /\.c-inner-banner--height-default/);
  assert.match(css, /\.c-inner-banner--height-tall/);
  assert.match(css, /\.c-inner-banner--overlay-light/);
  assert.match(css, /\.c-inner-banner--overlay-medium/);
  assert.match(css, /\.c-inner-banner--overlay-strong/);
  assert.match(css, /\.c-inner-banner--align-left/);
  assert.match(css, /\.c-inner-banner--align-center/);
  assert.match(css, /\.c-inner-banner__bg--pos-center/);
});

test('Homepage and 404 error page remain free of the Common Inner Page Banner', () => {
  const indexHtml = fs.readFileSync(path.join(PUBLIC_DIR, 'index.html'), 'utf8');
  assert.doesNotMatch(indexHtml, /data-inner-banner/);
  assert.doesNotMatch(indexHtml, /class="c-inner-banner\b/);
  assert.match(indexHtml, /data-carousel/);
  assert.match(indexHtml, /class="c-hero-carousel__title">\s*DGM Facility Services\s*<\/h1>/);

  const notFoundHtml = fs.readFileSync(path.join(PUBLIC_DIR, '404.html'), 'utf8');
  assert.doesNotMatch(notFoundHtml, /data-inner-banner/);
  assert.match(notFoundHtml, />\s*Oops! Page Not Found\s*<\/h1>/);
});

test('All 9 top-level and legal inner pages implement Common Inner Page Banner with single H1, dark breadcrumb, gold rule, and existing background image', () => {
  for (const page of TWO_LEVEL_INNER_PAGES) {
    const html = fs.readFileSync(path.join(PUBLIC_DIR, page.file), 'utf8');
    assert.match(html, /class="c-inner-banner\b[^>]*data-inner-banner/, `${page.file} missing .c-inner-banner`);
    assert.match(html, /class="c-breadcrumb c-breadcrumb--dark"/, `${page.file} missing dark breadcrumb`);
    assert.match(html, /class="c-inner-banner__rule"/, `${page.file} missing gold rule`);
    assert.match(html, /class="c-inner-banner__desc"/, `${page.file} missing banner description`);
    assert.ok(html.includes(`aria-current="page">${page.crumb}</span>`), `${page.file} breadcrumb mismatch`);

    const h1Matches = [...html.matchAll(/<h1\b[^>]*>([\s\S]*?)<\/h1>/g)];
    assert.equal(h1Matches.length, 1, `${page.file} must have exactly one <h1>`);
    assert.equal(h1Matches[0][1].trim(), page.h1, `${page.file} H1 text mismatch`);

    assert.doesNotMatch(html, /\sstyle="/i, `${page.file} must have zero inline style attributes`);

    const bgMatch = html.match(/<img\s+class="c-inner-banner__bg[^"]*"\s+src="([^"]+)"/);
    assert.ok(bgMatch, `${page.file} missing .c-inner-banner__bg image`);
    const imgPath = path.join(PUBLIC_DIR, bgMatch[1].replace(/^\//, ''));
    assert.equal(fs.existsSync(imgPath), true, `${page.file} missing banner background file ${bgMatch[1]}`);
  }
});

test('All 9 service inner pages implement 3-level Common Inner Page Banner with Home > Services > Service breadcrumb', () => {
  for (const page of SERVICE_INNER_PAGES) {
    const html = fs.readFileSync(path.join(PUBLIC_DIR, page.file), 'utf8');
    assert.match(html, /class="c-inner-banner\b[^>]*data-inner-banner/, `${page.file} missing .c-inner-banner`);
    assert.match(html, /href="\/services\.html">Services<\/a>/, `${page.file} missing Services parent crumb`);
    assert.ok(html.includes(`aria-current="page">${page.crumb}</span>`), `${page.file} service breadcrumb mismatch`);
    assert.match(html, /class="c-inner-banner__rule"/, `${page.file} missing gold rule`);

    const h1Matches = [...html.matchAll(/<h1\b[^>]*>([\s\S]*?)<\/h1>/g)];
    assert.equal(h1Matches.length, 1, `${page.file} must have exactly one <h1>`);
    assert.match(h1Matches[0][0], /class="c-inner-banner__title"/, `${page.file} H1 must be inside .c-inner-banner`);

    assert.doesNotMatch(html, /\sstyle="/i, `${page.file} must have zero inline style attributes`);

    const bgMatch = html.match(/<img\s+class="c-inner-banner__bg[^"]*"\s+src="([^"]+)"/);
    assert.ok(bgMatch, `${page.file} missing .c-inner-banner__bg image`);
    const imgPath = path.join(PUBLIC_DIR, bgMatch[1].replace(/^\//, ''));
    assert.equal(fs.existsSync(imgPath), true, `${page.file} missing banner background file ${bgMatch[1]}`);
  }
});

test('About and Contact banners display exact required copy', () => {
  const aboutHtml = fs.readFileSync(path.join(PUBLIC_DIR, 'about.html'), 'utf8');
  assert.ok(aboutHtml.includes('DGM Facility Services is a Chennai-based partnership focused on organized property maintenance.'));

  const contactHtml = fs.readFileSync(path.join(PUBLIC_DIR, 'contact.html'), 'utf8');
  assert.ok(contactHtml.includes('Get in touch with our team for your property maintenance requirements.'));
});

test('All 18 inner pages and CSS files contain ONLY the new Common Inner Page Banner and zero legacy inner-hero code', () => {
  const allInner = [...TWO_LEVEL_INNER_PAGES, ...SERVICE_INNER_PAGES];
  for (const page of allInner) {
    const html = fs.readFileSync(path.join(PUBLIC_DIR, page.file), 'utf8');
    const bannerCount = (html.match(/data-inner-banner\b/g) || []).length;
    assert.equal(bannerCount, 1, `${page.file} must have exactly 1 Common Inner Page Banner`);
    assert.doesNotMatch(
      html,
      /class="p-(?:about|services|res|com|con|gal|service|legal|terms)-hero\b/,
      `${page.file} must not contain legacy inner-hero HTML markup`
    );
    assert.doesNotMatch(html, /id="(?:contact|privacy|terms)-hero"/, `${page.file} must not contain legacy hero ID`);
    assert.match(
      html,
      /class="c-inner-banner__bg[^"]*"[\s\S]*?loading="eager"[\s\S]*?fetchpriority="high"/,
      `${page.file} inner banner LCP image must have loading="eager" and fetchpriority="high"`
    );

    const cssFile = page.file.replace('.html', '.css');
    const css = fs.readFileSync(path.join(PUBLIC_DIR, 'assets/css/pages', cssFile), 'utf8');
    assert.doesNotMatch(
      css,
      /\.p-(?:about|services|res|com|con|gal|service|legal|terms)-hero\b/,
      `${cssFile} must not contain legacy inner-hero CSS rules`
    );
  }
});

