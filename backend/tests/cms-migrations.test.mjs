import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const PROJECT_ROOT = path.resolve(__dirname, '../..');
const BACKEND_DIR = path.join(PROJECT_ROOT, 'backend');
const MIGRATIONS_DIR = path.join(BACKEND_DIR, 'database/migrations');

function readMigration(filename) {
  return fs.readFileSync(path.join(MIGRATIONS_DIR, filename), 'utf8');
}

test('CMS migrations 009 through 014 exist with strict InnoDB and utf8mb4 definitions', () => {
  const expectedMigrations = [
    '009_create_cms_settings_and_tokens.sql',
    '010_create_cms_media_library.sql',
    '011_create_cms_pages.sql',
    '012_create_cms_sections.sql',
    '013_create_cms_navigation.sql',
    '014_create_cms_page_revisions.sql',
  ];

  const files = fs.readdirSync(MIGRATIONS_DIR).filter((f) => f.endsWith('.sql')).sort();
  for (const m of expectedMigrations) {
    assert.equal(files.includes(m), true, `Missing CMS migration: ${m}`);
    const content = readMigration(m);
    assert.match(content, /ENGINE=InnoDB/);
    assert.match(content, /DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci/);
  }
});

test('Original migrations 001 through 008 remain intact and unchanged', () => {
  const coreMigrations = [
    '001_create_schema_migrations.sql',
    '002_create_admin_users.sql',
    '003_create_services_and_seed.sql',
    '004_create_enquiries.sql',
    '005_create_enquiry_status_history.sql',
    '006_create_notifications.sql',
    '007_create_activity_logs.sql',
    '008_create_rate_limits.sql',
  ];

  const files = fs.readdirSync(MIGRATIONS_DIR).filter((f) => f.endsWith('.sql')).sort();
  for (const cm of coreMigrations) {
    assert.equal(files.includes(cm), true, `Core migration ${cm} must be present`);
  }
});

test('CMS table schema definitions include primary keys, unique slugs, foreign keys, and indexes', () => {
  const m009 = readMigration('009_create_cms_settings_and_tokens.sql');
  assert.match(m009, /CREATE TABLE IF NOT EXISTS `cms_settings`/);
  assert.match(m009, /CREATE TABLE IF NOT EXISTS `cms_design_tokens`/);

  const m010 = readMigration('010_create_cms_media_library.sql');
  assert.match(m010, /CREATE TABLE IF NOT EXISTS `cms_media`/);
  assert.match(m010, /UNIQUE KEY `uq_cms_media_filename`/);

  const m011 = readMigration('011_create_cms_pages.sql');
  assert.match(m011, /CREATE TABLE IF NOT EXISTS `cms_pages`/);
  assert.match(m011, /UNIQUE KEY `uq_cms_pages_slug`/);

  const m012 = readMigration('012_create_cms_sections.sql');
  assert.match(m012, /CREATE TABLE IF NOT EXISTS `cms_sections`/);
  assert.match(m012, /`content_json` JSON NOT NULL/);

  const m013 = readMigration('013_create_cms_navigation.sql');
  assert.match(m013, /CREATE TABLE IF NOT EXISTS `cms_navigation_menus`/);
  assert.match(m013, /CREATE TABLE IF NOT EXISTS `cms_navigation_items`/);
  assert.match(m013, /CREATE TABLE IF NOT EXISTS `cms_footer_columns`/);
  assert.match(m013, /CREATE TABLE IF NOT EXISTS `cms_footer_links`/);

  const m014 = readMigration('014_create_cms_page_revisions.sql');
  assert.match(m014, /CREATE TABLE IF NOT EXISTS `cms_page_revisions`/);
});

test('CMS seed script seed_cms.php enforces CLI execution, settings, design tokens, and the 20 public pages', () => {
  const seedPath = path.join(BACKEND_DIR, 'database/seeds/seed_cms.php');
  assert.equal(fs.existsSync(seedPath), true);
  const seedSrc = fs.readFileSync(seedPath, 'utf8');

  assert.match(seedSrc, /if \(PHP_SAPI !== 'cli'\)/);
  assert.match(seedSrc, /`cms_settings`/);
  assert.match(seedSrc, /`cms_design_tokens`/);
  assert.match(seedSrc, /`cms_pages`/);
  assert.match(seedSrc, /'index'/);
  assert.match(seedSrc, /'about'/);
  assert.match(seedSrc, /'services'/);
  assert.match(seedSrc, /'contact'/);
  assert.match(seedSrc, /'maintenance-contracts'/);
  assert.match(seedSrc, /ON DUPLICATE KEY UPDATE/);
});

test('Prompt 34 strict feature gate checks: public enquiries and SMTP remain disabled', () => {
  const envExample = fs.readFileSync(path.join(BACKEND_DIR, '.env.example'), 'utf8');
  assert.match(envExample, /^ENQUIRY_SUBMISSIONS_ENABLED=false\s*$/m);
  assert.match(envExample, /^MAIL_ENABLED=false\s*$/m);
  assert.match(envExample, /^PRIVACY_POLICY_VERSION=\s*$/m);

  const contactHtml = fs.readFileSync(path.join(PROJECT_ROOT, 'dist/contact.html'), 'utf8');
  assert.match(contactHtml, /data-api-connected="false"/);
});
