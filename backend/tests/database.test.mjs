import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const PROJECT_ROOT = path.resolve(__dirname, '../..');
const BACKEND_DIR = path.join(PROJECT_ROOT, 'backend');
const MIGRATIONS_DIR = path.join(BACKEND_DIR, 'database', 'migrations');

const EXPECTED_MIGRATION_FILES = [
  '001_create_schema_migrations.sql',
  '002_create_admin_users.sql',
  '003_create_services_and_seed.sql',
  '004_create_enquiries.sql',
  '005_create_enquiry_status_history.sql',
  '006_create_notifications.sql',
  '007_create_activity_logs.sql',
  '008_create_rate_limits.sql',
];

const EXPECTED_TABLES = [
  'schema_migrations',
  'admin_users',
  'services',
  'enquiries',
  'enquiry_status_history',
  'notifications',
  'activity_logs',
  'rate_limits',
];

const RETIRED_OR_UNAPPROVED_TABLES = [
  'admins',
  'enquiry_notes',
  'contact_messages',
  'application_settings',
  'roles',
  'permissions',
];

const EXPECTED_NINE_SERVICES = [
  [1, 'electrical-services', 'Electrical Services'],
  [2, 'plumbing-services', 'Plumbing Services'],
  [3, 'ac-services', 'AC Services'],
  [4, 'deep-cleaning', 'Deep Cleaning'],
  [5, 'pest-control-services', 'Pest Control Services'],
  [6, 'painting-services', 'Painting Services'],
  [7, 'carpentry-services', 'Carpentry Services'],
  [8, 'structural-repairs', 'Structural Repairs'],
  [9, 'waterproofing-services', 'Waterproofing Services'],
];

function readMigration(filename) {
  return fs.readFileSync(path.join(MIGRATIONS_DIR, filename), 'utf8');
}

test('migrations directory contains strictly the 8 core numbered SQL migrations in ascending order', () => {
  const actual = fs
    .readdirSync(MIGRATIONS_DIR)
    .filter((entry) => entry !== '.gitkeep')
    .sort();

  assert.deepEqual(actual.slice(0, 8), EXPECTED_MIGRATION_FILES);

  const prefixes = actual.slice(0, 8).map((name) => Number(name.slice(0, 3)));
  assert.deepEqual(prefixes, [1, 2, 3, 4, 5, 6, 7, 8]);
});

test('all 8 SQL migrations create the exact approved tables with InnoDB and utf8mb4_unicode_ci', () => {
  const createdTables = [];

  for (let i = 0; i < EXPECTED_MIGRATION_FILES.length; i++) {
    const filename = EXPECTED_MIGRATION_FILES[i];
    const expectedTable = EXPECTED_TABLES[i];
    const sql = readMigration(filename);

    const createMatches = Array.from(sql.matchAll(/CREATE TABLE IF NOT EXISTS `([a-z0-9_]+)`/g), (m) => m[1]);
    assert.deepEqual(createMatches, [expectedTable], `${filename} must create only ${expectedTable}`);
    createdTables.push(...createMatches);

    assert.match(sql, /ENGINE=InnoDB\s+DEFAULT CHARSET=utf8mb4\s+COLLATE=utf8mb4_unicode_ci;/);
    assert.doesNotMatch(sql, /\bDROP TABLE\b|\bTRUNCATE\b/i, `${filename} must never destructively drop/truncate`);

    for (const retired of RETIRED_OR_UNAPPROVED_TABLES) {
      assert.equal(
        sql.includes('`' + retired + '`'),
        false,
        `${filename} must not reference retired or unapproved table ${retired}`
      );
    }
  }

  assert.deepEqual(createdTables, EXPECTED_TABLES);
});

test('admin_users migration enforces RBAC roles without any seeded default account or password', () => {
  const sql = readMigration('002_create_admin_users.sql');

  assert.match(sql, /`role`\s+ENUM\('super_admin',\s*'manager',\s*'staff'\)\s+NOT NULL\s+DEFAULT 'staff'/);
  assert.match(sql, /UNIQUE KEY `uq_admin_users_email` \(`email`\)/);
  assert.match(sql, /`is_active`\s+TINYINT\(1\)\s+NOT NULL\s+DEFAULT 1/);
  assert.doesNotMatch(sql, /\bINSERT\s+INTO\b/i, 'admin_users migration must not seed default admin accounts');
  assert.doesNotMatch(sql, /password123|admin123|\$2y\$/i, 'admin_users migration must contain no passwords');
});

