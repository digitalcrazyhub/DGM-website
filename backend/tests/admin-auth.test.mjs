import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const PROJECT_ROOT = path.resolve(__dirname, '../..');
const BACKEND_DIR = path.join(PROJECT_ROOT, 'backend');

function readBackend(rel) {
  return fs.readFileSync(path.join(BACKEND_DIR, rel), 'utf8');
}

const PROMPT_31_FILES = [
  { rel: 'app/Utils/PasswordHasher.php', ns: 'App\\Utils', symbol: 'final class PasswordHasher' },
  { rel: 'app/Models/AdminUser.php', ns: 'App\\Models', symbol: 'final readonly class AdminUser' },
  { rel: 'app/Repositories/AdminUserRepository.php', ns: 'App\\Repositories', symbol: 'final class AdminUserRepository' },
  { rel: 'app/Services/AuthorizationService.php', ns: 'App\\Services', symbol: 'final class AuthorizationService' },
  { rel: 'app/Services/AuthService.php', ns: 'App\\Services', symbol: 'final class AuthService' },
  { rel: 'app/Middleware/AuthMiddleware.php', ns: 'App\\Middleware', symbol: 'final class AuthMiddleware' },
  { rel: 'app/Middleware/RoleMiddleware.php', ns: 'App\\Middleware', symbol: 'final class RoleMiddleware' },
  { rel: 'app/Controllers/AuthController.php', ns: 'App\\Controllers', symbol: 'final class AuthController' },
  { rel: 'database/seeds/seed_admin.php', ns: null, symbol: null },
  { rel: 'public/api/v1/admin/login.php', ns: null, symbol: null },
  { rel: 'public/api/v1/admin/logout.php', ns: null, symbol: null },
  { rel: 'public/api/v1/admin/me.php', ns: null, symbol: null },
];

test('Prompt 31 required files exist with declare(strict_types=1) and exact PSR-4 namespaces', () => {
  for (const spec of PROMPT_31_FILES) {
    const abs = path.join(BACKEND_DIR, spec.rel);
    assert.equal(fs.existsSync(abs), true, `Missing Prompt 31 file: backend/${spec.rel}`);
    const src = fs.readFileSync(abs, 'utf8');
    assert.match(src, /^<\?php declare\(strict_types=1\);/, `${spec.rel} must declare strict_types=1`);

    if (spec.ns) {
      assert.match(
        src,
        new RegExp(`^namespace ${spec.ns.replace(/\\/g, '\\\\')};$`, 'm'),
        `${spec.rel} must declare namespace ${spec.ns}`
      );
    }
    if (spec.symbol) {
      assert.equal(src.includes(spec.symbol), true, `${spec.rel} must declare ${spec.symbol}`);
    }
  }
});

