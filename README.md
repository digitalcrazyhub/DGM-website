# DGM Facility Services

**Doorstep General Maintenance**  
**Quality Work. Every Time.**

Official website: https://dgmfacilityservices.com  
Contact: dgmfacilityservices@gmail.com  
Location: Hasthinapuram, Chennai, Tamil Nadu, India

DGM Facility Services is a Chennai-based partnership providing residential and commercial property maintenance across nine approved service categories.

---

## 1. Architecture Overview (Public Website + Essential PHP Backend)

Following the client decision to retire the admin panel and CMS, this repository ships **only** the public website and the essential Core PHP 8.4 backend required for approved service catalogue reads, CSRF-protected public enquiry submissions, and post-commit SMTP email notifications.

- **Public pages (17):** `index.html`, `about.html`, `services.html`, `gallery.html`, `contact.html`, `privacy-policy.html`, `terms.html`, `404.html`, and 9 service detail pages (`electrical-services.html`, `plumbing-services.html`, `ac-services.html`, `deep-cleaning.html`, `pest-control-services.html`, `painting-services.html`, `carpentry-services.html`, `structural-repairs.html`, `waterproofing-services.html`).
- **Build output (`dist/`):** Generated production output (gitignored and **intentionally absent** from the working project until `php scripts/build.php` is run). Running the build generates `17` standalone HTML pages, `20` stylesheets, `10` JS modules, static images (+ SVG sprite), `3` runtime component fragments (`components/{header,footer,floating-actions}.html`), public API shim (`api/{.htaccess,index.php}`), `.htaccess` (`@dev-root` stripped), `robots.txt`, `sitemap.xml`, and `favicon.ico`, with zero forbidden files (`backend/`, `.env`, `vendor/`, `admin/`, `account/`, `auth/`).
- **Admin panel / CMS / dynamic upload library:** Removed. All website content and images are managed directly in source files and compiled into `dist/` when `php scripts/build.php` is run.
- **Public enquiry form (`contact.html`):** Validation works client-side and server-side; live submissions remain **intentionally disabled** (`data-api-connected="false"`, `ENQUIRY_API_FEATURE_ENABLED = false`, `ENQUIRY_SUBMISSIONS_ENABLED=false`) until separate activation approval (Section 7).

---

## 2. Technology Stack

- **Frontend:** HTML5, CSS3 (design tokens in `assets/css/root.css`), vanilla ES6+ JavaScript modules, Fetch API (zero frontend frameworks or `package.json`).
- **Motion & Interaction:** Standard-level motion system (`assets/css/motion.css`, `assets/js/modules/motion.js` per `skills/03-animation-interaction.md`; `<html class="js-motion">`, `data-animate` / `data-reveal`, `grid-template-rows` accordion, lightbox fade+scale, `rAF` floating-action checks, live `prefers-reduced-motion`).
- **Fonts:** Google Fonts (`Poppins`, weights `400`–`700`, Soft Card UI design system per `skills/02-ui-ux-design.md`).
- **Icons:** Self-hosted Lucide SVG sprite (`assets/icons/lucide-sprite.svg`).
- **Media:** Static optimized WebP/JPG assets under `assets/images/` (17 original oversized `.png` source files remain preserved in the source project; exclude them from production upload).
- **Backend:** Core PHP 8.4, MySQL/MariaDB via PDO, PHPMailer (`v7.5.0` via Composer in `backend/vendor/`), zero PHP frameworks.
- **Build & Tests:** `php scripts/build.php` and Node.js built-in test runner (`node --test`).

---

## 3. Repository Map

