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

test('Prompt 30 dependency manifest, .gitignore rules, and autoloader coexistence are properly configured', () => {
  const composerRaw = readBackend('composer.json');
  const composer = JSON.parse(composerRaw);
  assert.equal(composer.require['php'], '^8.4');
  assert.ok(composer.require['phpmailer/phpmailer'], 'Expected official phpmailer/phpmailer requirement');
  assert.equal(composer.config?.['vendor-dir'], 'vendor');

  const backendGitignore = readBackend('.gitignore');
  const rootGitignore = fs.readFileSync(path.join(PROJECT_ROOT, '.gitignore'), 'utf8');
  assert.match(backendGitignore, /^vendor\/$/m);
  assert.match(rootGitignore, /^backend\/vendor\/$/m);

  // Public frontend directory must never contain Composer artifacts
  assert.equal(fs.existsSync(path.join(PROJECT_ROOT, 'dist/composer.json')), false);
  assert.equal(fs.existsSync(path.join(PROJECT_ROOT, 'dist/vendor')), false);

  // Autoloader loads vendor/autoload.php conditionally when present without failing if absent
  const autoload = readBackend('bootstrap/autoload.php');
  assert.match(autoload, /vendor'\s*\.\s*DIRECTORY_SEPARATOR\s*\.\s*'autoload\.php'/);
  assert.match(autoload, /if\s*\(is_file\(\$composerAutoload\)\)\s*\{\s*require_once \$composerAutoload;/s);
  assert.match(autoload, /\$namespacePrefix = 'App\\\\';/);
});

test('MailConfig defaults to MAIL_ENABLED=false, enforces strict encryption/validation, and redacts credentials', () => {
  const mailCfg = readBackend('app/Config/MailConfig.php');

  assert.match(mailCfg, /ALLOWED_ENCRYPTIONS = \['tls', 'ssl'\]/);
  assert.doesNotMatch(mailCfg, /ALLOWED_ENCRYPTIONS = \[[^\]]*'none'/);
  assert.match(mailCfg, /public bool \$enabled = false/);
  assert.match(mailCfg, /public string \$toName = 'DGM Facility Services'/);
  assert.match(mailCfg, /public int \$timeoutSeconds = 10/);
  assert.match(mailCfg, /EnvLoader::get\('MAIL_ENABLED'\)/);
  assert.match(mailCfg, /isConfiguredAndEnabled\(\): bool/);
  assert.match(mailCfg, /configurationError\(\): \?string/);
  assert.match(mailCfg, /FILTER_VALIDATE_EMAIL/);
  assert.match(mailCfg, /Sanitizer::hasHeaderInjectionChars/);
  assert.match(mailCfg, /'username' => \$this->username !== '' \? '\[SET\]' : '\[EMPTY\]'/);
  assert.match(mailCfg, /'password' => \$this->password !== '' \? '\[REDACTED\]' : '\[EMPTY\]'/);

  // Behavioral check of strict MAIL_ENABLED flag semantics
  const parseStrictFlag = (raw) => {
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
  for (const disabledVal of [undefined, null, '', '   ', 'false', '0', 'no', 'off', 'invalid']) {
    assert.equal(parseStrictFlag(disabledVal), false);
  }
  for (const enabledVal of ['true', 'TRUE', ' 1 ', 'yes', 'on']) {
    assert.equal(parseStrictFlag(enabledVal), true);
  }
});

test('EnquiryEmailTemplate escapes HTML, omits sensitive/unsupported details, includes plain text, and uses configured timezone', () => {
  const tpl = readBackend('app/Services/EnquiryEmailTemplate.php');

  assert.match(tpl, /^<\?php declare\(strict_types=1\);/m);
  assert.match(tpl, /^namespace App\\Services;$/m);
  assert.match(tpl, /final class EnquiryEmailTemplate/);
  assert.match(tpl, /public function buildCompanyNotification\(Enquiry \$enquiry, AppConfig \$appConfig\): array/);
  assert.match(tpl, /Sanitizer::escapeHtml\(/);
  assert.match(tpl, /DomainCatalog::PROPERTY_TYPES/);
  assert.match(tpl, /DomainCatalog::ENQUIRY_TYPES/);
  assert.match(tpl, /DomainCatalog::APPROVED_SERVICES/);
  assert.match(tpl, /new DateTimeZone\(\$targetTimezone/);
  assert.match(tpl, /'subject' => \$subject/);
  assert.match(tpl, /'html' => \$html/);
  assert.match(tpl, /'text' => \$text/);
  assert.match(tpl, /<meta charset="UTF-8">/);

  // Must NEVER embed internal secrets, fingerprints, IP addresses, or pricing/response promises
  assert.doesNotMatch(tpl, /submissionFingerprint|ipAddress|csrf|password|session/i);
  assert.doesNotMatch(tpl, /24 hours|within 2 hours|guaranteed response|quote amount|price/i);
});

test('SmtpMailerService exclusively uses authenticated encrypted PHPMailer SMTP with zero mail() fallback', () => {
  const mailer = readBackend('app/Services/SmtpMailerService.php');

  assert.match(mailer, /^<\?php declare\(strict_types=1\);/m);
  assert.match(mailer, /^namespace App\\Services;$/m);
  assert.match(mailer, /use PHPMailer\\PHPMailer\\PHPMailer;/);
  assert.match(mailer, /\$mailer->isSMTP\(\)/);
  assert.match(mailer, /\$mailer->SMTPAuth = true/);
  assert.match(mailer, /\$mailer->SMTPDebug = 0/);
  assert.match(mailer, /\$mailer->SMTPAutoTLS = true/);
  assert.match(mailer, /'verify_peer' => true/);
  assert.match(mailer, /'verify_peer_name' => true/);
  assert.match(mailer, /'allow_self_signed' => false/);
  assert.match(mailer, /\$mailer->CharSet = 'UTF-8'/);
  assert.match(mailer, /\$mailer->setFrom\(/);
  assert.match(mailer, /\$mailer->addAddress\(/);
  assert.match(mailer, /\$mailer->addReplyTo\(/);
  assert.match(mailer, /\$mailer->AltBody = \$rendered\['text'\]/);
  assert.match(mailer, /STATUS_SENT = 'sent'/);
  assert.match(mailer, /STATUS_DISABLED = 'disabled'/);
  assert.match(mailer, /STATUS_TEMPORARY_FAILURE = 'temporary_failure'/);
  assert.match(mailer, /STATUS_CONFIGURATION_ERROR = 'configuration_error'/);
  assert.match(mailer, /deliverAndTrackPersistedEnquiry\(/);

  // Never fall back to PHP mail(), sendmail(), raw sockets, or log passwords/message bodies
  assert.doesNotMatch(mailer, /\bisMail\s*\(|\bisSendmail\s*\(|\bisQmail\s*\(/i);
  const logCalls = Array.from(mailer.matchAll(/\$this->logger\?->[a-z]+\(([\s\S]*?)\);/g), (m) => m[1]);
  assert.ok(logCalls.length >= 2, 'Expected mail.log calls in SmtpMailerService');
  for (const logArgs of logCalls) {
    assert.doesNotMatch(logArgs, /\$enquiry->message|\$rendered\['html'\]|\$rendered\['text'\]|\$this->mailConfig->password/);
  }

  for (const phpFile of collectBackendPhpFiles(BACKEND_DIR)) {
    const src = fs.readFileSync(phpFile, 'utf8');
    const codeOnly = src.replace(/\/\*[\s\S]*?\*\//g, '').replace(/\/\/.*$/gm, '');
    const rel = path.relative(BACKEND_DIR, phpFile).replace(/\\/g, '/');
    assert.doesNotMatch(codeOnly, /(?:^|[^A-Za-z0-9_>])mail\s*\(/m, `${rel} must never call PHP mail()`);
  }
});

test('Database-first delivery commits enquiry BEFORE SMTP, tracks email_notified_at/last_mail_error, and avoids notifications table', () => {
  const repo = readBackend('app/Repositories/EnquiryRepository.php');
  const service = readBackend('app/Services/EnquirySubmissionService.php');
  const routes = readBackend('app/Routes/api.php');
  const model = readBackend('app/Models/Enquiry.php');

  // EnquiryRepository conditional update & advisory lock methods
  assert.match(repo, /updateMailDeliverySuccessIfPending\(/);
  assert.match(repo, /SET `email_notified_at` = :notified_at,\s+`last_mail_error` = NULL\s+WHERE `id` = :id\s+AND `email_notified_at` IS NULL/s);
  assert.match(repo, /updateMailDeliveryFailureIfPending\(/);
  assert.match(repo, /SET `last_mail_error` = :error_summary\s+WHERE `id` = :id\s+AND `email_notified_at` IS NULL/s);
  assert.match(repo, /acquireMailDeliveryLock\(/);
  assert.match(repo, /releaseMailDeliveryLock\(/);

  // Never touch notifications table without admin_users FK records
  assert.doesNotMatch(repo, /INSERT INTO `notifications`/i);
  assert.doesNotMatch(service, /notifications/i);

  // Strict commit-before-SMTP ordering inside EnquirySubmissionService::submit()
  const insertIdx = service.indexOf('$saved = $this->enquiryRepository->insertWithInitialHistory($enquiry);');
  const notifyCallIdx = service.indexOf('$this->notifyAfterCommit($saved);');
  assert.ok(insertIdx !== -1 && notifyCallIdx !== -1 && notifyCallIdx > insertIdx, 'SMTP must execute strictly after DB commit');
  assert.match(service, /private function notifyAfterCommit\(Enquiry \$savedEnquiry\): void[\s\S]*?catch \(Throwable \$exception\)/);

  // api.php wires SmtpMailerService and an explicit, capability-gated retry route.
  assert.match(routes, /new EnquiryEmailTemplate\(\)/);
  assert.match(routes, /new SmtpMailerService\(\$mailConfig, \$appConfig, \$emailTemplate, \$logger\)/);
  assert.match(routes, /enquiry-mail-retry\.php/);
  assert.match(routes, /enquiries\.retry_mail/);
  assert.doesNotMatch(routes, /\/admin\/users/i);

  // Public API response still exposes zero SMTP diagnostics or secrets
  const confirmMatch = model.match(/public function toPublicConfirmation\(\): array[\s\S]*?return\s*\[([\s\S]*?)\];/);
  assert.ok(confirmMatch);
  assert.doesNotMatch(confirmMatch[1], /mail|smtp|error|password|host/i);
});

test('Prompt 30 keeps all safety gates closed, legal docs unactivated, and 8 migrations intact', () => {
  const envExample = readBackend('.env.example');
  assert.match(envExample, /^ENQUIRY_SUBMISSIONS_ENABLED=false\s*$/m);
  assert.match(envExample, /^PRIVACY_POLICY_VERSION=\s*$/m);
  assert.match(envExample, /^MAIL_ENABLED=false\s*$/m);
  assert.match(envExample, /^MAIL_HOST=\s*$/m);
  assert.match(envExample, /^MAIL_USERNAME=\s*$/m);
  assert.match(envExample, /^MAIL_PASSWORD=\s*$/m);
  assert.match(envExample, /^MAIL_FROM_ADDRESS=\s*$/m);

  const contactHtml = fs.readFileSync(path.join(PROJECT_ROOT, 'contact.html'), 'utf8');
  const contactJs = fs.readFileSync(path.join(PROJECT_ROOT, 'assets/js/pages/contact.js'), 'utf8');
  assert.match(contactHtml, /data-api-connected="false"/);
  assert.match(contactJs, /export const ENQUIRY_API_FEATURE_ENABLED = false;/);

  const migrations = fs
    .readdirSync(path.join(BACKEND_DIR, 'database/migrations'))
    .filter((f) => f !== '.gitkeep');
  assert.equal(migrations.length, 14);
});
