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

const PROMPT_32_FILES = [
  { rel: 'app/Models/ActivityLog.php', ns: 'App\\Models', symbol: 'final readonly class ActivityLog' },
  { rel: 'app/Models/Notification.php', ns: 'App\\Models', symbol: 'final readonly class Notification' },
  { rel: 'app/Repositories/ActivityLogRepository.php', ns: 'App\\Repositories', symbol: 'final class ActivityLogRepository' },
  { rel: 'app/Repositories/NotificationRepository.php', ns: 'App\\Repositories', symbol: 'final class NotificationRepository' },
  { rel: 'app/Repositories/AdminEnquiryRepository.php', ns: 'App\\Repositories', symbol: 'final class AdminEnquiryRepository' },
  { rel: 'app/Controllers/DashboardController.php', ns: 'App\\Controllers', symbol: 'final class DashboardController' },
  { rel: 'app/Controllers/AdminEnquiryController.php', ns: 'App\\Controllers', symbol: 'final class AdminEnquiryController' },
  { rel: 'app/Controllers/NotificationController.php', ns: 'App\\Controllers', symbol: 'final class NotificationController' },
  { rel: 'app/Controllers/ActivityController.php', ns: 'App\\Controllers', symbol: 'final class ActivityController' },
  { rel: 'public/api/v1/admin/dashboard.php', ns: null, symbol: null },
  { rel: 'public/api/v1/admin/enquiries.php', ns: null, symbol: null },
  { rel: 'public/api/v1/admin/enquiry.php', ns: null, symbol: null },
  { rel: 'public/api/v1/admin/enquiry-status.php', ns: null, symbol: null },
  { rel: 'public/api/v1/admin/enquiry-note.php', ns: null, symbol: null },
  { rel: 'public/api/v1/admin/enquiry-assignment.php', ns: null, symbol: null },
  { rel: 'public/api/v1/admin/notifications.php', ns: null, symbol: null },
  { rel: 'public/api/v1/admin/notification-read.php', ns: null, symbol: null },
  { rel: 'public/api/v1/admin/activity.php', ns: null, symbol: null },
];

