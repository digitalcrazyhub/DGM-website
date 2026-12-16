# DGM Facility Services

**Doorstep General Maintenance**  
**Quality Work. Every Time.**

Official website: https://dgmfacilityservices.com  
Contact: dgmfacilityservices@gmail.com  
Location: Hasthinapuram, Chennai, Tamil Nadu, India

DGM Facility Services is a Chennai-based partnership providing residential and commercial property maintenance across nine approved service categories, including maintenance-contract discussions and general enquiries.

---

## 1. Current Status

Status verified on 15 December 2026.

### Status labels

- **Verified working** — observed in the audited environment.
- **Source/test verified** — implemented and supported by source or tests, but not exercised at runtime in this audit.
- **Disabled by configuration** — present but switched off.
- **Known defect** — reproducible failure.
- **Planned / approval-gated** — not implemented or not authorized.
- **Unresolved** — evidence is conflicting or incomplete; do not present as verified.

### Current state

- **Source/test verified:** 176 PHP files under `backend/` and `tests/` pass `php -l`; 20 root pages, 19 sitemap URLs, and 9 approved services are present.
- **Verified working in local runtime:** CSS rendering was reproduced with HTTP and browser checks. The four homepage stylesheets and page-specific stylesheets returned `text/css`, loaded with status 200, and applied computed styles with no horizontal overflow at 390px, 768px, or 1440px. Public and auth/admin shell pages also loaded their required stylesheets locally.
- **Disabled by configuration:** public enquiry submission is off on both sides (`ENQUIRY_API_FEATURE_ENABLED = false` in `assets/js/pages/contact.js` and `ENQUIRY_SUBMISSIONS_ENABLED=false` in the backend). The contact page explicitly says the form is not connected. `MAIL_ENABLED=false` and `PRIVACY_POLICY_VERSION` is empty in the example/local configuration.
- **Source/test verified, runtime unverified:** MySQL schema and migrations, authentication/session/RBAC, CSRF, CMS CRUD and preview, uploads, SMTP, and admin APIs. The audit environment has no local `dgm_facility_services` database, no `backend/vendor/`, and `openssl`/`gd` are disabled.
- **Known defect:** the production domain currently returns a Hostinger parking page for all paths, including CSS. This is a deployment/domain issue, not a CSS defect.
- **Known blocker:** the Node test suite cannot pass as written because `backend/tests/integration/schema-contract.test.mjs` expects two rollback ZIP archives that are absent and ignored by `.gitignore`.
- **Build state:** `dist/` is absent. No build was run during this read-only audit.

Do not describe the site as launched, the enquiry pipeline as live, or the test suite as passing until these conditions are resolved.

---

## 2. Technology Stack

| Layer | Technology |
|---|---|
| Frontend | HTML5, CSS3, vanilla JavaScript ES modules, Fetch API |
| Fonts | Nunito via Google Fonts |
| Backend | Core PHP 8.4, `declare(strict_types=1)` |
| Database | MySQL/MariaDB via PDO |
| Auth | PHP sessions, Argon2id/bcrypt, CSRF, RBAC |
| Mail | PHPMailer v7.5.0, pinned but optional; `backend/vendor/` is not committed |
| Web server | Apache with `.htaccess` |
| Tests | Node.js `node:test`, PHP smoke scripts |
| Frameworks | None |

---

## 3. Repository Map

