# DGM Facility Services — Backend

Core PHP 8.4 backend for the DGM Facility Services **public website only**. The former admin panel, authentication/RBAC layer, CMS builders, preview publisher, and dynamic CMS media library have been removed per client decision. There is no PHP framework.

---

## 1. Remaining Responsibilities

1. **Approved service catalogue API (`GET /api/v1/services.php`):** Reads the 9 approved services from the `services` table via `ServiceRepository`.
2. **CSRF token issuance (`GET /api/v1/csrf-token.php`):** Generates session-bound tokens (`CsrfToken` + `SessionManager`) with `HttpOnly`, `SameSite=Strict`, strict mode, and `Secure` cookies on HTTPS.
3. **Public contact enquiry submission (`POST /api/v1/enquiries/create.php`):** Fail-closed feature gate (`503`), DB-backed HMAC rate limiting (`429`), constant-time CSRF verification (`403`), strict JSON body parsing (`400`/`413`/`415`), silent honeypot (`website_url`), server-side validation & sanitization (`422`), keyed HMAC deduplication (`409`), transactional PDO persistence (`enquiries` + initial `enquiry_status_history` row), and post-commit authenticated SMTP notification via PHPMailer.
4. **Security headers & origin checks:** `SecurityHeadersMiddleware` applies `nosniff`, `DENY`, `default-src 'none'; frame-ancestors 'none'`, `Referrer-Policy`, `Permissions-Policy`, `X-Robots-Tag: noindex, nofollow`, `no-store`, and strict Origin verification on state-changing requests.
5. **Private redacted logging:** Writes allowlisted logs (`app.log`, `security.log`, `mail.log`, `php-errors.log`) under `backend/storage/logs/` with secret redaction.
6. **Build helper:** `App\Services\SharedPartialRenderer` is used by `scripts/build.php` to assemble shared HTML partials cleanly with zero CMS dependencies.

---

## 2. Layout (36 Classes in `backend/app/`)

Package footprint (including `vendor/`, excluding `storage/logs/` and `.env`): **`0.89 MB`** (`0.36 MB` without `vendor/`). A standalone DDL snapshot mirroring migrations `001`–`014` also exists at project root `database/schema.sql`.

| Path | Count | Contents |
| --- | ---: | --- |
| `backend/app/Config/` | 6 | `AppConfig`, `DatabaseConfig`, `DomainCatalog`, `EnvLoader`, `MailConfig`, `SecurityConfig` |
| `backend/app/Controllers/` | 3 | `CsrfController`, `EnquiryController`, `ServiceCatalogueController` |
| `backend/app/Middleware/` | 7 | `CsrfMiddleware`, `EnquiryFeatureGateMiddleware`, `JsonBodyMiddleware`, `MethodMiddleware`, `MiddlewareInterface`, `RateLimitMiddleware`, `SecurityHeadersMiddleware` |
| `backend/app/Models/` | 1 | `Enquiry` |
| `backend/app/Repositories/` | 4 | `ConnectionFactory`, `EnquiryRepository`, `RateLimitRepository`, `ServiceRepository` |
| `backend/app/Routes/` | 2 | `Router`, `api.php` |
| `backend/app/Services/` | 5 | `DeduplicationService`, `EnquiryEmailTemplate`, `EnquirySubmissionService`, `SharedPartialRenderer`, `SmtpMailerService` |
| `backend/app/Utils/` | 8 | `CsrfToken`, `InternalErrorResponder`, `Logger`, `Request`, `Response`, `Sanitizer`, `SessionManager`, `Validator` |
| `backend/bootstrap/` | 2 | `autoload.php`, `app.php` |
| `backend/public/api/` | 2 + 3 | `index.php`, `.htaccess`, and `v1/{csrf-token.php,services.php,enquiries/create.php}` |
| `backend/database/` | 15 | `migrate.php` + frozen migrations `001`–`014` |
| `backend/storage/` | — | `.htaccess`, `logs/`, `cache/` |
| `backend/tests/` | — | Backend unit, contract, DB, SMTP, foundation, and integration tests |

