import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const PROJECT_ROOT = path.resolve(__dirname, '../..');
const BACKEND_DIR = path.join(PROJECT_ROOT, 'backend');

const REQUIRED_DIRECTORIES = [
  'app',
  'app/Config',
  'app/Controllers',
  'app/Middleware',
  'app/Models',
  'app/Repositories',
  'app/Routes',
  'app/Services',
  'app/Utils',
  'bootstrap',
  'database',
  'database/migrations',
  'storage',
  'storage/cache',
  'storage/logs',
  'public',
  'public/api',
  'tests',
];

const REQUIRED_FILES = [
  'app/Config/EnvLoader.php',
  'app/Config/AppConfig.php',
  'app/Config/DatabaseConfig.php',
  'app/Config/MailConfig.php',
  'app/Config/SecurityConfig.php',
  'app/Config/DomainCatalog.php',
  'bootstrap/autoload.php',
  'bootstrap/app.php',
  'composer.json',
  '.env.example',
  '.gitignore',
  'README.md',
];

const EXPECTED_NINE_SERVICE_SLUGS = [
  'electrical-services',
  'plumbing-services',
  'ac-services',
  'deep-cleaning',
  'pest-control-services',
  'painting-services',
  'carpentry-services',
  'structural-repairs',
  'waterproofing-services',
];

function collectFilesRecursive(dir) {
  const results = [];
  for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
    const full = path.join(dir, entry.name);
    if (entry.isDirectory() && entry.name !== 'vendor') {
      results.push(...collectFilesRecursive(full));
    } else if (entry.isFile()) {
      results.push(full);
    }
  }
  return results;
}

test('exact approved backend folder structure and required files exist inside dgm-website/backend/', () => {
  for (const relDir of REQUIRED_DIRECTORIES) {
    const abs = path.join(BACKEND_DIR, relDir);
    assert.equal(fs.existsSync(abs), true, `Missing directory: backend/${relDir}`);
    assert.equal(fs.statSync(abs).isDirectory(), true, `Expected directory: backend/${relDir}`);
  }

  for (const relFile of REQUIRED_FILES) {
    const abs = path.join(BACKEND_DIR, relFile);
    assert.equal(fs.existsSync(abs), true, `Missing required file: backend/${relFile}`);
    assert.equal(fs.statSync(abs).isFile(), true, `Expected file: backend/${relFile}`);
  }
});

