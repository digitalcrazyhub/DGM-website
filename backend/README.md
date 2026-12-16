# DGM Facility Services — Backend

Core PHP 8.4 backend for the DGM Facility Services website. It exposes JSON APIs for public enquiries and the admin/CMS, using PDO/MySQL, PHP sessions, and a layered architecture. There is no PHP framework.

---

## 1. Verification Status

- **Source/test verified:** 17 controllers, 20 services, 13 repositories, 9 middleware, 14 models, 68 v1 compatibility entry scripts plus the API front controller, and 176 PHP files passing `php -l`.
- **Runtime unverified in this audit:** MySQL migrations and queries, authentication/session/RBAC, CMS CRUD and preview, uploads, and SMTP. The environment has no local database, no `backend/vendor/`, and `openssl` is disabled.
- **Disabled by configuration:** `MAIL_ENABLED=false`, `ENQUIRY_SUBMISSIONS_ENABLED=false`, and an empty `PRIVACY_POLICY_VERSION` in the example/local configuration.
- **Known blocker:** the full Node suite cannot pass because `backend/tests/integration/schema-contract.test.mjs` expects two absent rollback ZIP archives.

---

## 2. Layout

| Path | Purpose |
|---|---|
| `backend/bootstrap/` | Autoloader and application container/bootstrap |
| `backend/app/Controllers/` | 17 HTTP controllers |
| `backend/app/Services/` | 20 business services |
| `backend/app/Repositories/` | 13 PDO repositories |
| `backend/app/Models/` | 14 domain models/DTOs |
| `backend/app/Middleware/` | 9 middleware components |
| `backend/app/Routes/` | Router and API route registration |
| `backend/app/Config/` | Environment-backed configuration objects |
| `backend/app/Utils/` | Request, response, validation, logging, sanitization |
| `backend/public/api/index.php` | API front controller |
| `backend/public/api/v1/` | 68 compatibility entry scripts |
| `backend/database/migrations/` | 14 frozen migrations |
| `backend/database/seeds/` | Admin and CMS seed scripts |
| `backend/database/migrate.php` | CLI migration runner |
| `backend/bin/cms-preview.php` | CLI CMS preview generator |
| `backend/storage/` | Logs, uploads, CMS preview output |
| `backend/tests/` | Backend tests and smoke scripts |

`backend/vendor/` is not committed. `backend/.env` is private. The project-root `api/index.php` is the public shim that forwards `/api/...` requests to this front controller.

---

## 3. Request Lifecycle

1. Apache rewrites `/api/...` to the root `api/index.php` shim.
2. The shim resolves and requires `backend/public/api/index.php`.
3. The front controller loads configuration, the autoloader, the database connection factory, and the router.
4. Global middleware runs security headers and origin checks.
5. Route-specific middleware runs authentication, authorization, CSRF, rate limiting, and the enquiry feature gate as applicable.
6. The controller validates HTTP input and delegates to a service.
7. The service applies business rules and transaction boundaries, using repositories for SQL.
8. A JSON response is returned with the standard envelope.

Sessions are started by the auth/session flow when needed; they are not global middleware.

Standard envelope:

    {
      "success": true,
      "data": {}
    }

    {
      "success": false,
      "error": {
        "code": "VALIDATION_ERROR",
        "message": "Human-readable message"
      }
    }

Do not leak stack traces, SQL, credentials, or internal paths in production responses.

---

## 4. Layer Responsibilities

- **Controllers:** parse request data, validate shape, call services, map outcomes to HTTP status codes. No SQL.
- **Services:** business rules, authorization decisions where appropriate, transactions, mail dispatch after commit.
- **Repositories:** prepared statements, schema access, row mapping. No HTTP concerns.
- **Middleware:** cross-cutting concerns such as auth, CSRF, rate limits, headers, origin checks, and the enquiry gate.
- **Config:** validated environment values with fail-closed defaults.
- **Utils:** request/response helpers, sanitizers, validators, password hashing, logging.

---

## 5. Routes and Domains

Route registration lives in `backend/app/Routes/api.php`.

Public API paths are exposed under `/api/v1/...`. The router registers both extensionless paths and `.php` aliases, for example:

- `/api/v1/csrf-token`
- `/api/v1/csrf-token.php`
- `/api/v1/enquiries/create`
- `/api/v1/enquiries/create.php`

The 68 scripts under `backend/public/api/v1/` are compatibility entry points that delegate to the front controller.

Main domains:

- Public enquiry submission
- Admin authentication and session identity
- Dashboard and activity
- Enquiries and status history
- Services
- CMS pages, sections, revisions, and previews
- CMS navigation, media, SEO, design tokens, footer, and settings
- Notifications
- Administrator management with CLI-only provisioning and no public creation endpoint

Every protected admin route must be authenticated and authorized. `login`, `logout`, and `me` are the explicit auth exceptions. Default-deny is the rule.

---

## 6. Authentication and Authorization

- Passwords use Argon2id with a bcrypt fallback and a 12–128 character policy.
- Login failures are generic to avoid account enumeration.
- Sessions regenerate on login and use strict mode, cookie-only IDs, HttpOnly, SameSite=Strict, and secure cookies on HTTPS/production.
- Idle timeout is 30 minutes.
- CSRF tokens are validated with `hash_equals`.
- RBAC checks are explicit per route. A missing permission check is a defect.
- Login and enquiry endpoints are rate-limited through MySQL-backed counters.
- Administrator provisioning is CLI-only.