### Hostinger Private Directory Placement

Place `backend/` outside `public_html/` as its direct sibling (resolved automatically by `api/index.php` and `backend/public/api/index.php` via `dirname(__DIR__, 2)`):

```text
/home/<HOSTINGER_USER>/domains/dgmfacilityservices.com/
├── public_html/    <-- Regenerated dist/ contents ONLY (exclude the 17 unreferenced .png source originals)
└── backend/        <-- Private sibling OUTSIDE public_html/ (create .env on server, chmod 600)
```

---

## 3. Public API Endpoints

| Method | Path (`.php` and extensionless) | Middleware Order |
| --- | --- | --- |
| `GET` | `/api/v1/services.php` (`/api/v1/services`) | `MethodMiddleware(['GET'])` |
| `GET` | `/api/v1/csrf-token.php` (`/api/v1/csrf-token`) | `MethodMiddleware(['GET'])` |
| `POST` | `/api/v1/enquiries/create.php` (`/api/v1/enquiries/create`) | `MethodMiddleware(['POST'])` → `EnquiryFeatureGateMiddleware` → `RateLimitMiddleware` → `CsrfMiddleware` → `JsonBodyMiddleware` |

All admin, auth, CMS, and `/api/v1/media/serve.php` endpoints were removed and return JSON `404`.

---

## 4. Contact Form Email Workflow & Separate Activation Approval

1. Visitor submits `contact.html` (currently gated off: `data-api-connected="false"` and `ENQUIRY_API_FEATURE_ENABLED = false`).
2. When enabled, `contact.js` fetches `GET /api/v1/csrf-token.php` (`credentials: 'same-origin'`), then sends `POST /api/v1/enquiries/create.php` with JSON body and `X-CSRF-Token`.
3. `EnquiryFeatureGateMiddleware` rejects requests with `503 ENQUIRY_SUBMISSIONS_DISABLED` unless `ENQUIRY_SUBMISSIONS_ENABLED=true`.
4. `RateLimitMiddleware` enforces HMAC-keyed limits in `rate_limits` (`429` + `Retry-After`).
5. `CsrfMiddleware` validates the session token with `hash_equals()`.
6. `EnquiryController` silently returns `201` without inserting or logging content if honeypot `website_url` is non-empty.
7. `EnquirySubmissionService` runs `Validator::validatePublicEnquiry()`, checks `PRIVACY_POLICY_VERSION` is non-empty, acquires a MySQL advisory lock, checks `DeduplicationService` (10-minute keyed HMAC window → `409`), and inserts into `enquiries` + `enquiry_status_history` inside a PDO transaction.
8. **Strictly after DB commit**, `SmtpMailerService` sends the escaped HTML + plain-text notification built by `EnquiryEmailTemplate` via authenticated TLS/SSL PHPMailer SMTP (`phpmailer/phpmailer v7.5.0`, peer verification enabled, zero `mail()` fallback). Delivery failures never roll back the saved enquiry and are recorded safely in `enquiries.last_mail_error` and `mail.log`.

### Required approval steps before enabling live enquiries

Do **not** activate during initial static deployment. In a separate approved change:
1. Update `privacy-policy.html` (lines `153`, `187`, `297`, `328`, `337`, `392`, `444`) and confirm an approved `PRIVACY_POLICY_VERSION`.
2. Verify SPF/DKIM/DMARC records and outbound SMTP port (`587`/`465`), set `MAIL_ENABLED=true`, and send a controlled test email to an internal DGM inbox.
3. Confirm `services` (9 active rows), `enquiries`, `enquiry_status_history`, and `rate_limits` are healthy and backed up.
4. Set `PRIVACY_POLICY_VERSION=<APPROVED_VERSION>` and `ENQUIRY_SUBMISSIONS_ENABLED=true` in production `backend/.env`; flip `data-api-connected="true"` in `contact.html` and `ENQUIRY_API_FEATURE_ENABLED = true` in `assets/js/pages/contact.js`; update corresponding frontend tests, regenerate `dist/` (`php scripts/build.php`), and redeploy.
5. Run one controlled end-to-end smoke test (`201`, DB row, internal email, `409` duplicate, `429` rate limit, silent honeypot).