test('every backend PHP file enforces declare(strict_types=1) and avoids premature session/SMTP/API/eval code', () => {
  const phpFiles = collectFilesRecursive(BACKEND_DIR).filter((f) => f.endsWith('.php'));
  assert.ok(phpFiles.length >= 8, 'Expected at least the 8 foundation PHP files');

  for (const file of phpFiles) {
    const src = fs.readFileSync(file, 'utf8');
    const rel = path.relative(BACKEND_DIR, file).replace(/\\/g, '/');
    assert.match(src, /^<\?php declare\(strict_types=1\);/, `${rel} must begin with declare(strict_types=1);`);
    assert.doesNotMatch(src, /(?<!['"])eval\s*\(/i, `${rel} must never call eval()`);
    assert.doesNotMatch(src, /\bnew\s+\\?mysqli\b/i, `${rel} must never use mysqli`);
    if (rel !== 'app/Repositories/ConnectionFactory.php') {
      assert.doesNotMatch(src, /\bnew\s+\\?PDO\b/i, `${rel} must obtain PDO via ConnectionFactory`);
    }
    if (rel !== 'app/Utils/SessionManager.php') {
      assert.doesNotMatch(src, /\bsession_start\s*\(/i, `${rel} must start sessions via SessionManager only`);
    }
    if (rel !== 'app/Services/SmtpMailerService.php' && rel !== 'tests/smtp-check.php') {
      assert.doesNotMatch(src, /\bPHPMailer\b/i, `${rel} must isolate PHPMailer usage to SmtpMailerService.php`);
    }
    assert.doesNotMatch(src, /\bfsockopen\s*\(|\bstream_socket_client\s*\(/i, `${rel} must never open raw SMTP sockets`);
  }
});

test('.gitignore excludes .env and logs while keeping .env.example trackable and free of secrets', () => {
  const gitignore = fs.readFileSync(path.join(BACKEND_DIR, '.gitignore'), 'utf8');
  const rootGitignore = fs.readFileSync(path.join(PROJECT_ROOT, '.gitignore'), 'utf8');
  const envExample = fs.readFileSync(path.join(BACKEND_DIR, '.env.example'), 'utf8');

  assert.match(gitignore, /^\.env$/m);
  assert.match(gitignore, /^!\.env\.example$/m);
  assert.match(gitignore, /storage\/logs\/\*\.log/);
  assert.match(rootGitignore, /^backend\/\.env$/m);
  assert.match(rootGitignore, /^!backend\/\.env\.example$/m);
  assert.match(rootGitignore, /^\*\.zip$/m);
  assert.match(rootGitignore, /^!backend\/storage\/cache\/\.gitkeep$/m);
  assert.match(rootGitignore, /^!backend\/storage\/uploads\/\.gitkeep$/m);
  assert.match(rootGitignore, /^!backend\/storage\/cms-preview\/\.gitkeep$/m);

  const cacheEntries = fs.readdirSync(path.join(BACKEND_DIR, 'storage/cache'));
  assert.equal(cacheEntries.includes('.gitkeep'), true);
  assert.deepEqual(
    cacheEntries.filter((name) => name.startsWith('sess_')),
    [],
    'Stale PHP session files must not linger in backend/storage/cache/'
  );

  // Confirm required keys exist and DB_PASSWORD/MAIL_PASSWORD remain blank
  for (const requiredKey of [
    'APP_NAME=',
    'APP_ENV=',
    'APP_DEBUG=',
    'APP_TIMEZONE=',
    'APP_URL=',
    'DB_HOST=',
    'DB_PORT=',
    'DB_NAME=',
    'DB_USERNAME=',
    'DB_PASSWORD=',
    'DB_CHARSET=',
    'MAIL_ENABLED=',
    'MAIL_HOST=',
    'MAIL_PORT=',
    'MAIL_ENCRYPTION=',
    'MAIL_USERNAME=',
    'MAIL_PASSWORD=',
    'MAIL_FROM_ADDRESS=',
    'MAIL_FROM_NAME=',
    'MAIL_TO_ADDRESS=',
    'MAIL_TO_NAME=',
    'MAIL_TIMEOUT=',
    'SESSION_COOKIE_NAME=',
    'SESSION_LIFETIME=',
    'SESSION_IDLE_TIMEOUT=',
    'SESSION_SECURE=',
    'SESSION_HTTPONLY=',
    'SESSION_SAMESITE=',
    'APP_KEY=',
    'RATE_LIMIT_ENQUIRY_MAX=',
    'RATE_LIMIT_ENQUIRY_WINDOW=',
    'ENQUIRY_DUPLICATE_WINDOW=',
    'ENQUIRY_SUBMISSIONS_ENABLED=',
    'PRIVACY_POLICY_VERSION=',
  ]) {
    assert.ok(envExample.includes(requiredKey), `.env.example missing ${requiredKey}`);
  }

  assert.match(envExample, /^DB_PASSWORD=\s*$/m);
  assert.match(envExample, /^MAIL_ENABLED=false\s*$/m);
  assert.match(envExample, /^MAIL_PASSWORD=\s*$/m);
  assert.match(envExample, /^APP_KEY=\s*$/m);
  assert.match(envExample, /^ENQUIRY_SUBMISSIONS_ENABLED=false\s*$/m);
  assert.match(envExample, /^PRIVACY_POLICY_VERSION=\s*$/m);
});

test('DomainCatalog defines strictly the 9 approved services with Maintenance Contracts & General Enquiry separated', () => {
  const catalog = fs.readFileSync(path.join(BACKEND_DIR, 'app/Config/DomainCatalog.php'), 'utf8');
  const blockMatch = catalog.match(/public const APPROVED_SERVICES = \[([\s\S]*?)\];/);
  assert.ok(blockMatch, 'Expected APPROVED_SERVICES constant');

  const keys = Array.from(blockMatch[1].matchAll(/'([a-z-]+)'\s*=>/g), (m) => m[1]);
  assert.deepEqual(keys, EXPECTED_NINE_SERVICE_SLUGS);
  assert.equal(keys.includes('maintenance-contract'), false);
  assert.equal(keys.includes('general-enquiry'), false);
});

test('AppConfig enforces production debug default = false and EnvLoader handles comments/quotes/blank values', () => {
  const appConfigSrc = fs.readFileSync(path.join(BACKEND_DIR, 'app/Config/AppConfig.php'), 'utf8');
  assert.match(appConfigSrc, /\$defaultDebug\s*=\s*\$env\s*!==\s*'production'/);

  const envLoaderSrc = fs.readFileSync(path.join(BACKEND_DIR, 'app/Config/EnvLoader.php'), 'utf8');
  assert.match(envLoaderSrc, /str_starts_with\(\$line,\s*'#'\)/);
  assert.match(envLoaderSrc, /hasPreexistingEnv\(/);
  assert.match(envLoaderSrc, /parseQuotedValue\(/);
});

test('public-only backend scope: 14 migrations retained, admin/CMS removed, and Contact form stays disconnected', () => {
  const migrationFiles = fs
    .readdirSync(path.join(BACKEND_DIR, 'database/migrations'))
    .filter((n) => n !== '.gitkeep');
  assert.equal(migrationFiles.length, 14, 'Expected the 14 numbered SQL migration files (001-014)');
  assert.ok(
    migrationFiles.every((n) => /^\d{3}_[a-z0-9_]+\.sql$/.test(n)),
    'Every file in backend/database/migrations/ must be a numbered .sql file'
  );

  assert.equal(fs.existsSync(path.join(BACKEND_DIR, 'app/Services/SmtpMailerService.php')), true);
  assert.equal(fs.existsSync(path.join(BACKEND_DIR, 'app/Controllers/EnquiryController.php')), true);
  assert.equal(fs.existsSync(path.join(BACKEND_DIR, 'app/Controllers/ServiceCatalogueController.php')), true);
  assert.equal(fs.existsSync(path.join(BACKEND_DIR, 'app/Controllers/CsrfController.php')), true);
  assert.equal(fs.existsSync(path.join(BACKEND_DIR, 'app/Controllers/AuthController.php')), false);
  assert.equal(fs.existsSync(path.join(BACKEND_DIR, 'app/Controllers/AdminEnquiryController.php')), false);
  assert.equal(fs.existsSync(path.join(BACKEND_DIR, 'app/Controllers/DashboardController.php')), false);
  assert.equal(fs.existsSync(path.join(PROJECT_ROOT, 'api/index.php')), true, 'Public API shim must route to the private backend while contact submissions stay gated');

  const contactHtml = fs.readFileSync(path.join(PROJECT_ROOT, 'dist/contact.html'), 'utf8');
  assert.match(contactHtml, /data-api-connected="false"/);
});