```text
/
├── *.html                      17 public HTML pages (source of truth)
├── components/                 8 shared HTML files (3 runtime fragments + 5 build-time partials)
├── assets/
│   ├── css/                    root.css, global.css, components.css, pages/*.css (20 stylesheets)
│   ├── fonts/                  Placeholder (.gitkeep; Nunito loaded from Google Fonts)
│   ├── icons/                  lucide-sprite.svg
│   ├── images/                 304 media/icon files across 7 active folders (+ general/.gitkeep, incl. 17 preserved PNG source originals)
│   └── js/                     main.js, modules/*.js, pages/{home,gallery,contact}.js (10 JS files)
├── api/                        Public Apache rewrite shim -> ../backend/public/api/index.php
├── backend/                    Private PHP 8.4 backend (NEVER inside public_html/)
│   ├── app/                    36 PHP classes (Config, Controllers, Middleware, Models, Repositories, Routes, Services, Utils)
│   ├── bootstrap/              autoload.php, app.php
│   ├── database/               migrate.php + frozen migrations 001–014 (no tables dropped)
│   ├── public/api/             Front controller + 3 public v1 compatibility shims
│   ├── storage/                .htaccess, logs/, cache/ (private)
│   ├── tests/                  Backend contract, SMTP, DB, foundation, and integration tests
│   ├── .env.example            Environment template (copy to .env; never commit .env)
│   └── composer.json           phpmailer/phpmailer ^7.5 (locked at v7.5.0)
├── database/schema.sql         Standalone DDL snapshot mirroring backend/database/migrations/001–014
├── doc/reference_image/        Design reference image (not deployed)
├── scripts/build.php           Compiles root HTML + static assets + api shim into dist/
├── tests/
│   ├── fixtures/               Shared HTML/CSS test fixtures
│   ├── frontend/               23 frontend automated test files (Node.js built-in test runner)
│   ├── helpers/                Test build helper (build-project.mjs)
│   └── integration/            Pointer README for runtime integration tests
├── skills/                     Project engineering standards
├── .htaccess                   Apache hardening, CSP, 404 routing, dotfile/Git blocking, caching
├── robots.txt                  Crawler directives
├── sitemap.xml                 16 canonical indexable URLs (404.html excluded)
└── favicon.ico
```

---

## 4. Public API Endpoints Still in Use

| Method | Endpoint | Alias | Purpose |
| --- | --- | --- | --- |
| `GET` | `/api/v1/services.php` | `/api/v1/services` | Returns the 9 approved services from `services` table (graceful static fallback in `main.js`) |
| `GET` | `/api/v1/csrf-token.php` | `/api/v1/csrf-token` | Issues session-bound CSRF token (`HttpOnly`, `SameSite=Strict`, `Secure` on HTTPS) |
| `POST` | `/api/v1/enquiries/create.php` | `/api/v1/enquiries/create` | Public contact enquiry endpoint: Feature Gate (`503`) → Rate Limit (`429`) → CSRF (`403`) → Strict JSON (`400`/`413`/`415`) → Honeypot → Validation (`422`) → Deduplication (`409`) → DB transaction → Post-commit SMTP |

All `/api/v1/admin/*` and `/api/v1/media/serve.php` endpoints were removed and return HTTP `404`.

---

## 5. How to Update Website Content (No Admin Panel)

1. **Page copy / headings / FAQs / contact info:** Edit the relevant root `*.html` file directly (e.g., `about.html`, `contact.html`, `electrical-services.html`).
2. **Global header, footer, or floating action buttons:** Edit `components/header.html`, `components/footer.html`, or `components/floating-actions.html` once — all 17 public pages load them dynamically via `assets/js/modules/components.js`.
3. **Styles & tokens:** Edit `assets/css/root.css` (tokens), `global.css`, `components.css`, or `assets/css/pages/<page>.css`.
4. **Images:** Add optimized `.webp`/`.jpg` assets under `assets/images/...` and update the HTML `<picture>`/`<img>` tags. Keep filenames clean and descriptive.
5. **If JSON-LD `<script type="application/ld+json">` changes:** Recalculate and update the SHA-256 hash in both `Content-Security-Policy` lines in `.htaccess` (`backend/tests/integration/schema-contract.test.mjs` verifies zero missing or stale hashes).
6. **Build & test:** Run `php scripts/build.php` (to regenerate `/dist/`, which is absent by default) and the Node test suite before deploying the regenerated `dist/` contents.

---

## 6. Build & Tests

Verified baseline: **`51/51` PHP lint**, **`30` Node test files (`155/155` passed)**, `foundation-check.php`, and `smtp-check.php` (`28/28`).

```powershell
# Generate/regenerate standalone deployable dist/ (absent until built)
php scripts/build.php

# Run frontend tests (23 files, 108 tests)
$fe = Get-ChildItem tests/frontend -Filter *.test.mjs | Sort-Object Name | ForEach-Object { $_.FullName }
node --test --test-concurrency=1 $fe

# Run backend tests (5 files, 42 tests)
$be = Get-ChildItem backend/tests -Filter *.test.mjs | Sort-Object Name | ForEach-Object { $_.FullName }
node --test --test-concurrency=1 $be

# Run backend integration/contract tests (2 files, 5 tests — no MySQL required)
node --test --test-concurrency=1 backend/tests/integration/api-bootstrap.test.mjs backend/tests/integration/schema-contract.test.mjs

# Run isolated PHP foundation & SMTP checks (no real mail sent)
php backend/tests/foundation-check.php
php backend/tests/smtp-check.php
```

