import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

import { buildProject } from '../helpers/build-project.mjs';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const PROJECT_ROOT = path.resolve(__dirname, '../..');
const PUBLIC_DIR = path.join(PROJECT_ROOT, 'dist');
const DOCS_DIR = path.join(PROJECT_ROOT, 'skills');
const ERROR_HTML_PATH = path.join(PUBLIC_DIR, '404.html');
const ERROR_CSS_PATH = path.join(PUBLIC_DIR, 'assets', 'css', 'pages', '404.css');
const HTACCESS_PATH = path.join(PUBLIC_DIR, '.htaccess');

buildProject({ projectRoot: PROJECT_ROOT });

/**
 * Helper resilient against concurrent `buildProject()` writes inside sibling `build.test.mjs`.
 */
function readCompiled404Html() {
  for (let attempt = 0; attempt < 15; attempt += 1) {
    if (fs.existsSync(ERROR_HTML_PATH)) {
      const content = fs.readFileSync(ERROR_HTML_PATH, 'utf8');
      if (content.includes('</html>')) return content;
    }
    Atomics.wait(new Int32Array(new SharedArrayBuffer(4)), 0, 0, 20);
  }
  return fs.readFileSync(ERROR_HTML_PATH, 'utf8');
}

test('404.html exists with exact title, noindex nofollow robots meta, viewport, canonical, and zero landing-page JSON-LD', () => {
  assert.equal(fs.existsSync(ERROR_HTML_PATH), true, 'Expected compiled public/404.html');
  assert.equal(fs.existsSync(ERROR_CSS_PATH), true, 'Expected dist/assets/css/pages/404.css');

  const html = readCompiled404Html();

  assert.match(html, /<meta name="viewport" content="width=device-width, initial-scale=1\.0">/);
  assert.match(html, /<title>Page Not Found \| DGM Facility Services<\/title>/);
  assert.match(html, /<meta name="robots" content="noindex, nofollow">/);
  assert.match(html, /<link rel="canonical" href="https:\/\/dgmfacilityservices\.com\/404\.html">/);

  // Must NOT present 404 as an indexable service/landing page via JSON-LD
  assert.doesNotMatch(html, /<script type="application\/ld\+json">/i);

  // Exactly one H1
  const h1Matches = html.match(/<h1\b[^>]*>[\s\S]*?<\/h1>/g) || [];
  assert.equal(h1Matches.length, 1, '404.html must have exactly one <h1>');
  assert.match(h1Matches[0], />\s*Oops! Page Not Found\s*</);

  // Skip link and navigation markup are loaded from the shared header component.
  const headerComponent = fs.readFileSync(path.join(PUBLIC_DIR, 'components', 'header.html'), 'utf8');
  assert.equal((headerComponent.match(/class="skip-link"/g) || []).length, 1, 'Expected single shared .skip-link');
  const headerNavSlice = headerComponent.match(/<nav class="c-nav-desktop"[\s\S]*?<\/nav>/)?.[0] || '';
  assert.doesNotMatch(headerNavSlice, /aria-current="page"/);
});