test('Password security: Argon2id/Bcrypt hashing, password_verify(), needsRehash(), 12+ char policy, and zero hash disclosure', () => {
  const hasher = readBackend('app/Utils/PasswordHasher.php');
  const model = readBackend('app/Models/AdminUser.php');
  const repo = readBackend('app/Repositories/AdminUserRepository.php');

  assert.match(hasher, /MIN_PASSWORD_LENGTH = 12/);
  assert.match(hasher, /PASSWORD_ARGON2ID/);
  assert.match(hasher, /PASSWORD_BCRYPT/);
  assert.match(hasher, /password_hash\(/);
  assert.match(hasher, /password_verify\(/);
  assert.match(hasher, /password_needs_rehash\(/);
  assert.match(hasher, /validateStrength\(/);
  assert.doesNotMatch(hasher, /md5\(|sha1\(/i);

  // AdminUser keeps passwordHash private, redacts in __debugInfo(), and excludes from toSafeProfile()
  assert.match(model, /private string \$passwordHash/);
  const debugBlock = model.match(/public function __debugInfo\(\): array[\s\S]*?return\s*\[([\s\S]*?)\];/);
  assert.ok(debugBlock);
  assert.match(debugBlock[1], /'passwordHash'\s*=>\s*'\[REDACTED\]'/);

  const profileBlock = model.match(/public function toSafeProfile\(\): array[\s\S]*?return\s*\[([\s\S]*?)\];/);
  assert.ok(profileBlock);
  assert.doesNotMatch(profileBlock[1], /passwordHash|password_hash/i);

  // Repository uses bound PDO statements exclusively
  assert.match(repo, /ConnectionFactory::getConnection\(/);
  assert.match(repo, /->prepare\(/);
  assert.match(repo, /->bindValue\(/);
  assert.doesNotMatch(repo, /\$_POST|\$_GET/);
});

test('Authentication lifecycle: inactive rejection, generic 401 errors, session regeneration, CSRF rotation, idle timeout, and logout', () => {
  const authSvc = readBackend('app/Services/AuthService.php');
  const authMw = readBackend('app/Middleware/AuthMiddleware.php');
  const authCtrl = readBackend('app/Controllers/AuthController.php');
  const sessionMgr = readBackend('app/Utils/SessionManager.php');

  assert.match(authSvc, /Sanitizer::normalizeEmail\(/);
  assert.match(authSvc, /verifyTimingPlaceholder\(/);
  assert.match(authSvc, /if \(!\$passwordValid \|\| !\$admin->isActiveAdmin\(\)\)/);
  assert.match(authSvc, /'INVALID_CREDENTIALS'/);
  assert.match(authSvc, /'Invalid email or password\.'/);
  assert.match(authSvc, /needsRehash\(/);
  assert.match(authSvc, /updateLastLogin\(/);
  assert.match(authSvc, /\$this->sessionManager->regenerate\(true,\s*\$isHttps\)/);
  assert.match(authSvc, /\$this->csrfToken->rotate\(\$isHttps\)/);
  assert.match(authSvc, /\$this->securityConfig->sessionIdleTimeout/);
  assert.match(authSvc, /\$this->sessionManager->destroy\(\$isHttps\)/);

  // Revalidates live account in AuthMiddleware and forbids remember-me tokens
  assert.match(authMw, /getAuthenticatedAdmin\(/);
  assert.match(authMw, /'UNAUTHENTICATED'/);
  assert.match(authMw, /401/);
  assert.doesNotMatch(authSvc, /remember_me|remember_token|setcookie/i);

  // Never exposes PHP session_id() or password_hash
  for (const src of [authSvc, authMw, authCtrl]) {
    assert.doesNotMatch(src, /session_id\s*\(/i);
    assert.doesNotMatch(src, /password_hash/);
  }
  assert.match(sessionMgr, /setcookie\(/);
  assert.match(sessionMgr, /'httponly'\s*=>\s*true/);
  assert.match(sessionMgr, /'samesite'\s*=>\s*'Strict'/);
});

test('RBAC policy: strictly super_admin/manager/staff, server-side evaluation, deny-by-default on unknowns, and zero role elevation', () => {
  const catalog = readBackend('app/Config/DomainCatalog.php');
  const authz = readBackend('app/Services/AuthorizationService.php');
  const roleMw = readBackend('app/Middleware/RoleMiddleware.php');

  const rolesMatch = catalog.match(/public const ADMIN_ROLES = \[([\s\S]*?)\];/);
  assert.ok(rolesMatch);
  const roles = Array.from(rolesMatch[1].matchAll(/'([a-z_]+)'/g), (m) => m[1]);
  assert.deepEqual(roles, ['super_admin', 'manager', 'staff']);

  assert.match(catalog, /'admins\.manage'/);
  const staffMatch = catalog.match(/'staff' => \[([\s\S]*?)\],/);
  const managerMatch = catalog.match(/'manager' => \[([\s\S]*?)\],/);
  const superAdminMatch = catalog.match(/'super_admin' => \[([\s\S]*?)\],/);
  assert.ok(staffMatch && managerMatch && superAdminMatch);
  assert.doesNotMatch(staffMatch[1], /admins\.manage|enquiries\.assign|activity\.view/);
  assert.doesNotMatch(managerMatch[1], /admins\.manage/);
  assert.match(superAdminMatch[1], /admins\.manage/);

  // Unknown roles & empty permissions deny by default
  assert.match(catalog, /return self::ROLE_CAPABILITIES\[\$role\] \?\? \[\];/);
  assert.match(authz, /if \(\$requiredCapabilities === \[\] && \$allowedRoles === \[\]\)\s*\{\s*return false;\s*\}/s);
  assert.match(roleMw, /'FORBIDDEN'/);
  assert.match(roleMw, /403/);
  assert.doesNotMatch(roleMw, /\$request->input\(|jsonBody\(/);
});

test('Login rate limiting uses existing rate_limits table, HMAC composite keys, no raw IP/email storage, and preserves enquiry rate limiter', () => {
  const routes = readBackend('app/Routes/api.php');
  const rateRepo = readBackend('app/Repositories/RateLimitRepository.php');
  const rateMw = readBackend('app/Middleware/RateLimitMiddleware.php');
  const secCfg = readBackend('app/Config/SecurityConfig.php');

  assert.match(secCfg, /public int \$loginRateLimitMax = 5/);
  assert.match(secCfg, /public int \$loginRateLimitWindow = 900/);
  assert.match(rateRepo, /resetBucket\(/);
  assert.match(rateRepo, /hash_hmac\('sha256', 'rl:' \. \$bucket \. ':' \. \$identifier/);
  assert.match(rateMw, /\$this->includeEmailFromJson/);
  assert.match(rateMw, /Account login lockout triggered/);

  // Both public enquiry and admin login routes wire cleanly
  assert.match(routes, /'enquiry_create'/);
  assert.match(routes, /'admin_login_ip'/);
  assert.match(routes, /'admin_login'/);
  assert.match(routes, /'\/api\/v1\/admin\/login\.php'/);
  assert.match(routes, /'\/api\/v1\/admin\/logout\.php'/);
  assert.match(routes, /'\/api\/v1\/admin\/me\.php'/);

  // Logout requires BOTH AuthMiddleware and CsrfMiddleware
  const logoutBlock = routes.match(/\$logoutMiddleware = \[([\s\S]*?)\];/);
  assert.ok(logoutBlock);
  assert.match(logoutBlock[1], /\$authMiddleware/);
  assert.match(logoutBlock[1], /new CsrfMiddleware\(/);

  // Compatibility entry points forward to index.php
  for (const ep of ['login.php', 'logout.php', 'me.php']) {
    const src = readBackend(`public/api/v1/admin/${ep}`);
    assert.match(src, /require dirname\(__DIR__, 2\) \. DIRECTORY_SEPARATOR \. 'index\.php';/);
  }
});

test('CLI administrator bootstrap (seed_admin.php) blocks web access, avoids hardcoded credentials, and prevents duplicates', () => {
  const seed = readBackend('database/seeds/seed_admin.php');
  const migrationsDir = path.join(BACKEND_DIR, 'database/migrations');

  assert.match(seed, /if \(PHP_SAPI !== 'cli'\)/);
  assert.match(seed, /http_response_code\(403\)/);
  assert.match(seed, /if \(\$cliArgs !== \[\]\)/);
  assert.match(seed, /hasAnySuperAdmin\(/);
  assert.match(seed, /findByEmail\(/);
  assert.match(seed, /promptHiddenLine\(/);
  assert.match(seed, /'powershell\.exe',\s*'-NoProfile',\s*'-Command'/);
  assert.doesNotMatch(seed, /'powershell\.exe',\s*'-NoProfile',\s*'-NonInteractive'/);
  assert.match(seed, /validateStrength\(/);
  assert.match(seed, /role:\s*'super_admin'/);
  assert.doesNotMatch(seed, /admin@|password123|Welcome123|default.*password/i);

  // Confirm migrations 001–008 never auto-seed an admin user
  for (const file of fs.readdirSync(migrationsDir).filter((f) => f.endsWith('.sql'))) {
    const sql = fs.readFileSync(path.join(migrationsDir, file), 'utf8');
    assert.doesNotMatch(sql, /INSERT\s+INTO\s+`?admin_users`?/i, `${file} must not seed admin users automatically`);
  }
});

test('Prompt 31 regressions: numbered SQL migrations present, public enquiry & SMTP disabled, no dashboard/register/reset routes', () => {
  const migrations = fs
    .readdirSync(path.join(BACKEND_DIR, 'database/migrations'))
    .filter((f) => f !== '.gitkeep')
    .sort();
  assert.deepEqual(migrations, [
    '001_create_schema_migrations.sql',
    '002_create_admin_users.sql',
    '003_create_services_and_seed.sql',
    '004_create_enquiries.sql',
    '005_create_enquiry_status_history.sql',
    '006_create_notifications.sql',
    '007_create_activity_logs.sql',
    '008_create_rate_limits.sql',
    '009_create_cms_settings_and_tokens.sql',
    '010_create_cms_media_library.sql',
    '011_create_cms_pages.sql',
    '012_create_cms_sections.sql',
    '013_create_cms_navigation.sql',
    '014_create_cms_page_revisions.sql',
  ]);

  const envExample = readBackend('.env.example');
  assert.match(envExample, /^ENQUIRY_SUBMISSIONS_ENABLED=false\s*$/m);
  assert.match(envExample, /^MAIL_ENABLED=false\s*$/m);
  assert.match(envExample, /^PRIVACY_POLICY_VERSION=\s*$/m);

  const routeCode = readBackend('app/Routes/api.php').replace(/\/\*[\s\S]*?\*\/|\/\/.*$/gm, '');
  assert.doesNotMatch(routeCode, /register|forgot|reset-password/i);
  assert.equal(fs.existsSync(path.join(PROJECT_ROOT, 'admin/dashboard.html')), true, 'Admin dashboard shell must connect to the existing API');
});
