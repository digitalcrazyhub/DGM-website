import test from 'node:test';
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const BACKEND_DIR = path.resolve(__dirname, '..');
const PROJECT_ROOT = path.resolve(BACKEND_DIR, '..');

test('CmsPublishingPreviewService exports a private JSON snapshot and renders private previews in PHP', () => {
  const servicePath = path.join(BACKEND_DIR, 'app/Services/CmsPublishingPreviewService.php');
  const service = fs.readFileSync(servicePath, 'utf8');
  assert.match(service, /declare\(strict_types=1\);/);
  assert.match(service, /exportSnapshot/);
  assert.match(service, /generatePreview/);
  assert.match(service, /cms-build-data\.json/);
  assert.match(service, /build-manifest\.json/);
  assert.match(service, /CMS preview output must stay in backend\/storage\/cms-preview/);
  assert.doesNotMatch(service, /Node\.js|node:fs|child_process/i);
});

test('PHP CMS renderer preserves registered component output, shared partials, escaping, and URL policy', () => {
  const testScript = path.join(BACKEND_DIR, 'tests/cms-rendering.php');
  const output = execFileSync('php', [testScript], { cwd: PROJECT_ROOT, encoding: 'utf8', windowsHide: true });
  const match = output.match(/CMS PHP rendering checks passed: (\d+) assertions\./);
  assert.ok(match, `Unexpected cms-rendering.php output: ${output}`);
  assert.ok(Number(match[1]) >= 75, `Expected at least 75 CMS rendering assertions, got ${match[1]}`);
});