---

## 5. Asset Storage Workflow (Static Only)

Dynamic CMS uploads (`backend/storage/uploads/`, `CmsUploadService`, `CmsImageSanitizer`, `CmsMediaRepository`, `/api/v1/media/serve.php`) were removed because the public website uses **only** static assets under `assets/`.

To update images:
1. Place optimized `.webp`/`.jpg` assets under the relevant `assets/images/<section>/` folder.
2. Update `<picture>`/`<img>` tags in the HTML page(s).
3. Run `php scripts/build.php` to regenerate `dist/` and mirror `assets/` into it.
4. **Production upload note:** Keep the `17` unreferenced original `.png` files (`5` hero, `9` service, `3` gallery terrace) preserved in the source project, and exclude them when uploading the regenerated `dist/` contents to `public_html/`. Keep `assets/images/brand/DGM Logo.png` and all active `.webp`/`.jpg` assets.

---

## 6. Production PHP & Environment Configuration (Placeholders Only)

### PHP 8.4 requirements (Hostinger PHP Options)

- **Version:** PHP `8.4.x` (`backend/composer.json` requires `"php": "^8.4"`).
- **Mandatory `php.ini` directive:** **`expose_php = Off`** (`PHP_INI_SYSTEM` — cannot be set via `.user.ini` or `ini_set()`). Confirm `X-Powered-By` is absent on live `/api/` responses.
- **Runtime hardening:** `display_errors = Off`, `display_startup_errors = Off`, `log_errors = On`, `session.use_strict_mode = 1`, `session.use_only_cookies = 1`, `session.cookie_httponly = 1`, `session.cookie_samesite = Strict`, `date.timezone = Asia/Kolkata`.
- **Required extensions:** `PDO`, `pdo_mysql`, `openssl` (Composer + SMTP TLS/SSL), `mbstring`, `json`, `ctype`, `filter`, `session`, `hash`, `fileinfo`, `curl`, `iconv`.
- **Filesystem:** `backend/storage/logs/` and `backend/storage/cache/` writable by the PHP worker; `open_basedir` (if enabled) must allow `public_html/api/index.php` to read sibling `../backend/`.

### Production `backend/.env` template (all 35 keys from `backend/.env.example`)

Copy `backend/.env.example` to `backend/.env` on the server (`chmod 600`; never commit `.env` or reuse dev secrets):

```ini
APP_NAME="DGM Facility Services"
APP_ENV=production
APP_DEBUG=false
APP_TIMEZONE=Asia/Kolkata
APP_URL=https://dgmfacilityservices.com
APP_LOCAL_ORIGINS=

DB_HOST=<HOSTINGER_DB_HOST>
DB_PORT=3306
DB_NAME=<HOSTINGER_DB_NAME>
DB_USERNAME=<HOSTINGER_LEAST_PRIVILEGE_DB_USER>
DB_PASSWORD=<STRONG_DB_PASSWORD>
DB_CHARSET=utf8mb4

MAIL_ENABLED=false
MAIL_HOST=<SMTP_HOST>
MAIL_PORT=587
MAIL_ENCRYPTION=tls
MAIL_USERNAME=<SMTP_USERNAME>
MAIL_PASSWORD=<SMTP_APP_PASSWORD>
MAIL_FROM_ADDRESS=<VERIFIED_FROM_EMAIL>
MAIL_FROM_NAME="DGM Facility Services"
MAIL_TO_ADDRESS=<COMPANY_RECIPIENT_EMAIL>
MAIL_TO_NAME="DGM Facility Services"
MAIL_TIMEOUT=10

SESSION_COOKIE_NAME=dgm_sid
SESSION_LIFETIME=1800
SESSION_IDLE_TIMEOUT=1800
SESSION_SECURE=true
SESSION_HTTPONLY=true
SESSION_SAMESITE=Strict

APP_KEY=<64_CHAR_RANDOM_HEX_SECRET>
RATE_LIMIT_ENQUIRY_MAX=5
RATE_LIMIT_ENQUIRY_WINDOW=900
ENQUIRY_DUPLICATE_WINDOW=600

ENQUIRY_SUBMISSIONS_ENABLED=false
PRIVACY_POLICY_VERSION=
```

