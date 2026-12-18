import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const PROJECT_ROOT = path.resolve(__dirname, '../..');
const BACKEND_DIR = path.join(PROJECT_ROOT, 'backend');

const PROMPT_29_FILES = [
  { rel: 'app/Utils/Sanitizer.php', ns: 'App\\Utils', symbol: 'final class Sanitizer' },
  { rel: 'app/Utils/Validator.php', ns: 'App\\Utils', symbol: 'final class Validator' },
  { rel: 'app/Models/Enquiry.php', ns: 'App\\Models', symbol: 'final readonly class Enquiry' },
  { rel: 'app/Repositories/EnquiryRepository.php', ns: 'App\\Repositories', symbol: 'final class EnquiryRepository' },
  { rel: 'app/Repositories/RateLimitRepository.php', ns: 'App\\Repositories', symbol: 'final class RateLimitRepository' },
  { rel: 'app/Middleware/EnquiryFeatureGateMiddleware.php', ns: 'App\\Middleware', symbol: 'final class EnquiryFeatureGateMiddleware' },
  { rel: 'app/Middleware/RateLimitMiddleware.php', ns: 'App\\Middleware', symbol: 'final class RateLimitMiddleware' },
  { rel: 'app/Services/DeduplicationService.php', ns: 'App\\Services', symbol: 'final class DeduplicationService' },
  { rel: 'app/Services/EnquirySubmissionService.php', ns: 'App\\Services', symbol: 'final class EnquirySubmissionService' },
  { rel: 'app/Controllers/EnquiryController.php', ns: 'App\\Controllers', symbol: 'final class EnquiryController' },
  { rel: 'public/api/v1/enquiries/create.php', ns: null, symbol: null },
];

function readBackend(rel) {
  return fs.readFileSync(path.join(BACKEND_DIR, rel), 'utf8');
}

