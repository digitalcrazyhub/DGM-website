import test from 'node:test';
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const PROJECT_ROOT = path.resolve(__dirname, '../..');
const BACKEND_DIR = path.join(PROJECT_ROOT, 'backend');

const PROMPT_28_FILES = [
  { rel: 'app/Utils/Request.php', ns: 'App\\Utils', symbol: 'final class Request' },
  { rel: 'app/Utils/Response.php', ns: 'App\\Utils', symbol: 'final class Response' },
  { rel: 'app/Utils/CsrfToken.php', ns: 'App\\Utils', symbol: 'final class CsrfToken' },
  { rel: 'app/Utils/SessionManager.php', ns: 'App\\Utils', symbol: 'final class SessionManager' },
  { rel: 'app/Utils/Logger.php', ns: 'App\\Utils', symbol: 'final class Logger' },
  { rel: 'app/Middleware/MiddlewareInterface.php', ns: 'App\\Middleware', symbol: 'interface MiddlewareInterface' },
  { rel: 'app/Middleware/SecurityHeadersMiddleware.php', ns: 'App\\Middleware', symbol: 'final class SecurityHeadersMiddleware' },
  { rel: 'app/Middleware/MethodMiddleware.php', ns: 'App\\Middleware', symbol: 'final class MethodMiddleware' },
  { rel: 'app/Middleware/JsonBodyMiddleware.php', ns: 'App\\Middleware', symbol: 'final class JsonBodyMiddleware' },
  { rel: 'app/Middleware/CsrfMiddleware.php', ns: 'App\\Middleware', symbol: 'final class CsrfMiddleware' },
  { rel: 'app/Controllers/CsrfController.php', ns: 'App\\Controllers', symbol: 'final class CsrfController' },
  { rel: 'app/Routes/Router.php', ns: 'App\\Routes', symbol: 'final class Router' },
  { rel: 'app/Routes/api.php', ns: null, symbol: null },
  { rel: 'public/api/index.php', ns: null, symbol: null },
  { rel: 'public/api/v1/csrf-token.php', ns: null, symbol: null },
  { rel: 'public/api/.htaccess', ns: null, symbol: null },
];

function collectBackendPhpFiles(dir) {
  const results = [];
  for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
    const full = path.join(dir, entry.name);
    if (entry.isDirectory() && entry.name !== 'vendor') {
      results.push(...collectBackendPhpFiles(full));
    } else if (entry.isFile() && entry.name.endsWith('.php')) {
      results.push(full);
    }
  }
  return results;
}

function readBackend(rel) {
  return fs.readFileSync(path.join(BACKEND_DIR, rel), 'utf8');
}

test('Prompt 28 required files, strict_types=1 declarations, and PSR-4 namespaces/classes match', () => {
  for (const spec of PROMPT_28_FILES) {
    const full = path.join(BACKEND_DIR, spec.rel);
    assert.equal(fs.existsSync(full), true, `Missing Prompt 28 file: backend/${spec.rel}`);
    const content = fs.readFileSync(full, 'utf8');

    if (spec.rel.endsWith('.php')) {
      assert.match(content, /^<\?php declare\(strict_types=1\);/, `${spec.rel} must enforce strict_types=1`);
    }
    if (spec.ns) {
      assert.match(
        content,
        new RegExp(`^namespace ${spec.ns.replace(/\\/g, '\\\\')};$`, 'm'),
        `${spec.rel} must declare namespace ${spec.ns}`
      );
    }
    if (spec.symbol) {
      assert.equal(content.includes(spec.symbol), true, `${spec.rel} must declare ${spec.symbol}`);
    }
  }

  // Verify autoloader maps App\ strictly to backend/app/
  const autoload = readBackend('bootstrap/autoload.php');
  assert.match(autoload, /\$namespacePrefix = 'App\\\\';/);
  assert.match(autoload, /str_starts_with\(\$resolvedFile, \$normalizedBase\)/);
});