test('services migration seeds strictly the 9 approved services matching DomainCatalog and contact.html', () => {
  const sql = readMigration('003_create_services_and_seed.sql');
  const domainCatalog = fs.readFileSync(path.join(BACKEND_DIR, 'app/Config/DomainCatalog.php'), 'utf8');
  const contactHtml = fs.readFileSync(path.join(PROJECT_ROOT, 'dist/contact.html'), 'utf8');

  const rowRegex = /\((\d+),\s*'([a-z-]+)',\s*'([^']+)',\s*(\d+),\s*1\)/g;
  const rows = Array.from(sql.matchAll(rowRegex), (m) => [Number(m[1]), m[2], m[3], Number(m[4])]);

  assert.equal(rows.length, 9, 'services seed must insert strictly 9 services');
  assert.deepEqual(
    rows.map(([id, slug, name]) => [id, slug, name]),
    EXPECTED_NINE_SERVICES
  );
  assert.deepEqual(
    rows.map(([id, , , displayOrder]) => displayOrder),
    [1, 2, 3, 4, 5, 6, 7, 8, 9]
  );

  assert.match(sql, /ON DUPLICATE KEY UPDATE/);
  for (const [, slug, name] of EXPECTED_NINE_SERVICES) {
    assert.equal(domainCatalog.includes(`'${slug}' => '${name}'`), true, `DomainCatalog missing ${slug}`);
    assert.equal(contactHtml.includes(`value="${slug}"`), true, `contact.html missing option ${slug}`);
  }
  assert.equal(rows.some(([, slug]) => slug === 'maintenance-contract' || slug === 'general-enquiry'), false);
});

test('enquiries and enquiry_status_history enforce foreign keys, contact.html enums, and single timeline storage', () => {
  const enquiriesSql = readMigration('004_create_enquiries.sql');
  const historySql = readMigration('005_create_enquiry_status_history.sql');
  const notificationsSql = readMigration('006_create_notifications.sql');
  const activitySql = readMigration('007_create_activity_logs.sql');
  const rateLimitsSql = readMigration('008_create_rate_limits.sql');

  // Exact contact.html property_type and enquiry_type enums
  for (const propType of [
    'independent_house',
    'apartment',
    'residential_association',
    'office',
    'commercial_building',
    'other',
  ]) {
    assert.equal(enquiriesSql.includes(`'${propType}'`), true, `enquiries missing property_type '${propType}'`);
  }

  for (const enqType of [
    'residential_maintenance',
    'commercial_maintenance',
    'maintenance_contract',
    'individual_service',
    'general_enquiry',
  ]) {
    assert.equal(enquiriesSql.includes(`'${enqType}'`), true, `enquiries missing enquiry_type '${enqType}'`);
  }

  // Nullable service_id + foreign keys
  assert.match(enquiriesSql, /`service_id`\s+TINYINT UNSIGNED NULL DEFAULT NULL/);
  assert.match(
    enquiriesSql,
    /FOREIGN KEY \(`service_id`\) REFERENCES `services` \(`id`\)\s+ON DELETE RESTRICT\s+ON UPDATE CASCADE/
  );
  assert.match(
    enquiriesSql,
    /FOREIGN KEY \(`assigned_admin_id`\) REFERENCES `admin_users` \(`id`\)\s+ON DELETE SET NULL\s+ON UPDATE CASCADE/
  );
  assert.match(enquiriesSql, /`consent_accepted`\s+TINYINT\(1\)/);
  assert.match(enquiriesSql, /`consent_accepted_at`\s+DATETIME/);
  assert.match(enquiriesSql, /`privacy_policy_version`\s+VARCHAR\(32\)/);
  assert.match(enquiriesSql, /`submission_fingerprint`\s+CHAR\(64\)/);
  assert.match(enquiriesSql, /`email_notified_at`\s+DATETIME/);
  assert.match(enquiriesSql, /`last_mail_error`\s+VARCHAR\(500\)/);

  // Single timeline/notes history table
  assert.match(historySql, /`entry_type`\s+ENUM\('status_change',\s*'note'\)\s+NOT NULL\s+DEFAULT 'status_change'/);
  assert.match(
    historySql,
    /FOREIGN KEY \(`enquiry_id`\) REFERENCES `enquiries` \(`id`\)\s+ON DELETE CASCADE\s+ON UPDATE CASCADE/
  );
  assert.match(
    historySql,
    /FOREIGN KEY \(`changed_by_admin_id`\) REFERENCES `admin_users` \(`id`\)\s+ON DELETE SET NULL\s+ON UPDATE CASCADE/
  );

  // Notifications, activity_logs, rate_limits
  assert.match(
    notificationsSql,
    /FOREIGN KEY \(`admin_user_id`\) REFERENCES `admin_users` \(`id`\)\s+ON DELETE CASCADE\s+ON UPDATE CASCADE/
  );
  assert.match(activitySql, /`details_json`\s+JSON\s+NULL DEFAULT NULL/);
  assert.match(
    activitySql,
    /FOREIGN KEY \(`admin_user_id`\) REFERENCES `admin_users` \(`id`\)\s+ON DELETE SET NULL\s+ON UPDATE CASCADE/
  );
  assert.match(rateLimitsSql, /`scope_key`\s+CHAR\(64\)\s+NOT NULL/);
  assert.match(rateLimitsSql, /UNIQUE KEY `uq_rate_limits_scope_key` \(`scope_key`\)/);
});

