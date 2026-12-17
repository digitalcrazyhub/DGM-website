import test from 'node:test';
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

import { buildProject } from '../helpers/build-project.mjs';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const PROJECT_ROOT = path.resolve(__dirname, '../..');
const BACKEND_DIR = path.join(PROJECT_ROOT, 'backend');
const DIST_DIR = path.join(PROJECT_ROOT, 'dist');
const NINE_SERVICE_URLS = [
  'electrical-services.html', 'plumbing-services.html', 'ac-services.html',
  'deep-cleaning.html', 'pest-control-services.html', 'painting-services.html',
  'carpentry-services.html', 'structural-repairs.html', 'waterproofing-services.html',
];

test('PHP static build and PHP CMS preview share the authoritative HTML partials', () => {
  buildProject({ projectRoot: PROJECT_ROOT, outputDir: 'dist' });
  const about = fs.readFileSync(path.join(DIST_DIR, 'about.html'), 'utf8');
  const header = fs.readFileSync(path.join(DIST_DIR, 'components', 'header.html'), 'utf8');
  const footer = fs.readFileSync(path.join(DIST_DIR, 'components', 'footer.html'), 'utf8');
  for (const href of NINE_SERVICE_URLS) assert.ok(header.includes(href), `Missing service link ${href}`);
  assert.match(about, /<header id="navbar-container" class="site-header"><\/header>/);
  assert.match(about, /<footer id="footer-container" class="site-footer"><\/footer>/);
  assert.match(footer, /<footer class="c-footer"/);
  assert.match(fs.readFileSync(path.join(DIST_DIR, 'assets', 'js', 'main.js'), 'utf8'), /loadGlobalComponents/);
  assert.match(about, /data-inner-banner/);
  assert.match(about, /class="c-cta-band"/);
  assert.match(header, /data-mobile-nav/);

  const cmsOutput = execFileSync('php', [path.join(BACKEND_DIR, 'tests', 'cms-rendering.php')], {
    cwd: PROJECT_ROOT,
    encoding: 'utf8',
    windowsHide: true,
  });
  assert.match(cmsOutput, /CMS PHP rendering checks passed: \d+ assertions\./);
});

test('project source keeps CSS, JS, images, and components centralized without frontend framework configuration', () => {
  const sourceCss = fs.readFileSync(path.join(PROJECT_ROOT, 'assets', 'css', 'root.css'), 'utf8');
  const builtCss = fs.readFileSync(path.join(DIST_DIR, 'assets', 'css', 'root.css'), 'utf8');
  assert.equal(builtCss, sourceCss);
  assert.ok(fs.existsSync(path.join(PROJECT_ROOT, 'components', 'breadcrumb.html')));
  assert.ok(fs.existsSync(path.join(PROJECT_ROOT, 'components', 'head-base.html')));
  assert.ok(fs.existsSync(path.join(PROJECT_ROOT, 'assets', 'js', 'main.js')));
  assert.equal(fs.existsSync(path.join(PROJECT_ROOT, 'vite.config.mjs')), false);
  assert.equal(fs.existsSync(path.join(PROJECT_ROOT, 'package.json')), false);
  assert.equal(fs.existsSync(path.join(PROJECT_ROOT, 'tsconfig.json')), false);
  assert.equal(fs.existsSync(path.join(PROJECT_ROOT, 'src-templates')), false);
});

test('PHP build output contains the API shim but never backend source, dependencies, or environment files', () => {
  assert.ok(fs.existsSync(path.join(DIST_DIR, 'api', 'index.php')));
  assert.ok(fs.existsSync(path.join(DIST_DIR, '.htaccess')));
  for (const privatePath of ['backend', 'vendor', '.env', 'composer.json', 'composer.lock']) {
    assert.equal(fs.existsSync(path.join(DIST_DIR, privatePath)), false, `Private output leaked: ${privatePath}`);
  }
});