test('404.html displays required content, primary recovery actions, helpful links, shared header/footer, and valid local links', () => {
  const html = readCompiled404Html();

  // Required text copy
  assert.match(html, /<p class="p-404-code">4<span class="p-404-code__accent">0<\/span>4<\/p>/);
  assert.ok(html.includes("The page you&rsquo;re looking for may have been moved, removed, or is temporarily unavailable."));
  assert.ok(html.includes('We can help you find your way back.'));

  // Exact Primary Actions
  assert.match(html, /href="index\.html"[\s\S]*?<span>Back to Homepage<\/span>/);
  assert.match(html, /href="services\.html"[\s\S]*?<span>Explore Our Services<\/span>/);
  assert.match(html, /href="contact\.html"[\s\S]*?<span>Contact Us<\/span>/);

  // Additional Helpful Links
  assert.match(html, /href="about\.html"[\s\S]*?About Us/);
  assert.match(html, /href="services\.html#service-catalogue"[\s\S]*?Residential Services/);
  assert.match(html, /href="services\.html#service-catalogue"[\s\S]*?Commercial Services/);
  assert.match(html, /href="contact\.html\?type=maintenance_contract"[\s\S]*?Maintenance Contracts/);

  // Shared component placeholders; navigation markup is loaded at runtime.
  assert.match(html, /<header id="navbar-container" class="site-header"><\/header>/);
  assert.match(html, /<footer id="footer-container" class="site-footer"><\/footer>/);
  assert.match(fs.readFileSync(path.join(PUBLIC_DIR, 'components', 'header.html'), 'utf8'), /id="mobile-nav-drawer"/);
  assert.doesNotMatch(html, /class="c-float-actions"/);

  // Zero search forms or fake booking controls
  assert.doesNotMatch(html, /<form\b|<input\b|<select\b/i);

  // Every local HTML page href inside <main> resolves to an existing compiled HTML file in public/
  const mainSlice = html.match(/<main[\s\S]*?<\/main>/)?.[0] || '';
  const hrefMatches = [...mainSlice.matchAll(/href="(?!https?:|mailto:|#)([^"]+\.html(?:[?#][^"]*)?)"/g)].map((m) => m[1]);
  assert.ok(hrefMatches.length >= 7, 'Expected primary + helpful local recovery links inside <main>');
  for (const href of hrefMatches) {
    const route = href.split(/[?#]/, 1)[0];
    assert.equal(route.startsWith('/'), false, `404.html local link must be depth-relative: ${route}`);
    const filePath = path.join(PUBLIC_DIR, route);
    assert.equal(fs.existsSync(filePath), true, `Broken local link on 404.html: ${route}`);
  }
});

test('404.html uses relative assets paired with nested ErrorDocument rewrite support, clean CSS, zero invented contact details, and stays excluded from sitemaps & indexable listings', () => {
  const html = readCompiled404Html();
  const css = fs.readFileSync(ERROR_CSS_PATH, 'utf8');

  // Relative paths allow direct serving from both root & XAMPP subdirectories, backed by .htaccess nested asset fallback
  assert.match(html, /<link rel="stylesheet" href="assets\/css\/root\.css">/);
  assert.match(html, /<link rel="stylesheet" href="assets\/css\/global\.css">/);
  assert.match(html, /<link rel="stylesheet" href="assets\/css\/components\.css">/);
  assert.match(html, /<link rel="stylesheet" href="assets\/css\/pages\/404\.css">/);
  assert.match(html, /<script type="module" src="assets\/js\/main\.js"><\/script>/);
  assert.doesNotMatch(html, /(?:src|href)="\/(?:assets|css|js)\//);

  // Reduced motion support
  assert.match(css, /@media\s*\(prefers-reduced-motion:\s*reduce\)/);

  // Clean HTML without PHP, inline styles, trackers, or unconfirmed contact claims
  assert.doesNotMatch(html, /<\?php/i);
  assert.doesNotMatch(html, /\sstyle="/i);
  assert.doesNotMatch(html, /href="tel:/i);
  assert.doesNotMatch(html, /wa\.me/i);
  assert.doesNotMatch(html, /googletagmanager|gtag|fbevents|google-analytics|<iframe/i);
  assert.doesNotMatch(html, /Managed by Certified Professionals/i);

  // Excluded from any XML sitemap in public/ (if present) and excluded from indexable directory pages
  const xmlFiles = fs.readdirSync(PUBLIC_DIR).filter((name) => name.toLowerCase().endsWith('.xml'));
  for (const xmlFile of xmlFiles) {
    const xmlContent = fs.readFileSync(path.join(PUBLIC_DIR, xmlFile), 'utf8');
    assert.equal(xmlContent.includes('404.html'), false, `404.html must never appear in ${xmlFile}`);
  }

  for (const dirPage of ['index.html', 'services.html', 'about.html']) {
    const pageHtml = fs.readFileSync(path.join(PUBLIC_DIR, dirPage), 'utf8');
    assert.equal(
      pageHtml.includes('/404.html'),
      false,
      `404.html must not appear in indexable page links on ${dirPage}`
    );
  }

  // Verify SEO documentation explicitly marks 404.html non-indexable and excluded from sitemap.xml
  const seoDoc = fs.readFileSync(path.join(DOCS_DIR, '09-seo-content-development.md'), 'utf8');
  assert.match(seoDoc, /Root `404\.html` carries `<meta name="robots" content="noindex, nofollow">`, is excluded from `sitemap\.xml`/i);
});

test('Apache .htaccess configures genuine ErrorDocument 404 /404.html without soft-404 rewrites or backend/SQL side effects', () => {
  assert.equal(fs.existsSync(HTACCESS_PATH), true, 'Expected public/.htaccess');
  const htaccess = fs.readFileSync(HTACCESS_PATH, 'utf8');

  // Exact Apache internal ErrorDocument & nested asset rewrite rules
  assert.match(htaccess, /^ErrorDocument\s+404\s+\/404\.html$/m);
  assert.doesNotMatch(htaccess, /ErrorDocument\s+404\s+https?:\/\//i, 'Must not redirect ErrorDocument 404 externally');
  assert.match(htaccess, /RewriteRule \^\.\+\/\(assets\//);

  // Must not force HTTPS on localhost / local XAMPP hosts
  assert.match(htaccess, /RewriteCond %\{HTTP_HOST\} \^(?:www\\\.)?dgmfacilityservices\\\.com\$/);
  assert.match(htaccess, /Options -Indexes/);

  // Production output contains only the API shim; migrations remain private and numbered.
  const migrationFiles = fs
    .readdirSync(path.join(PROJECT_ROOT, 'backend', 'database', 'migrations'))
    .filter((n) => n !== '.gitkeep');
  assert.equal(migrationFiles.every((n) => /^\d{3}_[a-z0-9_]+\.sql$/.test(n)), true);
  assert.equal(fs.existsSync(path.join(PROJECT_ROOT, 'backend', 'app', 'Controllers', 'AdminUserController.php')), false);
  assert.equal(migrationFiles.length, 14);
  assert.equal(migrationFiles.some((n) => n.startsWith('015_')), false);
  const sourceHtaccess = fs.readFileSync(path.join(PROJECT_ROOT, '.htaccess'), 'utf8');
  assert.match(sourceHtaccess, /RewriteRule \^\(\?:backend\|database\|docs\|scripts\|skills\|tests\)/);
  assert.equal(fs.existsSync(path.join(PUBLIC_DIR, 'database')), false);
  assert.equal(fs.existsSync(path.join(PUBLIC_DIR, 'api', 'index.php')), true);
  assert.equal(fs.existsSync(path.join(PUBLIC_DIR, 'backend')), false);
});