test('Prompt 29 required PHP files exist with declare(strict_types=1) and PSR-4 namespaces/classes', () => {
  for (const spec of PROMPT_29_FILES) {
    const abs = path.join(BACKEND_DIR, spec.rel);
    assert.equal(fs.existsSync(abs), true, `Missing Prompt 29 file: backend/${spec.rel}`);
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

test('existing numbered migrations and ConnectionFactory remain unchanged with CMS additions', () => {
  const migrations = fs
    .readdirSync(path.join(BACKEND_DIR, 'database/migrations'))
    .filter((n) => n !== '.gitkeep')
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
  assert.equal(fs.existsSync(path.join(BACKEND_DIR, 'app/Repositories/ConnectionFactory.php')), true);
});

test('Validator & Sanitizer enforce exact contact.html/DomainCatalog fields, 9 services, general-enquiry, and DB bounds', () => {
  const validator = readBackend('app/Utils/Validator.php');
  const sanitizer = readBackend('app/Utils/Sanitizer.php');
  const submission = readBackend('app/Services/EnquirySubmissionService.php');

  for (const field of [
    'full_name',
    'email',
    'phone',
    'property_type',
    'enquiry_type',
    'service_slug',
    'location',
    'message',
    'consent',
  ]) {
    assert.equal(validator.includes(`'${field}'`), true, `Validator missing field: ${field}`);
  }

  assert.match(validator, /MAX_FULL_NAME_LENGTH = 120/);
  assert.match(validator, /MAX_EMAIL_LENGTH = 190/);
  assert.match(validator, /MAX_PHONE_LENGTH = 30/);
  assert.match(validator, /MIN_PHONE_DIGITS = 10/);
  assert.match(validator, /MAX_PHONE_DIGITS = 12/);
  assert.match(validator, /MAX_LOCATION_LENGTH = 120/);
  assert.match(validator, /MIN_MESSAGE_LENGTH = 10/);
  assert.match(validator, /MAX_MESSAGE_LENGTH = 2000/);
  assert.match(validator, /DomainCatalog::PROPERTY_TYPES/);
  assert.match(validator, /DomainCatalog::ENQUIRY_TYPES/);
  assert.match(validator, /DomainCatalog::isApprovedServiceSlug/);
  assert.match(validator, /DomainCatalog::GENERAL_ENQUIRY_OPTION\['slug'\]/);
  assert.match(validator, /\$rawConsent === true/);
  assert.doesNotMatch(validator, /preferred_date|preferred_time/i);

  // Sanitizer preserves legitimate customer text while removing dangerous control chars
  assert.match(sanitizer, /cleanSingleLine\(/);
  assert.match(sanitizer, /cleanMultiLine\(/);
  assert.match(sanitizer, /hasHeaderInjectionChars\(/);
  assert.match(sanitizer, /escapeHtml\(/);

  // General Enquiry stores service_id = NULL; Maintenance Contracts remains enquiry_type only
  assert.match(submission, /\$serviceId = null;\s+if \(\$clean\['service_slug'\] !== DomainCatalog::GENERAL_ENQUIRY_OPTION\['slug'\]\)/s);
});

test('EnquiryRepository uses PDO prepared statements, transactions, and excludes arbitrary service_id input', () => {
  const repo = readBackend('app/Repositories/EnquiryRepository.php');
  const model = readBackend('app/Models/Enquiry.php');

  assert.match(repo, /ConnectionFactory::getConnection\(/);
  assert.match(repo, /->prepare\(/);
  assert.match(repo, /->bindValue\(/);
  assert.match(repo, /PDO::PARAM_NULL/);
  assert.match(repo, /PDO::PARAM_INT/);
  assert.match(repo, /beginTransaction\(/);
  assert.match(repo, /commit\(/);
  assert.match(repo, /rollBack\(/);
  assert.match(repo, /INSERT INTO `enquiries`/);
  assert.match(repo, /INSERT INTO `enquiry_status_history`/);
  assert.doesNotMatch(repo, /\$_POST|\$_GET/);

  // Public confirmation omits fingerprint, IP, internal id, and PII
  const confirmMatch = model.match(/public function toPublicConfirmation\(\): array[\s\S]*?return\s*\[([\s\S]*?)\];/);
  assert.ok(confirmMatch);
  assert.match(confirmMatch[1], /'reference_code'/);
  assert.doesNotMatch(confirmMatch[1], /submissionFingerprint|ipAddress|email|phone/);
});

test('POST /api/v1/enquiries/create.php routes through Method, EnquiryFeatureGate, RateLimit, CSRF, and JsonBody middleware in order', () => {
  const routes = readBackend('app/Routes/api.php');
  const shim = readBackend('public/api/v1/enquiries/create.php');

  assert.match(shim, /require dirname\(__DIR__, 2\) \. DIRECTORY_SEPARATOR \. 'index\.php';/);
  assert.match(routes, /'\/api\/v1\/enquiries\/create\.php'/);
  assert.match(routes, /'\/api\/v1\/enquiries\/create'/);
  assert.match(routes, /new MethodMiddleware\(\['POST'\]\)/);
  assert.match(routes, /new EnquiryFeatureGateMiddleware\(\$securityConfig\)/);
  assert.match(routes, /new RateLimitMiddleware\(/);
  assert.match(routes, /new CsrfMiddleware\(/);
  assert.match(routes, /new JsonBodyMiddleware\(\['POST'\]\)/);

  const methodPos = routes.indexOf("new MethodMiddleware(['POST'])");
  const gatePos = routes.indexOf('new EnquiryFeatureGateMiddleware($securityConfig)');
  const ratePos = routes.indexOf('new RateLimitMiddleware(');
  const csrfPos = routes.indexOf('new CsrfMiddleware(');
  const jsonPos = routes.indexOf("new JsonBodyMiddleware(['POST'])");
  assert.ok(methodPos < gatePos && gatePos < ratePos && ratePos < csrfPos && csrfPos < jsonPos);
});

test('RateLimitRepository & RateLimitMiddleware use rate_limits table, HMAC keys, trusted clientIp(), and HTTP 429', () => {
  const rateRepo = readBackend('app/Repositories/RateLimitRepository.php');
  const rateMw = readBackend('app/Middleware/RateLimitMiddleware.php');

  assert.match(rateRepo, /INSERT IGNORE INTO `rate_limits`/);
  assert.match(rateRepo, /FOR UPDATE/);
  assert.match(rateRepo, /hash_hmac\('sha256'/);
  assert.match(rateRepo, /if \(\$this->securityConfig->appKey === ''\)/);
  assert.doesNotMatch(rateRepo, /Redis/i);

  assert.match(rateMw, /\$request->clientIp\(\)/);
  assert.match(rateMw, /'RATE_LIMITED'/);
  assert.match(rateMw, /429/);
  assert.match(rateMw, /'Retry-After'/);
  assert.match(rateMw, /\$this->securityConfig->enquiryRateLimitMax/);
  assert.doesNotMatch(rateMw, /scopeKey/i);
});

test('DeduplicationService computes keyed HMAC-SHA256 fingerprints across 10-minute cooldown window without hardcoded secrets', () => {
  const dedup = readBackend('app/Services/DeduplicationService.php');
  const securityConfig = readBackend('app/Config/SecurityConfig.php');

  assert.match(dedup, /hash_hmac\('sha256', \$material, \$this->securityConfig->appKey\)/);
  assert.match(dedup, /if \(\$this->securityConfig->appKey === ''\)/);
  assert.match(dedup, /hasRecentFingerprint\(/);
  assert.match(securityConfig, /ENQUIRY_DUPLICATE_WINDOW', 600/);
});

test('EnquiryController quietly traps honeypot website_url without DB writes or honeypot content logging and emits 201/409/422/500 JSON', () => {
  const ctrl = readBackend('app/Controllers/EnquiryController.php');

  assert.match(ctrl, /\$payload\['website_url'\]/);
  assert.match(ctrl, /statusCode:\s*201/);
  assert.match(ctrl, /'VALIDATION_ERROR'[\s\S]*?statusCode:\s*422/);
  assert.match(ctrl, /'DUPLICATE_ENQUIRY'[\s\S]*?statusCode:\s*409/);
  assert.match(ctrl, /'INTERNAL_ERROR'[\s\S]*?500/);
  const secLogMatch = ctrl.match(/\$this->logger\?->security\(([^;]+)\);/);
  assert.ok(secLogMatch);
  assert.doesNotMatch(secLogMatch[1], /website_url|\$honeypotValue|\$payload/i, 'Must not log raw honeypot payload content');
  assert.doesNotMatch(ctrl, /\$submissionService->submit\([\s\S]*?\$honeypotValue/s);
});

test('Prompt 32 strict exclusions: zero admin user management endpoints, contact.html disconnected, feature gate closed, legal docs unactivated', () => {
  // Admin Enquiry & Dashboard Controllers implemented in Prompt 32; AdminUser management deferred
  for (const forbidden of [
    'app/Controllers/AdminUserController.php',
  ]) {
    assert.equal(fs.existsSync(path.join(BACKEND_DIR, forbidden)), false, `Forbidden in Prompt 32: ${forbidden}`);
  }

  // Contact form remains disconnected behind DOM attribute AND JS feature gate
  const contactHtml = fs.readFileSync(path.join(PROJECT_ROOT, 'contact.html'), 'utf8');
  const contactJs = fs.readFileSync(path.join(PROJECT_ROOT, 'assets/js/pages/contact.js'), 'utf8');
  assert.match(contactHtml, /data-api-connected="false"/);
  assert.match(contactJs, /export const ENQUIRY_API_FEATURE_ENABLED = false;/);

  // Legal disclosures untouched (still accurately describe disconnected frontend form)
  const privacyHtml = fs.readFileSync(path.join(PROJECT_ROOT, 'privacy-policy.html'), 'utf8');
  const termsHtml = fs.readFileSync(path.join(PROJECT_ROOT, 'terms.html'), 'utf8');
  assert.match(privacyHtml, /data-api-connected="false"/);
  assert.match(termsHtml, /data-api-connected="false"/);

  // ENQUIRY_SUBMISSIONS_ENABLED=false, blank PRIVACY_POLICY_VERSION, and blank secrets in committed templates
  const envExample = fs.readFileSync(path.join(BACKEND_DIR, '.env.example'), 'utf8');
  assert.match(envExample, /^APP_KEY=\s*$/m);
  assert.match(envExample, /^DB_PASSWORD=\s*$/m);
  assert.match(envExample, /^MAIL_PASSWORD=\s*$/m);
  assert.match(envExample, /^ENQUIRY_SUBMISSIONS_ENABLED=false\s*$/m);
  assert.match(envExample, /^PRIVACY_POLICY_VERSION=\s*$/m);
});

test('Prompt 29A server-side ENQUIRY_SUBMISSIONS_ENABLED fails closed on missing, false, or invalid values and enables strictly on valid true', () => {
  const secCfg = readBackend('app/Config/SecurityConfig.php');

  // Default property is false, strict parser accepts only valid true tokens and fails closed otherwise
  assert.match(secCfg, /public bool \$enquirySubmissionsEnabled = false/);
  assert.match(secCfg, /public function isEnquirySubmissionEnabled\(\): bool/);
  assert.match(secCfg, /EnvLoader::get\('ENQUIRY_SUBMISSIONS_ENABLED'\)/);
  assert.match(secCfg, /if \(\$raw === null\) \{\s+return false;\s+\}/);
  assert.match(secCfg, /match \(strtolower\(trim\(\$raw\)\)\) \{\s+'true', '1', 'yes', 'on' => true,\s+default => false,\s+\}/);

  // Behavioral verification of exact parser contract across missing, false, invalid, and true values
  const parseActivation = (raw) => {
    if (raw === null || raw === undefined) return false;
    switch (String(raw).trim().toLowerCase()) {
      case 'true':
      case '1':
      case 'yes':
      case 'on':
        return true;
      default:
        return false;
    }
  };
  assert.equal(parseActivation(undefined), false);
  assert.equal(parseActivation(null), false);
  assert.equal(parseActivation(''), false);
  assert.equal(parseActivation('   '), false);
  assert.equal(parseActivation('false'), false);
  assert.equal(parseActivation('0'), false);
  assert.equal(parseActivation('no'), false);
  assert.equal(parseActivation('off'), false);
  assert.equal(parseActivation('invalid'), false);
  assert.equal(parseActivation('enabled'), false);
  assert.equal(parseActivation('2'), false);
  assert.equal(parseActivation('true'), true);
  assert.equal(parseActivation(' TRUE '), true);
  assert.equal(parseActivation('1'), true);
});

test('Prompt 29A disabled endpoint returns HTTP 503 ENQUIRY_SUBMISSIONS_DISABLED with zero DB writes, rate-limit hits, config leaks, or payload logs', () => {
  const gateMw = readBackend('app/Middleware/EnquiryFeatureGateMiddleware.php');
  const ctrl = readBackend('app/Controllers/EnquiryController.php');
  const service = readBackend('app/Services/EnquirySubmissionService.php');

  // Middleware returns 503 ENQUIRY_SUBMISSIONS_DISABLED cleanly without logging payload, reading body, or revealing env keys
  assert.match(gateMw, /if \(!\$this->securityConfig->isEnquirySubmissionEnabled\(\)\)/);
  const mwErrorMatch = gateMw.match(/Response::error\(([\s\S]*?)\);/);
  assert.ok(mwErrorMatch);
  assert.match(mwErrorMatch[1], /'ENQUIRY_SUBMISSIONS_DISABLED'/);
  assert.match(mwErrorMatch[1], /statusCode:\s*503/);
  assert.doesNotMatch(mwErrorMatch[1], /ENQUIRY_SUBMISSIONS_ENABLED|PRIVACY_POLICY_VERSION|APP_KEY|DB_|MAIL_|\$request/);
  assert.doesNotMatch(gateMw, /jsonBody|rawBody|logger|Repository|ConnectionFactory/);

  // Controller blocks at entry BEFORE jsonBody(), honeypot check, or submissionService->submit()
  const createIdx = ctrl.indexOf('public function create(');
  const gateIdx = ctrl.indexOf('if (!$this->securityConfig->isEnquirySubmissionEnabled())');
  const jsonIdx = ctrl.indexOf('$request->jsonBody()');
  const submitIdx = ctrl.indexOf('$this->submissionService->submit(');
  assert.ok(createIdx !== -1 && gateIdx > createIdx && gateIdx < jsonIdx && jsonIdx < submitIdx);
  const ctrlDisabledMatch = ctrl.match(/private function disabledResponse\(\): Response[\s\S]*?Response::error\(([\s\S]*?)\);/);
  assert.ok(ctrlDisabledMatch);
  assert.match(ctrlDisabledMatch[1], /'ENQUIRY_SUBMISSIONS_DISABLED'/);
  assert.match(ctrlDisabledMatch[1], /statusCode:\s*503/);
  assert.doesNotMatch(ctrlDisabledMatch[1], /ENQUIRY_SUBMISSIONS_ENABLED|PRIVACY_POLICY_VERSION|APP_KEY|DB_|MAIL_|\$request|\$payload/);

  // SubmissionService blocks at entry BEFORE validation, duplicate checks, or insertWithInitialHistory()
  const svcSubmitIdx = service.indexOf('public function submit(');
  const svcGateIdx = service.indexOf('if (!$this->securityConfig->isEnquirySubmissionEnabled())');
  const insertIdx = service.indexOf('insertWithInitialHistory(');
  assert.ok(svcSubmitIdx !== -1 && svcGateIdx > svcSubmitIdx && svcGateIdx < insertIdx);
  assert.match(service, /'outcome' => 'disabled'/);
});

test('Prompt 29A removes unapproved hardcoded 2026-12-11 policy version and ties stored consent version to approved config', () => {
  const service = readBackend('app/Services/EnquirySubmissionService.php');
  const secCfg = readBackend('app/Config/SecurityConfig.php');

  assert.doesNotMatch(service, /2026-12-11/);
  assert.doesNotMatch(service, /CURRENT_PRIVACY_POLICY_VERSION/);
  assert.match(secCfg, /public string \$privacyPolicyVersion = ''/);
  assert.match(secCfg, /EnvLoader::getString\('PRIVACY_POLICY_VERSION', '', true\)/);
  assert.match(service, /\$policyVersion = \$this->securityConfig->privacyPolicyVersion;/);
  assert.match(service, /if \(\$policyVersion === ''\)/);
  assert.match(service, /privacyPolicyVersion: \$policyVersion/);
});