test('Prompt 32 required files exist with declare(strict_types=1) and exact PSR-4 namespaces', () => {
  for (const spec of PROMPT_32_FILES) {
    const abs = path.join(BACKEND_DIR, spec.rel);
    assert.equal(fs.existsSync(abs), true, `Missing Prompt 32 file: backend/${spec.rel}`);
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

test('Dashboard and Enquiry listing repositories enforce aggregation, search filters, and safe sorting allowlist', () => {
  const repo = readBackend('app/Repositories/AdminEnquiryRepository.php');

  // Aggregation queries
  assert.match(repo, /SUM\(CASE WHEN `status` = "new" THEN 1 ELSE 0 END\) AS `new_count`/);
  assert.match(repo, /SUM\(CASE WHEN `status` IN \("contacted", "follow_up", "quoted"\) THEN 1 ELSE 0 END\) AS `in_progress_count`/);
  assert.match(repo, /GROUP BY `status`/);

  // Search filter matching reference code, name, email, phone
  assert.match(repo, /`reference_code` LIKE :q1 OR e\.`full_name` LIKE :q2 OR e\.`email` LIKE :q3 OR e\.`phone` LIKE :q4 OR e\.`phone_digits` LIKE :q5/);

  // Strict sorting allowlist
  assert.match(repo, /\$allowedSorts\s*=\s*\[\s*'created_at'/);
  assert.match(repo, /\$orderByCol\s*=\s*\$allowedSorts\[\$sortKey\]\s*\?\?\s*'e\.`created_at`'/);
});

test('Enquiry detail serialization excludes internal fingerprints and sensitive data', () => {
  const ctrl = readBackend('app/Controllers/AdminEnquiryController.php');

  const showMethod = ctrl.match(/public function show\(Request \$request\): Response([\s\S]*?)public function updateStatus/);
  assert.ok(showMethod);
  assert.match(showMethod[1], /'reference_code'/);
  assert.match(showMethod[1], /'full_name'/);
  assert.match(showMethod[1], /'email'/);
  assert.match(showMethod[1], /'status'/);
  assert.doesNotMatch(showMethod[1], /submission_fingerprint|ip_address|password|hash|last_mail_error/i);
});

test('Status update, internal notes, and assignment policies use transactions and audit logging', () => {
  const repo = readBackend('app/Repositories/AdminEnquiryRepository.php');
  const ctrl = readBackend('app/Controllers/AdminEnquiryController.php');

  // Status update transaction & history insertion
  assert.match(repo, /updateStatus\(/);
  assert.match(repo, /INSERT INTO `enquiry_status_history`\s*\([\s\S]*?`entry_type`.*?`old_status`.*?`new_status`.*?`changed_by_admin_id`.*?`remark`\s*\)/s);

  // Internal note insertion with entry_type = 'note'
  assert.match(repo, /addNote\(/);
  assert.match(repo, /`entry_type`,\s*`old_status`,\s*`new_status`,\s*`changed_by_admin_id`,\s*`remark`,\s*`follow_up_at`\s*\)\s*VALUES\s*\([\s\S]*?"note"/s);

  // Assignment validation against active admin
  assert.match(ctrl, /\$this->adminUserRepository->isActiveAdmin\(\$assignedAdminId\)/);
});

test('Notifications and activity logs enforce ownership, pagination, and RBAC capabilities', () => {
  const notifRepo = readBackend('app/Repositories/NotificationRepository.php');
  const activityRepo = readBackend('app/Repositories/ActivityLogRepository.php');
  const routes = readBackend('app/Routes/api.php');

  // Notification ownership check
  assert.match(notifRepo, /`admin_user_id` = :admin_id OR `admin_user_id` IS NULL/);
  assert.match(notifRepo, /markAsRead\(/);

  // ActivityLog model safe array excludes IP address
  const activityModel = readBackend('app/Models/ActivityLog.php');
  assert.match(activityModel, /public function toSafeArray\(\): array[\s\S]*?return\s*\[([\s\S]*?)\];/);
  assert.doesNotMatch(activityModel, /'ip_address'/);

  // Routes wire RoleMiddleware with exact capabilities
  assert.match(routes, /'enquiries\.view'/);
  assert.match(routes, /'enquiries\.update_status'/);
  assert.match(routes, /'enquiries\.add_note'/);
  assert.match(routes, /'enquiries\.assign'/);
  assert.match(routes, /'notifications\.manage_own'/);
  assert.match(routes, /\$csrfToken/);
});

test('Broadcast notifications use per-administrator read receipts with no schema change', () => {
  const repo = readBackend('app/Repositories/NotificationRepository.php');
  assert.match(repo, /__broadcast_read_receipt/);
  assert.match(repo, /nr\.`admin_user_id` = :receipt_admin_id/);
  assert.match(repo, /nr\.`entity_id` = `notifications`\.`id`/);
  assert.match(repo, /unread_count/);
  assert.doesNotMatch(repo, /CREATE TABLE|ALTER TABLE|migration/i);
});

test('Repeated assignments are no-op changes and status updates are no-op without history duplication', () => {
  const repo = readBackend('app/Repositories/AdminEnquiryRepository.php');
  const ctrl = readBackend('app/Controllers/AdminEnquiryController.php');

  assert.match(repo, /\$oldAssignedAdminId === \$assignedAdminId/);
  assert.match(repo, /changed/);
  assert.match(repo, /if \(\(string\) \$oldStatus === \$newStatus\)/);
  assert.match(ctrl, /already assigned to this administrator/);
  assert.match(ctrl, /already in this status/);
});

test('Remaining page, media, and mail capabilities are wired conservatively', () => {
  const pageCtrl = readBackend('app/Controllers/CmsPageController.php');
  const pageService = readBackend('app/Services/CmsPageService.php');
  const routes = readBackend('app/Routes/api.php');
  const mediaCtrl = readBackend('app/Controllers/CmsMediaController.php');
  const mailCtrl = readBackend('app/Controllers/AdminEnquiryController.php');
  const mailRetryEntry = fs.readFileSync(path.join(BACKEND_DIR, 'public/api/v1/admin/enquiry-mail-retry.php'), 'utf8');
  const enquiriesJs = fs.readFileSync(path.join(PROJECT_ROOT, 'assets/js/admin/enquiries.js'), 'utf8');
  const pagesJs = fs.readFileSync(path.join(PROJECT_ROOT, 'assets/js/admin/pages.js'), 'utf8');

  assert.match(pageCtrl, /public function deletePage/);
  assert.match(pageService, /CORE_PUBLIC_SLUGS/);
  assert.match(pageService, /cannot be deleted/);
  assert.match(routes, /page-delete\.php/);
  assert.match(pagesJs, /data-act="delete"/);

  assert.match(mediaCtrl, /Preserve the old private binary/);
  assert.doesNotMatch(mediaCtrl, /Clean up old file safely/);

  assert.match(mailCtrl, /public function retryMail/);
  assert.match(routes, /enquiry-mail-retry\.php/);
  assert.match(routes, /enquiries\.retry_mail/);
  assert.match(mailRetryEntry, /index\.php/);
  assert.match(enquiriesJs, /enquiry-mail-retry\.php/);
});

test('Account logout UI uses accurate current-session wording', () => {
  const account = fs.readFileSync(path.join(PROJECT_ROOT, 'assets/js/admin/account.js'), 'utf8');
  assert.match(account, />Sign Out This Session</);
  assert.doesNotMatch(account, />Sign Out All Current Session State</);
});

test('Prompt 32 regressions: 14 migrations present, public enquiry & SMTP disabled, no admin dashboard HTML', () => {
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

  const envExample = readBackend('.env.example');
  assert.match(envExample, /^ENQUIRY_SUBMISSIONS_ENABLED=false\s*$/m);
  assert.match(envExample, /^MAIL_ENABLED=false\s*$/m);
  assert.match(envExample, /^PRIVACY_POLICY_VERSION=\s*$/m);

  assert.equal(fs.existsSync(path.join(PROJECT_ROOT, 'admin/dashboard.html')), true, 'Admin dashboard shell must connect to the existing API');
});