| Path | Purpose |
|---|---|
| `*.html` | 20 public pages: 19 indexable pages plus `404.html` |
| `api/index.php`, `api/.htaccess` | Public API shim and API-specific Apache rules |
| `assets/css/root.css` | Design tokens and CSS custom properties |
| `assets/css/global.css` | Base/reset, typography, layout primitives |
| `assets/css/components.css` | Shared UI components |
| `assets/css/pages/` | 20 page-specific stylesheets |
| `assets/css/admin.css` | Admin shell and controls |
| `assets/js/main.js` | Global public bootstrap |
| `assets/js/modules/` | Shared public modules: accordion, carousel, motion, navigation |
| `assets/js/pages/` | Page modules for home, contact, and gallery only |
| `assets/js/admin/` | 18 admin modules; `shell.js` exports the shared `esc()` helper |
| `assets/js/components/` | Empty placeholder |
| `assets/images/` | Site imagery |
| `components/` | Seven shared HTML partials |
| `backend/` | PHP application, API, database, storage, tests |
| `backend/public/api/index.php` | API front controller |
| `backend/public/api/v1/` | 68 compatibility entry scripts |
| `admin/` | 17 admin HTML pages |
| `account/` | 2 account pages |
| `auth/` | 1 admin login page |
| `scripts/build.php` | Static site builder |
| `tests/frontend/` | 27 frontend Node test files |
| `backend/tests/` | 18 backend Node test files plus PHP smoke scripts |
| `.htaccess` | Security headers, redirects, CSP, protected directories |
| `sitemap.xml`, `robots.txt` | SEO discovery files |

`dist/` is generated output and is not present by default. `backend/vendor/` is not committed.

---

## 4. Services

The nine approved services are:

1. Electrical Services
2. Plumbing Services
3. AC Services
4. Deep Cleaning
5. Pest Control Services
6. Painting Services
7. Carpentry Services
8. Structural Repairs
9. Waterproofing Services

Maintenance Contracts and General Enquiry are separate enquiry types. Do not merge them.

---

## 5. Local Development

### Prerequisites

- PHP 8.4 with `pdo_mysql`, `mbstring`, `fileinfo`, `session`, and `openssl` for SMTP/Composer
- MySQL or MariaDB running
- Composer 2.x for backend dependencies
- Node.js 18.19+ for tests (required by `--test-concurrency`)
- Apache with `mod_rewrite` and `mod_headers` for `.htaccess` behavior

### Setup

1. Create `backend/.env` from `backend/.env.example`.
2. Set database credentials, `APP_URL`, `APP_KEY`, and a local `APP_ENV`.
3. Keep `APP_DEBUG=false` outside local development.
4. Install backend dependencies:

       composer install --working-dir=backend

5. Create the configured database, for example `dgm_facility_services`.
6. Run migrations:

       php backend/database/migrate.php

7. Seed the administrator and CMS baseline:

       php backend/database/seeds/seed_admin.php
       php backend/database/seeds/seed_cms.php

8. Serve the project through Apache at `http://localhost/dgm/`, or build and serve `dist/`.

The audited environment did not have the database, `backend/vendor/`, or the `openssl` extension available, so the backend setup above is the intended path, not a verified local run.

### Enabling enquiries locally

Enquiries require all of the following:

- A non-empty approved `PRIVACY_POLICY_VERSION`
- `ENQUIRY_SUBMISSIONS_ENABLED=true` in `backend/.env`
- `ENQUIRY_API_FEATURE_ENABLED = true` in `assets/js/pages/contact.js`
- A working database and mail configuration, or explicit acceptance that mail delivery is disabled

Never enable only one side of the gate. Never simulate a successful submission.

---

## 6. Build

`scripts/build.php` builds standalone HTML and copies static dependencies into `dist/`.

    php scripts/build.php

Options:

    php scripts/build.php --root=. --output=dist --json

Current behavior:

- Default output is `dist/`.
- The output directory is cleared and recreated.
- Builds 40 HTML inputs: 20 root pages, 17 admin pages, 2 account pages, and 1 auth page.
- Copies 24 CSS files.
- Copies `assets/css`, `assets/js`, `assets/fonts`, `assets/icons`, and `assets/images`.
- Copies `api/`, `.htaccess`, `robots.txt`, `sitemap.xml`, and `favicon.ico`.
- Strips the development-root block from the copied `.htaccess`.
- Refuses output inside `backend/` or protected source directories.
- Fails if unresolved `@include`, `@page`, `@if`, `@endif`, or `{{placeholder}}` directives remain.

Important:

- Root HTML pages are already assembled and contain no template directives.
- The builder can expand directives when present, but there is nothing to expand in the current root pages.
- Editing only `components/` does not update the root pages.
- `dist/` is the deployable webroot.
- Do not edit `dist/`; it is generated and ignored.

