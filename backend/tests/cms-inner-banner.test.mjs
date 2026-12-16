import test from 'node:test';
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const BACKEND_DIR = path.resolve(__dirname, '..');
const PROJECT_ROOT = path.resolve(BACKEND_DIR, '..');

test('CmsComponentRegistry and CmsContentValidator support inner_banner and validate enum options', () => {
  const registry = fs.readFileSync(path.join(BACKEND_DIR, 'app/Services/CmsComponentRegistry.php'), 'utf8');
  assert.match(registry, /'inner_banner'\s*=>/);
  assert.match(registry, /'overlay_strength'\s*=>/);
  assert.match(registry, /'focal_position'\s*=>/);
  assert.match(registry, /'use_global_defaults'\s*=>/);

  const validator = fs.readFileSync(path.join(BACKEND_DIR, 'app/Services/CmsContentValidator.php'), 'utf8');
  assert.match(validator, /validateInnerBannerEnums/);
  assert.match(validator, /'compact', 'default', 'tall'/);
  assert.match(validator, /'light', 'medium', 'strong'/);
});

test('CmsInnerBannerService, controller, and revision service implement settings, overrides, preview, and restore', () => {
  const service = fs.readFileSync(path.join(BACKEND_DIR, 'app/Services/CmsInnerBannerService.php'), 'utf8');
  assert.match(service, /declare\(strict_types=1\);/);
  assert.match(service, /resolveGlobalSettings/);
  assert.match(service, /resolvePageBanner/);
  assert.match(service, /renderBannerHtml/);
  assert.match(service, /isHomeSlug/);

  const controller = fs.readFileSync(path.join(BACKEND_DIR, 'app/Controllers/CmsInnerBannerController.php'), 'utf8');
  for (const method of ['getGlobalSettings', 'updateGlobalSettings', 'getPageBanner', 'updatePageBanner', 'listRevisions', 'restoreRevision', 'previewPageBanner']) {
    assert.match(controller, new RegExp(`function ${method}`));
  }
  assert.match(controller, /HOMEPAGE_EXCLUDED/);

  const revService = fs.readFileSync(path.join(BACKEND_DIR, 'app/Services/CmsRevisionService.php'), 'utf8');
  assert.match(revService, /function listRevisions/);
  assert.match(revService, /function restoreRevision/);

  const settingsRepo = fs.readFileSync(path.join(BACKEND_DIR, 'app/Repositories/CmsSettingsRepository.php'), 'utf8');
  assert.match(settingsRepo, /function upsertSetting/);
  assert.match(settingsRepo, /ON DUPLICATE KEY UPDATE/);
});

test('Public API routes for inner-banner settings, preview, and revisions retain RBAC and CSRF middleware', () => {
  const entryDir = path.join(BACKEND_DIR, 'public/api/v1/admin/cms');
  for (const file of ['inner-banner-settings.php', 'inner-banner-page.php', 'inner-banner-revisions.php', 'inner-banner-preview.php']) {
    const entry = path.join(entryDir, file);
    assert.equal(fs.existsSync(entry), true, `Missing entry point ${file}`);
    assert.match(fs.readFileSync(entry, 'utf8'), /index\.php/);
  }

  const api = fs.readFileSync(path.join(BACKEND_DIR, 'app/Routes/api.php'), 'utf8');
  assert.match(api, /CmsInnerBannerController/);
  assert.match(api, /inner-banner-settings\.php/);
  assert.match(api, /inner-banner-page\.php/);
  assert.match(api, /inner-banner-revisions\.php/);
  assert.match(api, /inner-banner-preview\.php/);
  assert.match(api, /cms\.settings\.manage/);
  assert.match(api, /cms\.content\.manage/);
});

test('CMS schema remains on migrations 001-014 with no follow-up migration', () => {
  const migrationDir = path.join(BACKEND_DIR, 'database/migrations');
  const files = fs.readdirSync(migrationDir).filter((file) => file.endsWith('.sql')).sort();
  assert.equal(files.length, 14);
  assert.equal(files.some((file) => file.startsWith('015_')), false);
  assert.equal(files.at(-1), '014_create_cms_page_revisions.sql');
});

test('PHP CMS preview inherits inner-banner defaults, honors safe overrides, and excludes the homepage', () => {
  const testScript = path.join(BACKEND_DIR, 'tests/cms-rendering.php');
  const output = execFileSync('php', [testScript], { cwd: PROJECT_ROOT, encoding: 'utf8', windowsHide: true });
  assert.match(output, /CMS PHP rendering checks passed: \d+ assertions\./);
});