*(Authenticated TLS/587 or SSL/465 only; `MAIL_ENCRYPTION=none` fails closed. `APP_LOCAL_ORIGINS` is ignored outside `APP_ENV=local`.)*

---

## 7. Database Permissions, Dependencies & Cleanup Recommendation (No Tables Dropped)

All 14 migration files (`001`–`014`) remain frozen for history and auditability. **No tables were dropped and no migrations were executed.**

### Least-privilege runtime DB permissions

Grant the production application database user only the privileges needed by the retained backend:
- `SELECT` on `services` and `schema_migrations`
- `SELECT, INSERT, UPDATE` on `enquiries`, `enquiry_status_history`, and `rate_limits`
- No `DROP`, `ALTER`, `TRUNCATE`, `CREATE`, `DELETE`, or `GRANT` privileges for runtime traffic (use a separate admin DB user only during approved maintenance).

### Active tables required by the public backend (5)
- `schema_migrations` (001) — migration history.
- `services` (003) — `GET /api/v1/services.php` and FK lookup for enquiries (9 approved active rows).
- `enquiries` (004) — stores public enquiry submissions and SMTP status.
- `enquiry_status_history` (005) — receives initial `new` row on insert (`changed_by_admin_id = NULL`).
- `rate_limits` (008) — HMAC-keyed enquiry rate-limit counters.

### Unused admin/CMS-only tables (13 — retire later only with backup & FK handling)
- `cms_page_revisions` (014) — FKs → `cms_pages`, `admin_users`
- `cms_footer_links` (013) — FK → `cms_footer_columns`
- `cms_footer_columns` (013)
- `cms_navigation_items` (013) — FKs → `cms_navigation_menus`, self (`parent_id`), `cms_pages`
- `cms_navigation_menus` (013)
- `cms_sections` (012) — FK → `cms_pages`
- `cms_pages` (011) — FKs → `cms_media`, `admin_users`
- `cms_media` (010) — FK → `admin_users`
- `cms_design_tokens` (009) — FK → `admin_users`
- `cms_settings` (009) — FK → `admin_users`
- `activity_logs` (007) — FK → `admin_users`
- `notifications` (006) — FK → `admin_users`
- `admin_users` (002) — referenced by nullable FKs on `enquiries.assigned_admin_id` and `enquiry_status_history.changed_by_admin_id`.

Before dropping `admin_users` in a future approved maintenance window:
1. Take a full verified MySQL backup.
2. Drop CMS/admin child tables first in dependency order (`cms_page_revisions`, `cms_footer_links`, `cms_footer_columns`, `cms_navigation_items`, `cms_navigation_menus`, `cms_sections`, `cms_pages`, `cms_media`, `cms_design_tokens`, `cms_settings`, `activity_logs`, `notifications`).
3. Drop foreign key constraints on `enquiries.assigned_admin_id` and `enquiry_status_history.changed_by_admin_id` (and optionally those nullable columns via a new numbered migration if approved).
4. Only then drop `admin_users`.

---

## 8. Testing

- PHP syntax (`51` retained files): `php -l <file>`
- Backend tests (`5` files, `42` tests): `node --test --test-concurrency=1 backend/tests/*.test.mjs`
- Integration/contract tests (`2` files, `5` tests — no MySQL required): `node --test --test-concurrency=1 backend/tests/integration/api-bootstrap.test.mjs backend/tests/integration/schema-contract.test.mjs`
- Isolated PHP checks: `php backend/tests/foundation-check.php` and `php backend/tests/smtp-check.php` (`28/28`, no real mail sent)
- Generate `dist/` first (`php scripts/build.php`) — `/dist/` is intentionally absent from the working project until built — since contract tests read `dist/*.html` and `dist/.htaccess`.