Before changing shared headers, footers, banners, or CTA bands, decide whether the root HTML or `components/` is the source of truth for that change.

---

## 7. Tests

There is no root `package.json`. Tests use Node's built-in runner.

Run the full suite serialized:

    node --test --test-concurrency=1

Serialize because some frontend tests build `dist/`, while several backend tests read `dist/contact.html`, `dist/privacy-policy.html`, and `dist/terms.html`.

Run individual files:

    node --test --test-concurrency=1 tests/frontend/homepage.test.mjs
    node --test --test-concurrency=1 backend/tests/integration/schema-contract.test.mjs

Current inventory:

- 45 `*.test.mjs` files
- 223 `test()` blocks: 120 frontend, 103 backend
- 0 skipped or todo tests

Important:

- Some tests invoke the PHP builder and write to `dist/` or `tests/frontend/tmp/`.
- Running backend tests alone requires a built `dist/`.
- The suite is blocked by missing rollback ZIP archives in `backend/tests/integration/schema-contract.test.mjs`.
- Run PHP syntax checks with:

      php -l path/to/file.php

Do not claim a passing suite until the blocker is resolved and the run is reproduced.

---

## 8. Configuration and Security

- `backend/.env` is private and must never be committed.
- `backend/.env.example` contains 37 keys with non-secret local defaults and empty secret fields; it must never contain real credentials.
- `APP_KEY` must be a strong random value; it is used for rate-limit and duplicate-fingerprint HMACs.
- `APP_DEBUG` must be `false` in production.
- `.htaccess` provides HTTPS/non-WWW redirects, CSP, HSTS when enabled, and denial of private directories.
- Inline scripts are hash-pinned in the CSP. Any inline script change requires updating the CSP hash.
- Authentication uses Argon2id with a bcrypt fallback, session regeneration, strict HttpOnly SameSite=Strict cookies, CSRF tokens, RBAC, and database-backed rate limits.
- Uploads accept JPEG, PNG, and WebP only, up to 5 MB, with MIME verification and metadata stripping.
- SMTP uses authenticated TLS/SSL with peer verification. PHPMailer must be installed through Composer.
- The administrator account is provisioned through a CLI script, not a public endpoint.

---

## 9. Deployment Checklist

1. Run `php scripts/build.php` and confirm 40 HTML pages and 24 stylesheets in `dist/`.
2. Upload the **contents of `dist/`** to `public_html/`.
3. Place `backend/` outside `public_html/` as a private sibling and create `backend/.env` there. Never commit `.env`.
4. Confirm the server returns the site, not a parking page.
5. Confirm `/assets/css/components.css` returns `text/css`.
6. Verify all four stylesheets and computed styles on the homepage.
7. Set `APP_ENV=production`, `APP_DEBUG=false`, and the production `APP_URL`.
8. Set `DGM_PRODUCTION_HTTPS` so HSTS is emitted.
9. Confirm HTTPS and non-WWW redirects.
10. Confirm `.htaccess` is active and private paths return 403/404.
11. Run migrations and verify the schema.
12. Configure SMTP and enable enquiries only after the privacy version is approved.
13. Run the documented test and smoke checks.
14. Purge server/CDN/browser caches.
15. Recheck the sitemap, canonical URLs, and 404 behavior.

---

## 10. Documentation Map

- `backend/README.md` — backend architecture and operations
- `backend/tests/integration/README.md` — integration-test contract
- `tests/integration/README.md` — integration-test pointer
- `skills/README.md` — engineering skills index
- `skills/01-project-governance.md` through `skills/11-testing-deployment-maintenance.md` — project standards

There is no `docs/` directory. Do not link to `docs/...` files.

---

## 11. Change Policy

- Treat production deployment, enquiry activation, database changes, and shared markup changes as approval-gated work.
- Verify claims against source before updating documentation.
- Do not commit secrets, generated `dist/`, vendor code, runtime logs, uploads, or rollback archives.
- Keep documentation links limited to files that actually exist.
#   D G M - w e b s i t e  
 