test('Router handles explicit routes, 404/405 JSON responses, and forbids dynamic path/class loading', () => {
  const routerSrc = readBackend('app/Routes/Router.php');
  const apiRoutesSrc = readBackend('app/Routes/api.php');

  assert.match(routerSrc, /'NOT_FOUND'.*404/);
  assert.match(routerSrc, /'METHOD_NOT_ALLOWED'/);
  assert.match(routerSrc, /statusCode:\s*405/);
  assert.match(routerSrc, /'Allow'\s*=>/);
  assert.match(routerSrc, /runPipeline\(/);
  assert.doesNotMatch(routerSrc, /\b(?:include|require)(?:_once)?\s*\(/);
  assert.doesNotMatch(routerSrc, /new\s+\$/);

  assert.match(apiRoutesSrc, /'\/api\/v1\/csrf-token\.php'/);
  assert.match(apiRoutesSrc, /'\/api\/v1\/csrf-token'/);
  assert.match(apiRoutesSrc, /new CsrfController\(/);
  assert.match(apiRoutesSrc, /new MethodMiddleware\(\['GET'\]\)/);
});

test('CsrfToken and CsrfMiddleware enforce cryptographic random_bytes() and constant-time hash_equals()', () => {
  const csrfSrc = readBackend('app/Utils/CsrfToken.php');
  const csrfMwSrc = readBackend('app/Middleware/CsrfMiddleware.php');

  assert.match(csrfSrc, /bin2hex\(random_bytes\(/);
  assert.match(csrfSrc, /hash_equals\(\$stored,\s*\$candidateToken\)/);
  assert.match(csrfSrc, /\$this->session->set\(/);
  assert.doesNotMatch(csrfSrc, /mt_rand|rand\(|uniqid\(|md5\(|sha1\(/i);

  assert.match(csrfMwSrc, /'POST',\s*'PUT',\s*'PATCH',\s*'DELETE'/);
  assert.match(csrfMwSrc, /'CSRF_INVALID'.*403/s);
  assert.doesNotMatch(csrfMwSrc, /'token'\s*=>\s*\$candidateToken/i, 'CsrfMiddleware must never log candidate tokens');
});

test('SessionManager configures HttpOnly, SameSite=Strict, HTTPS Secure, strict mode, and 30-min idle timeout before session_start()', () => {
  const src = readBackend('app/Utils/SessionManager.php');
  const securityConfig = readBackend('app/Config/SecurityConfig.php');

  const startMethodIdx = src.indexOf('public function start(');
  assert.ok(startMethodIdx !== -1);
  const startMethodSrc = src.slice(startMethodIdx);
  const iniStrictPos = startMethodSrc.indexOf('session.use_strict_mode');
  const cookieParamsPos = startMethodSrc.indexOf('session_set_cookie_params(');
  const startPos = startMethodSrc.indexOf('session_start(');
  assert.ok(iniStrictPos !== -1 && cookieParamsPos !== -1 && startPos !== -1);
  assert.ok(iniStrictPos < startPos && cookieParamsPos < startPos, 'Cookie/session flags must be configured BEFORE session_start()');

  assert.match(src, /session\.use_strict_mode',\s*'1'/);
  assert.match(src, /session\.use_only_cookies',\s*'1'/);
  assert.match(src, /session\.cookie_httponly',\s*'1'/);
  assert.match(src, /session\.cookie_samesite',\s*'Strict'/);
  assert.match(src, /'httponly'\s*=>\s*true/);
  assert.match(src, /'samesite'\s*=>\s*'Strict'/);
  assert.match(src, /\$isHttps\s*\|\|\s*\$this->securityConfig->cookieSecure/);
  assert.match(src, /session_regenerate_id\(/);
  assert.match(src, /enforceIdleTimeout\(/);
  assert.match(securityConfig, /EnvLoader::getInt\('SESSION_IDLE_TIMEOUT',\s*1800\)/);
  assert.doesNotMatch(src, /session_id\(/, 'SessionManager must never expose session_id()');
});

test('Request and JsonBodyMiddleware enforce body size caps, JSON validation, and untrusted proxy header isolation', () => {
  const reqSrc = readBackend('app/Utils/Request.php');
  const jsonMwSrc = readBackend('app/Middleware/JsonBodyMiddleware.php');

  assert.match(reqSrc, /DEFAULT_MAX_BODY_BYTES = 65536/);
  assert.match(reqSrc, /JSON_THROW_ON_ERROR/);
  assert.match(reqSrc, /PAYLOAD_TOO_LARGE/);
  assert.match(reqSrc, /INVALID_JSON/);
  assert.match(reqSrc, /FILTER_VALIDATE_IP/);
  assert.match(reqSrc, /if \(\$this->trustedProxies === \[\]/);
  assert.doesNotMatch(reqSrc, /HTTP_X_FORWARDED_HOST/);

  assert.match(jsonMwSrc, /'PAYLOAD_TOO_LARGE'[\s\S]*?413/);
  assert.match(jsonMwSrc, /'UNSUPPORTED_MEDIA_TYPE'[\s\S]*?415/);
  assert.match(jsonMwSrc, /'INVALID_JSON'[\s\S]*?400/);
});

test('Response enforces JSON headers, buffer cleanup, safe encoding, and zero secret/trace leakage', () => {
  const resSrc = readBackend('app/Utils/Response.php');

  assert.match(resSrc, /Content-Type',\s*'application\/json; charset=utf-8'/);
  assert.match(resSrc, /JSON_HEX_TAG[\s\S]*?JSON_HEX_AMP[\s\S]*?JSON_THROW_ON_ERROR/);
  assert.match(resSrc, /ob_end_clean\(\)/);
  assert.doesNotMatch(resSrc, /getTraceAsString|var_dump|print_r/);
});

test('SecurityHeadersMiddleware and entire backend reject wildcard CORS and apply strict security headers', () => {
  const secSrc = readBackend('app/Middleware/SecurityHeadersMiddleware.php');

  assert.match(secSrc, /'X-Content-Type-Options'\s*=>\s*'nosniff'/);
  assert.match(secSrc, /'X-Frame-Options'\s*=>\s*'DENY'/);
  assert.match(secSrc, /'Content-Security-Policy'\s*=>\s*"default-src 'none'; frame-ancestors 'none'"/);
  assert.match(secSrc, /'Referrer-Policy'\s*=>\s*'strict-origin-when-cross-origin'/);
  assert.match(secSrc, /'X-Robots-Tag'\s*=>\s*'noindex, nofollow'/);
  assert.match(secSrc, /'Cache-Control'\s*=>\s*'no-store/);
  assert.match(secSrc, /'ORIGIN_NOT_ALLOWED'/);

  for (const phpFile of collectBackendPhpFiles(BACKEND_DIR)) {
    const content = fs.readFileSync(phpFile, 'utf8');
    const rel = path.relative(BACKEND_DIR, phpFile).replace(/\\/g, '/');
    assert.doesNotMatch(
      content,
      /Access-Control-Allow-Origin/i,
      `${rel} must never set permissive or wildcard CORS headers`
    );
  }
});

test('Logger writes strictly to allowlisted private log files, redacts secrets, and fails safely', () => {
  const loggerSrc = readBackend('app/Utils/Logger.php');

  assert.match(loggerSrc, /'app'\s*=>\s*'app\.log'/);
  assert.match(loggerSrc, /'security'\s*=>\s*'security\.log'/);
  assert.match(loggerSrc, /'mail'\s*=>\s*'mail\.log'/);
  for (const keyFrag of ['password', 'secret', 'token', 'csrf', 'cookie', 'session', 'dsn']) {
    assert.equal(loggerSrc.includes(`'${keyFrag}'`), true, `Logger missing redaction rule for ${keyFrag}`);
  }
  assert.match(loggerSrc, /catch \(Throwable\)/);
  assert.match(loggerSrc, /FILE_APPEND \| LOCK_EX/);
});

test('CSRF API endpoint, entrypoints, and .htaccess enforce isolation and JSON envelope contract', () => {
  const indexSrc = readBackend('public/api/index.php');
  const csrfEntrySrc = readBackend('public/api/v1/csrf-token.php');
  const controllerSrc = readBackend('app/Controllers/CsrfController.php');
  const apiHtaccess = readBackend('public/api/.htaccess');
  const backendHtaccess = readBackend('.htaccess');
  const logsHtaccess = readBackend('storage/logs/.htaccess');

  assert.match(csrfEntrySrc, /require dirname\(__DIR__\) \. DIRECTORY_SEPARATOR \. 'index\.php';/);
  assert.match(indexSrc, /bootstrap' \. DIRECTORY_SEPARATOR \. 'app\.php'/);
  assert.match(indexSrc, /\$router->addGlobalMiddleware\(\$securityHeaders\)/);
  assert.match(indexSrc, /\$router->dispatch\(\$request\)/);
  assert.match(controllerSrc, /'csrf_token'\s*=>\s*\$token/);

  assert.match(apiHtaccess, /Options -Indexes/);
  assert.match(apiHtaccess, /Require all denied/);
  assert.match(apiHtaccess, /RewriteRule \^ index\.php \[L,QSA\]/);
  assert.match(backendHtaccess, /Require all denied/);
  assert.match(logsHtaccess, /Require all denied/);
});

test('Database schema remains unchanged while API and admin shell paths use the current architecture', () => {
  // Migrations & ConnectionFactory intact
  const migrations = fs
    .readdirSync(path.join(BACKEND_DIR, 'database/migrations'))
    .filter((f) => f !== '.gitkeep');
  assert.equal(migrations.length, 14);
  assert.equal(fs.existsSync(path.join(BACKEND_DIR, 'app/Repositories/ConnectionFactory.php')), true);

  assert.equal(fs.existsSync(path.join(BACKEND_DIR, 'app/Controllers/AdminUserController.php')), false);
  assert.equal(fs.existsSync(path.join(PROJECT_ROOT, 'admin')), false);
  assert.equal(fs.existsSync(path.join(PROJECT_ROOT, 'account')), false);
  assert.equal(fs.existsSync(path.join(PROJECT_ROOT, 'auth')), false);

  // Contact form remains disconnected
  const contactHtml = fs.readFileSync(path.join(PROJECT_ROOT, 'dist/contact.html'), 'utf8');
  assert.match(contactHtml, /data-api-connected="false"/);
  assert.equal(fs.existsSync(path.join(PROJECT_ROOT, 'api/index.php')), true);
});

test('DEF-010: SecurityHeadersMiddleware isolates local loopback origins strictly to APP_ENV=local and enforces strict Origin parsing', () => {
  const secSrc = readBackend('app/Middleware/SecurityHeadersMiddleware.php');
  const appCfgSrc = readBackend('app/Config/AppConfig.php');

  assert.match(secSrc, /LOCAL_LOOPBACK_HOSTS\s*=\s*\[[\s\S]*?'dgm\.local'[\s\S]*?'localhost'[\s\S]*?'127\.0\.0\.1'[\s\S]*?'\[::1\]'/);
  assert.match(secSrc, /if \(!\$this->appConfig->isLocal\(\)\)/);
  assert.match(secSrc, /\$configuredScheme === 'https' && \$requestScheme !== 'https'/);
  assert.match(appCfgSrc, /if \(\$env === 'local'\)/);
  assert.match(appCfgSrc, /APP_LOCAL_ORIGINS/);

  const phpOut = execFileSync('php', [path.join(BACKEND_DIR, 'tests/foundation-check.php')], {
    cwd: PROJECT_ROOT,
    encoding: 'utf8',
    windowsHide: true,
  });
  assert.match(phpOut, /All PHP 8\.4 foundation checks passed cleanly\./);
});
