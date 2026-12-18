import test from 'node:test';
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const BACKEND_DIR = path.resolve(__dirname, '..');
const PROJECT_ROOT = path.resolve(BACKEND_DIR, '..');

test('Phase 6B isolated PHP & SQLite regression suite passes across Tasks 0A, 0B, 1, 2, and 3', () => {
  const script = path.join(BACKEND_DIR, 'tests', 'phase6b-remediation-check.php');
  const output = execFileSync('php', [script], {
    cwd: PROJECT_ROOT,
    encoding: 'utf8',
    windowsHide: true,
  });
  assert.match(output, /\[DONE\] All \d+ isolated Phase 6B regression assertions passed\./);
});

test('Task 0B: page-publish.php and services.php compatibility stubs resolve cleanly to backend/public/api/index.php', () => {
  const expectedFrontController = fs.realpathSync(path.join(BACKEND_DIR, 'public/api/index.php'));

  const publishStub = path.join(BACKEND_DIR, 'public/api/v1/admin/cms/page-publish.php');
  const publishCode = fs.readFileSync(publishStub, 'utf8');
  assert.match(publishCode, /dirname\(__DIR__,\s*3\)\s*\.\s*DIRECTORY_SEPARATOR\s*\.\s*'index\.php'/);
  assert.equal(fs.realpathSync(path.resolve(path.dirname(publishStub), '../../../index.php')), expectedFrontController);

  const servicesStub = path.join(BACKEND_DIR, 'public/api/v1/admin/services.php');
  const servicesCode = fs.readFileSync(servicesStub, 'utf8');
  assert.match(servicesCode, /dirname\(__DIR__,\s*2\)\s*\.\s*DIRECTORY_SEPARATOR\s*\.\s*'index\.php'/);
  assert.equal(fs.realpathSync(path.resolve(path.dirname(servicesStub), '../../index.php')), expectedFrontController);
});

test('Phase 6B governance: migrations 001-014 untouched, zero 015 migration, and generated dist/ remains ignored', () => {
  const migrationDir = path.join(BACKEND_DIR, 'database/migrations');
  const files = fs.readdirSync(migrationDir).filter((file) => file.endsWith('.sql')).sort();
  assert.equal(files.length, 14);
  assert.equal(files.some((file) => file.startsWith('015_')), false);
  assert.equal(files.at(-1), '014_create_cms_page_revisions.sql');
  const gitignore = fs.readFileSync(path.join(PROJECT_ROOT, '.gitignore'), 'utf8');
  assert.match(gitignore, /^\/dist\/$/m);
});