---

## 7. Hostinger Deployment Structure & Security Requirements

### Directory placement (verified against `api/index.php` and `backend/public/api/index.php`)

```text
/home/<HOSTINGER_USER>/domains/dgmfacilityservices.com/
├── public_html/                  <-- Contents of regenerated dist/ ONLY (exclude 17 unreferenced PNG originals)
│   ├── .htaccess
│   ├── *.html (17 pages)
│   ├── api/{.htaccess, index.php}
│   ├── assets/
│   ├── components/{header,footer,floating-actions}.html
│   ├── favicon.ico
│   ├── robots.txt
│   └── sitemap.xml
└── backend/                      <-- Private sibling OUTSIDE public_html/
    ├── .env                      <-- Created on server (chmod 600); never commit/upload dev .env
    ├── .htaccess                 <-- Defense-in-depth (Require all denied)
    ├── app/
    ├── bootstrap/
    ├── composer.json
    ├── composer.lock
    ├── database/
    ├── public/api/
    ├── storage/{cache/, logs/}   <-- Writable by PHP worker; exclude local dev logs
    └── vendor/                   <-- composer install --no-dev --optimize-autoloader
```

### Key deployment requirements

1. **Unreferenced original PNG exclusion:** The `17` preserved source `.png` files (`5` hero, `9` service, `3` gallery terrace) remain in the source project and are copied into `dist/assets/images/` whenever `php scripts/build.php` runs. **Exclude those 17 unreferenced `.png` files when uploading the regenerated `dist/` contents to production**; retain `assets/images/brand/DGM Logo.png` and all active `.webp`/`.jpg` variants.
2. **PHP 8.4 & `expose_php = Off`:** Select PHP `8.4.x` on Hostinger, set **`expose_php = Off`** in server `php.ini` (`PHP_INI_SYSTEM` — cannot be set via `.user.ini` or `ini_set()`), `display_errors = Off`, `log_errors = On`, and enable required extensions (`PDO`, `pdo_mysql`, `openssl`, `mbstring`, `json`, `ctype`, `filter`, `session`, `hash`, `fileinfo`, `curl`, `iconv`).
3. **Production `.env` & least-privilege DB:** Use placeholders in [backend/README.md](backend/README.md) Section 6 (`APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://dgmfacilityservices.com`, `SESSION_SECURE=true`, strong 64-char `APP_KEY`, `MAIL_ENABLED=false`, `ENQUIRY_SUBMISSIONS_ENABLED=false`, blank `PRIVACY_POLICY_VERSION`).
4. **Apache hardening:** Keep the generated `dist/.htaccess` intact (uploaded to `public_html/.htaccess`) — it blocks `.git`/dotfiles (except `/.well-known/`), internal directories, and archives/dumps/logs; enforces CSP (`41` active JSON-LD hashes); emits security headers **once** on HTML (while `SecurityHeadersMiddleware` emits them **once** on `/api/`); applies HTTPS/non-`www` `301` redirects and HSTS (`max-age=31536000`, no `includeSubDomains`) on `dgmfacilityservices.com`; and serves custom `/404.html` with genuine HTTP `404`. Confirm whether Hostinger terminates TLS behind a reverse proxy so `DGM_PRODUCTION_HTTPS` activates.
5. **Post-deployment verification & enquiry activation gate:** Run every check in [skills/11-testing-deployment-maintenance.md](skills/11-testing-deployment-maintenance.md) Section 7 (redirects, HSTS, header counts = `1`, `X-Powered-By` absent, APIs, private-file blocking, custom 404, SEO files). Keep public enquiries disabled until the separate approval steps (updated `privacy-policy.html`, approved `PRIVACY_POLICY_VERSION`, controlled internal SMTP test, synchronized `.env` + frontend flip, and smoke test) are completed.

---

## 8. Documentation Map

- Backend architecture, email flow, placeholder `.env`, PHP/DB grants, and DB cleanup recommendation: [backend/README.md](backend/README.md)
- Full Hostinger preflight, deployment steps, post-deploy verification, and enquiry activation gate: [skills/11-testing-deployment-maintenance.md](skills/11-testing-deployment-maintenance.md)
- Backend integration tests: [backend/tests/integration/README.md](backend/tests/integration/README.md)
- Integration pointer: [tests/integration/README.md](tests/integration/README.md)
- Engineering standards index: [skills/README.md](skills/README.md)