---

## 7. Configuration

Configuration comes from `backend/.env`, created from `backend/.env.example`.

The template contains 37 keys with non-secret local defaults and empty secret fields. Key groups:

- Application: `APP_NAME`, `APP_ENV`, `APP_DEBUG`, `APP_TIMEZONE`, `APP_URL`, `APP_LOCAL_ORIGINS`, `APP_KEY`
- Database: `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USERNAME`, `DB_PASSWORD`, `DB_CHARSET`
- Mail: `MAIL_*`
- Session: `SESSION_*`
- Rate limits: `RATE_LIMIT_*`, `ENQUIRY_DUPLICATE_WINDOW`
- Enquiries: `ENQUIRY_SUBMISSIONS_ENABLED`, `PRIVACY_POLICY_VERSION`

Production requirements:

- `APP_DEBUG=false`
- A strong, non-empty `APP_KEY`
- A non-empty approved `PRIVACY_POLICY_VERSION` before enabling enquiries
- SMTP credentials only in the environment, never in source

`APP_KEY` is required for rate-limit scope HMACs and duplicate enquiry fingerprints.

---

## 8. Database

- 14 frozen migrations, applied in ascending order by `php backend/database/migrate.php`.
- `--status` reports applied migrations without changing data.
- Checksums are verified; do not edit applied migrations.
- 18 tables: 8 operational tables plus 10 CMS tables.
- Seeds are idempotent CLI scripts.
- Use transactions for multi-statement writes. DDL is not transaction-safe in MySQL/MariaDB; the runner does not wrap DDL in misleading transactions.

Schema changes require a new numbered migration and explicit approval.

---

## 9. Mail

`App\Services\SmtpMailerService` uses PHPMailer only:

- Authenticated SMTP with TLS or SSL
- Peer verification enabled
- Header-injection prevention
- Send after database commit
- Mail failure does not roll back a persisted enquiry
- Redacted debug output

PHPMailer v7.5.0 is pinned in `backend/composer.lock` but is not installed in the audited checkout. `openssl` must be enabled for Composer and SMTP TLS. `MAIL_ENABLED=false` in the example/local configuration.

---

## 10. CMS

The CMS API manages pages, sections, revisions, navigation, media, SEO, design tokens, footer content, and settings.

`CmsPublishingPreviewService`:

- Writes a private `cms-build-data.json` snapshot containing all pages.
- Generates standalone preview HTML only for pages with `status = published` that pass SEO validation.
- Skips draft/archived pages with a reason in the manifest.
- Writes `build-manifest.json` under `backend/storage/cms-preview/`.
- Does **not** rewrite the public root HTML or `dist/`.

Public static HTML regeneration is a separate concern. Do not tell editors that CMS saves automatically update the public site.

---

## 11. Uploads and Media

`CmsUploadService`:

- Accepts JPEG, PNG, and WebP
- Maximum 5 MB
- Verifies MIME with `finfo`
- Generates random stored filenames
- Strips metadata through `CmsImageSanitizer`
- Stores files under `backend/storage/uploads/`

`CmsMediaDeliveryController` serves only allowlisted MIME types and rejects path traversal.

Uploaded files are never committed.

---

## 12. Logging and Errors

- Structured logs under `backend/storage/logs/`.
- Secrets and sensitive values are redacted.
- Production responses use stable JSON error codes.
- Development may expose more detail only when `APP_DEBUG=true`.
- Do not log passwords, CSRF tokens, session identifiers, or full mail credentials.

---

## 13. CLI Operations

    php backend/database/migrate.php
    php backend/database/migrate.php --status
    php backend/database/seeds/seed_admin.php
    php backend/database/seeds/seed_cms.php
    php backend/bin/cms-preview.php

CLI scripts must refuse web execution. Do not expose them through the document root.

---

## 14. Testing

- PHP syntax: `php -l <file>` — 176 files under `backend/` and `tests/` currently pass.
- API bootstrap smoke: `node --test --test-concurrency=1 backend/tests/integration/api-bootstrap.test.mjs`
- Schema contract: `node --test --test-concurrency=1 backend/tests/integration/schema-contract.test.mjs`
- Full integration directory: `node --test --test-concurrency=1 backend/tests/integration/`

Known blocker: the schema-contract test expects two rollback ZIP archives that are absent and ignored by `.gitignore`. The suite is not currently reproducible as passing.

Some backend tests read `dist/contact.html`, `dist/privacy-policy.html`, and `dist/terms.html`. Build `dist/` before running backend tests alone.

Tests are mostly static and smoke-level. There is no live MySQL, SMTP, or browser coverage.

---

## 15. Operational Rules

- Never commit `.env`, `vendor/`, logs, uploads, preview output, or archives.
- Deploy the contents of `dist/` to the webroot and keep `backend/` outside it.
- Protect `backend/` through `.htaccess` if it is inside the project root.
- Do not add a public endpoint for administrator creation.
- Do not enable enquiries without the privacy version and mail path verified.
- Update this README when routes, tables, configuration keys, or CLI commands change.