test('ConnectionFactory enforces PDO security options, utf8mb4, UTC timezone, and zero credential leakage', () => {
  const src = fs.readFileSync(path.join(BACKEND_DIR, 'app/Repositories/ConnectionFactory.php'), 'utf8');

  assert.match(src, /^<\?php declare\(strict_types=1\);/);
  assert.match(src, /namespace App\\Repositories;/);
  assert.match(src, /PDO::ATTR_ERRMODE\s*=>\s*PDO::ERRMODE_EXCEPTION/);
  assert.match(src, /PDO::ATTR_DEFAULT_FETCH_MODE\s*=>\s*PDO::FETCH_ASSOC/);
  assert.match(src, /PDO::ATTR_EMULATE_PREPARES\s*=>\s*false/);
  assert.match(src, /PDO::ATTR_STRINGIFY_FETCHES\s*=>\s*false/);
  assert.match(src, /SET NAMES 'utf8mb4' COLLATE 'utf8mb4_unicode_ci'/);
  assert.match(src, /SET time_zone = '\+00:00'/);
  assert.match(src, /ALLOWED_CHARSETS\s*=\s*\['utf8mb4'\]/);
  assert.match(src, /catch\s*\(PDOException\)/);
  assert.doesNotMatch(src, /\$e->getMessage\(\)/, 'PDOException message must never be re-thrown verbatim');
  assert.doesNotMatch(src, /print_r|var_dump|echo\s+\$/i);
});

test('CLI migrate.php enforces CLI-only execution, checksum verification, ordered execution, and DDL safety', () => {
  const src = fs.readFileSync(path.join(BACKEND_DIR, 'database/migrate.php'), 'utf8');

  assert.match(src, /^<\?php declare\(strict_types=1\);/);
  assert.match(src, /if\s*\(PHP_SAPI\s*!==\s*'cli'\)/);
  assert.match(src, /http_response_code\(403\)/);
  assert.match(src, /require\s+\$bootstrapFile;/);
  assert.match(src, /ConnectionFactory::getConnection\(\$databaseConfig\)/);
  assert.match(src, /information_schema\.tables/);
  assert.match(src, /hash_equals\(/);
  assert.match(src, /computeSqlChecksum\(/);
  assert.match(src, /splitSqlStatements\(/);
  assert.match(src, /--status/);
  assert.match(src, /implicit commits/i);
  assert.doesNotMatch(src, /\bDROP TABLE\b|\bTRUNCATE\b/i);
});