test('CMS preview resolves page-specific CSS, avoids inline styles, and keeps strict .htaccess CSP intact', () => {
  const service = fs.readFileSync(path.join(BACKEND_DIR, 'app/Services/CmsPublishingPreviewService.php'), 'utf8');
  const designCtrl = fs.readFileSync(path.join(BACKEND_DIR, 'app/Controllers/CmsDesignSettingsController.php'), 'utf8');
  const sectionsJs = fs.readFileSync(path.join(PROJECT_ROOT, 'assets/js/admin/sections.js'), 'utf8');
  const htaccess = fs.readFileSync(path.join(PROJECT_ROOT, '.htaccess'), 'utf8');

  assert.doesNotMatch(service, /<style\b/i, 'Preview service must never emit inline <style> tags');
  assert.match(service, /resolvePageStylesheetHrefs/);
  assert.match(service, /\/api\/v1\/admin\/cms\/design-tokens\.php\?format=css/);
  assert.match(designCtrl, /Response::css\(/);
  assert.match(sectionsJs, /includeHomeCss = false/);

  const cspLines = htaccess.split(/\r?\n/).filter((line) => line.includes('Header always set Content-Security-Policy'));
  assert.equal(cspLines.length >= 2, true, 'Expected .htaccess HTTP/HTTPS CSP lines');
  for (const line of cspLines) {
    assert.doesNotMatch(line, /'unsafe-inline'/, '.htaccess CSP must never allow unsafe-inline');
    assert.match(line, /style-src 'self' https:\/\/fonts\.googleapis\.com;/, 'Strict style-src policy must remain intact');
    assert.doesNotMatch(line, /style-src[^;]*\*/, 'style-src must never contain wildcard sources');
  }
});

test('CmsNavigationRepository exposes the menu and footer data required by the PHP preview service', () => {
  const repoPath = path.join(BACKEND_DIR, 'app/Repositories/CmsNavigationRepository.php');
  const repoSrc = fs.readFileSync(repoPath, 'utf8');
  assert.match(repoSrc, /public function listMenus\(\):\s*array/);
  assert.match(repoSrc, /public function listFooterColumns\(\):\s*array/);
});

test('PHP preview reuses shared HTML partials and keeps private generated files out of the production webroot', () => {
  const service = fs.readFileSync(path.join(BACKEND_DIR, 'app/Services/CmsPublishingPreviewService.php'), 'utf8');
  const renderer = fs.readFileSync(path.join(BACKEND_DIR, 'app/Services/SharedPartialRenderer.php'), 'utf8');
  const cli = fs.readFileSync(path.join(BACKEND_DIR, 'bin/cms-preview.php'), 'utf8');
  assert.match(service, /SharedPartialRenderer/);
  assert.doesNotMatch(service, /<header class="c-header"/);
  assert.doesNotMatch(service, /<footer class="c-footer"/);
  assert.doesNotMatch(service, /<section class="c-cta-band"/);
  assert.match(renderer, /header\.html/);
  assert.match(renderer, /footer\.html/);
  assert.match(renderer, /global-cta\.html/);
  assert.match(renderer, /inner-banner\.html/);
  assert.match(cli, /PHP_SAPI !== 'cli'/);
  assert.match(cli, /generatePreview\(\)/);
  assert.equal(fs.existsSync(path.join(PROJECT_ROOT, 'scripts/cms-publisher.mjs')), false);
});

test('CMS publishing route uses a staged static release and does not expose private storage', () => {
  const releasePath = path.join(BACKEND_DIR, 'app/Services/CmsReleaseService.php');
  const ctrlPath = path.join(BACKEND_DIR, 'app/Controllers/CmsPageController.php');
  const routesPath = path.join(BACKEND_DIR, 'app/Routes/api.php');
  const entryPath = path.join(BACKEND_DIR, 'public/api/v1/admin/cms/page-publish.php');
  const pagesJsPath = path.join(PROJECT_ROOT, 'assets/js/admin/pages.js');

  for (const file of [releasePath, ctrlPath, entryPath]) {
    assert.equal(fs.existsSync(file), true, `Missing publishing file: ${file}`);
  }

  const release = fs.readFileSync(releasePath, 'utf8');
  assert.match(release, /buildStaticRelease/);
  assert.match(release, /renderPublishedPages/);
  assert.match(release, /promoteStagingDirectory/);
  assert.match(release, /cms-publish\.lock/);
  assert.match(release, /LOCK_EX \| LOCK_NB/);
  assert.doesNotMatch(release, /DGM-flat-root-rollback|\.zip/);

  const controller = fs.readFileSync(ctrlPath, 'utf8');
  assert.match(controller, /public function publishPage/);
  assert.match(controller, /PUBLISH_FAILED/);

  const routes = fs.readFileSync(routesPath, 'utf8');
  assert.match(routes, /\/api\/v1\/admin\/cms\/page-publish\.php/);
  assert.match(routes, /cms\.pages\.manage/);
  assert.match(routes, /CmsReleaseService/);

  const pagesJs = fs.readFileSync(pagesJsPath, 'utf8');
  assert.match(pagesJs, /\/admin\/cms\/page-publish\.php/);
  assert.match(pagesJs, /body: \{ id, status: nextStatus \}/);
});

test('CMS revision service captures a backward-compatible complete snapshot and restore surface', () => {
  const revisionPath = path.join(BACKEND_DIR, 'app/Services/CmsRevisionService.php');
  const revision = fs.readFileSync(revisionPath, 'utf8');

  assert.match(revision, /schema_version/);
  assert.match(revision, /snapshot_hash/);
  assert.match(revision, /createSnapshotIfChanged/);
  assert.match(revision, /captureGlobalState/);
  assert.match(revision, /restoreGlobalSnapshotState/);
  assert.match(revision, /navigation/);
  assert.match(revision, /footer/);
  assert.match(revision, /settings/);
  assert.match(revision, /design_tokens/);
  assert.match(revision, /media/);
  assert.match(revision, /schema_version.*< 2/s);
});

test('Direct CMS mutation controllers capture complete revisions after successful changes', () => {
  const mutationFiles = [
    'app/Controllers/CmsSectionController.php',
    'app/Controllers/CmsNavigationController.php',
    'app/Controllers/CmsFooterController.php',
    'app/Controllers/CmsSeoController.php',
    'app/Controllers/CmsDesignSettingsController.php',
    'app/Controllers/CmsMediaController.php',
    'app/Controllers/CmsHeroCarouselController.php',
    'app/Controllers/CmsInnerBannerController.php',
  ];

  for (const rel of mutationFiles) {
    const source = fs.readFileSync(path.join(BACKEND_DIR, rel), 'utf8');
    assert.match(source, /CmsRevisionService|revisionService|captureRevision|captureGlobalState|createSnapshotIfChanged/, `Missing revision integration: ${rel}`);
  }
});

test('CMS feature gates remain disabled in the committed example configuration', () => {
  const envExample = fs.readFileSync(path.join(BACKEND_DIR, '.env.example'), 'utf8');
  assert.match(envExample, /^ENQUIRY_SUBMISSIONS_ENABLED=false\s*$/m);
  assert.match(envExample, /^MAIL_ENABLED=false\s*$/m);
  assert.match(envExample, /^PRIVACY_POLICY_VERSION=\s*$/m);
});
