import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';

import { buildProject } from '../helpers/build-project.mjs';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const PROJECT_ROOT = path.resolve(__dirname, '../..');
const BUILD_SCRIPT = path.join(PROJECT_ROOT, 'scripts', 'build.php');
const PAGE_NAMES = [
  'index.html', 'about.html', 'services.html', 'electrical-services.html',
  'plumbing-services.html', 'ac-services.html', 'deep-cleaning.html',
  'pest-control-services.html', 'painting-services.html', 'carpentry-services.html',
  'structural-repairs.html', 'waterproofing-services.html', 'residential.html',
  'commercial.html', 'maintenance-contracts.html', 'gallery.html', 'contact.html',
  'privacy-policy.html', 'terms.html', '404.html',
];

test('PHP CLI assembler creates a standalone deployable tree without exposing backend files', (t) => {
  const outputDir = `build-test-${process.pid}-${Date.now()}`;
  const outputRoot = path.join(PROJECT_ROOT, outputDir);
  t.after(() => fs.rmSync(outputRoot, { recursive: true, force: true, maxRetries: 5, retryDelay: 100 }));
  const { builtFiles, copiedStyles } = buildProject({ projectRoot: PROJECT_ROOT, outputDir });
  assert.equal(builtFiles.length, 40);
  for (const page of PAGE_NAMES) assert.ok(fs.existsSync(path.join(outputRoot, page)), `Missing compiled ${page}`);
  for (const page of [
    'admin/index.html',
    'admin/dashboard.html',
    'admin/pages/index.html',
    'admin/pages/create.html',
    'admin/pages/edit.html',
    'admin/sections/index.html',
    'admin/services/index.html',
    'admin/media/index.html',
    'admin/navigation/index.html',
    'admin/footer/index.html',
    'admin/design/index.html',
    'admin/seo/index.html',
    'admin/settings/index.html',
    'admin/enquiries/index.html',
    'admin/notifications/index.html',
    'admin/activity/index.html',
    'admin/users/index.html',
    'auth/login.html',
    'account/profile.html',
    'account/settings.html',
  ]) {
    assert.ok(fs.existsSync(path.join(outputRoot, page)), `Missing compiled ${page}`);
  }
  assert.equal(copiedStyles.length, 24);
  for (const mod of [
    'login.js', 'api.js', 'shell.js', 'dashboard.js', 'account.js',
    'enquiries.js', 'notifications.js', 'activity.js', 'users.js',
    'pages.js', 'sections.js', 'services.js', 'media.js',
    'navigation.js', 'footer.js', 'design.js', 'seo.js', 'settings.js',
  ]) {
    assert.ok(fs.existsSync(path.join(outputRoot, 'assets/js/admin', mod)), `Missing compiled admin JS module ${mod}`);
  }
  assert.ok(fs.existsSync(path.join(outputRoot, 'assets/images/brand/DGM Logo.png')));
  assert.ok(fs.existsSync(path.join(outputRoot, 'api/index.php')));
  assert.ok(fs.existsSync(path.join(outputRoot, '.htaccess')));

  const compiledHome = fs.readFileSync(path.join(outputRoot, 'index.html'), 'utf8');
  assert.match(compiledHome, /href="assets\/css\/root\.css"/);
  assert.match(compiledHome, /src="assets\/js\/main\.js"/);
  assert.doesNotMatch(compiledHome, /@include|@page|\{\{/);
  assert.match(compiledHome, /aria-roledescription="carousel"/);
  const compiledHtaccess = fs.readFileSync(path.join(outputRoot, '.htaccess'), 'utf8');
  assert.doesNotMatch(compiledHtaccess, /@dev-root-start/);
  assert.equal(fs.existsSync(path.join(outputRoot, 'backend')), false);
  assert.equal(fs.existsSync(path.join(outputRoot, '.env')), false);
  assert.equal(fs.existsSync(path.join(outputRoot, 'composer.json')), false);
  assert.equal(fs.existsSync(path.join(outputRoot, '_foundation-preview.html')), false);
});

test('PHP CLI assembler rejects missing components and protected output locations', (t) => {
  const tempRoot = fs.mkdtempSync(path.join(os.tmpdir(), 'dgm-php-build-'));
  t.after(() => fs.rmSync(tempRoot, { recursive: true, force: true }));
  fs.mkdirSync(path.join(tempRoot, 'components'));
  fs.writeFileSync(path.join(tempRoot, 'index.html'), '<!-- @include components/missing.html -->', 'utf8');

  const getCliError = (args) => {
    try {
      execFileSync('php', args, { encoding: 'utf8', windowsHide: true });
    } catch (error) {
      return String(error.stderr ?? error.stdout ?? error.message);
    }
    return '';
  };
  assert.match(getCliError([BUILD_SCRIPT, `--root=${tempRoot}`, '--output=release']), /Missing or disallowed component/);
  assert.match(getCliError([BUILD_SCRIPT, `--root=${PROJECT_ROOT}`, '--output=backend']), /cannot replace the project root or be written inside backend/);
});

test('root pages, components, and fixtures have a single editable location', () => {
  for (const page of PAGE_NAMES) assert.ok(fs.existsSync(path.join(PROJECT_ROOT, page)));
  for (const component of ['header.html', 'footer.html', 'global-cta.html', 'inner-banner.html', 'breadcrumb.html', 'head-base.html']) {
    assert.ok(fs.existsSync(path.join(PROJECT_ROOT, 'components', component)));
  }
  assert.ok(fs.existsSync(path.join(PROJECT_ROOT, 'tests/fixtures/foundation-test.html')));
  assert.ok(fs.existsSync(path.join(PROJECT_ROOT, 'tests/fixtures/foundation-test.css')));
  assert.equal(fs.existsSync(path.join(PROJECT_ROOT, 'src-templates')), false);
});
