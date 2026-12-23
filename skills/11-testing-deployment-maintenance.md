# Skill 11 — Testing, Deployment & Maintenance

**Applies to:** Test execution, release preparation, Hostinger production deployment (regenerated `dist/` → `public_html/` + private sibling `backend/`), monitoring, backups, and ongoing upkeep.

> **Architecture Update (21 December 2026):** The admin panel, authentication/RBAC layer, CMS builders, preview publisher, and dynamic CMS media upload pipeline were removed per client decision. The project consists strictly of **17 standalone public HTML pages + 3 public Core PHP 8.4 API endpoints** (`services.php`, `csrf-token.php`, `enquiries/create.php`).

---

## 1. Verified Test Suite Baseline

- **`30` `*.test.mjs` files (`155` passing tests, `0` skipped/todo):**
  - Frontend (`tests/frontend/*.test.mjs`): `23` files, `108` tests
  - Backend (`backend/tests/*.test.mjs`): `5` files, `42` tests
  - Backend integration/contract (`backend/tests/integration/*.test.mjs`): `2` files, `5` tests
- **`51` retained PHP files** pass `php -l` (`api/`, `scripts/`, `backend/app/`, `backend/bootstrap/`, `backend/public/`, `backend/database/`, `backend/tests/`).
- Isolated PHP checks: `backend/tests/foundation-check.php` and `backend/tests/smtp-check.php` (`28/28` checks, no real email sent).
- Browser/runtime verification uses headless Chrome over CDP against local Apache + PHP 8.4 + MySQL (`http://localhost/dgm/`, and `/dgm/dist/` only after running `php scripts/build.php`).

### Generated and private artifacts

- Rollback ZIP archives are private, ignored backup artifacts and are not required in a checkout. Tests verify ignore and HTTP-denial policies instead of requiring binary backups.
- `/dist/` is gitignored generated production output and is **intentionally absent** from the working project until `php scripts/build.php` is executed (including `17` preserved unreferenced source `.png` originals copied from `assets/images/` when built). Run frontend tests serialized because they rebuild `dist/`.

### Secondary prerequisite

Backend contract tests read `dist/*.html` and `dist/.htaccess`. Run `php scripts/build.php` to regenerate `dist/` before running backend tests in isolation:

```powershell
php scripts/build.php
```

---

## 2. Running Tests

Run each suite serialized to prevent Windows file-lock races on `dist/`:

```powershell
php scripts/build.php

$fe = Get-ChildItem tests/frontend -Filter *.test.mjs | Sort-Object Name | ForEach-Object { $_.FullName }
node --test --test-concurrency=1 $fe

$be = Get-ChildItem backend/tests -Filter *.test.mjs | Sort-Object Name | ForEach-Object { $_.FullName }
node --test --test-concurrency=1 $be

node --test --test-concurrency=1 backend/tests/integration/api-bootstrap.test.mjs backend/tests/integration/schema-contract.test.mjs

php backend/tests/foundation-check.php
php backend/tests/smtp-check.php
```

PHP syntax checks on retained files:

```powershell
php -l api/index.php
php -l backend/public/api/index.php
php -l scripts/build.php
php -l backend/app/Controllers/ServiceCatalogueController.php
php -l backend/app/Controllers/EnquiryController.php
php -l backend/app/Controllers/CsrfController.php
```

---

## 3. Test Layers

| Layer | Current state | Production note |
| --- | --- | --- |
| Static HTML/CSS/JS | Verified (`108/108`) | Covers all 17 public pages, components, SEO, JSON-LD, forms, gallery |
| PHP syntax | Verified (`51/51`) | Zero syntax errors across retained PHP |
| Backend contract & security | Verified (`42/42` + `5/5`) | CSP hashes, `.htaccess`, Origin guard, disabled gate, removed routes |
| Foundation & SMTP unit checks | Verified (`foundation-check` + `28/28`) | TLS/SSL, escaping, redaction, zero `mail()` fallback; no live mail sent |
| Live local API/DB (`services.php`, `csrf-token.php`) | Verified locally | Re-verify against Hostinger DB after upload |
| Live browser verification | Verified locally (Chrome CDP) | Re-verify against `https://dgmfacilityservices.com` after upload |
| Live enquiry POST & SMTP delivery | Intentionally gated off | Test only during separate approved activation window (Section 7) |

---

## 4. Hostinger Directory Structure

Keep `backend/` **outside** `public_html/` as its direct sibling (verified against `api/index.php` and `backend/public/api/index.php`):

```text
/home/<HOSTINGER_USER>/domains/dgmfacilityservices.com/
├── public_html/                  <-- Upload ONLY regenerated dist/ contents (exclude 17 unreferenced .png originals)
│   ├── .htaccess                 <-- @dev-root stripped; ErrorDocument 404 /404.html
│   ├── *.html (17 pages)
│   ├── api/{.htaccess, index.php}
│   ├── assets/                   <-- 20 CSS, 10 JS, icons, optimized WebP/JPG + DGM Logo.png
│   ├── components/{header,footer,floating-actions}.html
│   ├── favicon.ico
│   ├── robots.txt
│   └── sitemap.xml
└── backend/                      <-- Private sibling OUTSIDE public_html/
    ├── .env                      <-- Created on server (chmod 600); never upload dev .env
    ├── .htaccess                 <-- Defense-in-depth (Require all denied)
    ├── app/                      <-- 36 PHP classes
    ├── bootstrap/
    ├── composer.json
    ├── composer.lock
    ├── database/                 <-- migrate.php + frozen migrations 001–014
    ├── public/api/               <-- Front controller + 3 public v1 compatibility shims
    ├── storage/{cache/, logs/}   <-- Writable by PHP worker; do NOT upload local logs
    └── vendor/                   <-- Install via `composer install --no-dev --optimize-autoloader`
```

Never upload `.git/`, `tests/`, `scripts/`, `skills/`, `doc/`, local `backend/.env`, or local `backend/storage/logs/*.log`.

---

## 5. Deployment Preflight (Hostinger)

- [ ] `dgmfacilityservices.com` and `www.dgmfacilityservices.com` DNS point to Hostinger; document root is `.../domains/dgmfacilityservices.com/public_html`.
- [ ] Hostinger parking page (`default.php`) removed so `DirectoryIndex index.html` serves `index.html`.
- [ ] SSL/TLS certificate active for both apex and `www`.
- [ ] Apache `mod_rewrite`, `mod_headers`, `mod_setenvif`, `mod_deflate`, and `.htaccess` overrides (`AllowOverride All`) are enabled.
- [ ] Verify whether Hostinger terminates TLS at a reverse proxy (`HTTPS=on` vs `X-Forwarded-Proto: https`) so `DGM_PRODUCTION_HTTPS` triggers HSTS and `upgrade-insecure-requests`.
- [ ] `open_basedir` (if enabled) allows `public_html/api/index.php` to read sibling `../backend/`.
- [ ] PHP **8.4.x** selected with **`expose_php = Off`** (`PHP_INI_SYSTEM`), `display_errors = Off`, `log_errors = On`, and required extensions enabled (`PDO`, `pdo_mysql`, `openssl`, `mbstring`, `json`, `ctype`, `filter`, `session`, `hash`, `fileinfo`, `curl`, `iconv`).
- [ ] Production `backend/.env` created with placeholders replaced (see `backend/README.md` Section 6): `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://dgmfacilityservices.com`, `SESSION_SECURE=true`, strong 64-char `APP_KEY`, `MAIL_ENABLED=false`, `ENQUIRY_SUBMISSIONS_ENABLED=false`, blank `PRIVACY_POLICY_VERSION`.
- [ ] Least-privilege MySQL user created (`SELECT` on `services` and `schema_migrations`; `SELECT, INSERT, UPDATE` on `enquiries`, `enquiry_status_history`, `rate_limits`); `services` holds the 9 approved active rows.
- [ ] `backend/storage/logs/` and `backend/storage/cache/` are writable by the PHP worker.
- [ ] `dist/` generated via `php scripts/build.php` (`17` HTML, `20` CSS, `10` JS, `0` forbidden files).
- [ ] **Exclude the 17 unreferenced original `.png` files** from the production upload while keeping them preserved in the source project. Keep `assets/images/brand/DGM Logo.png` and all active `.webp`/`.jpg` assets.
- [ ] CSP SHA-256 hashes verified (`41` declared / `41` active / `0` missing / `0` stale).
- [ ] `robots.txt`, `sitemap.xml`, and `404.html` verified for production host.
- [ ] Current hosting files and database backed up.

---

## 6. Deployment Steps

1. Run `php scripts/build.php` to regenerate `dist/` and verify `17` HTML pages, `20` CSS files, `3` components, `api/index.php`, and zero forbidden files in `dist/`.
2. Back up any existing production files and database.
3. Upload the **contents of the regenerated `dist/`** to `public_html/`, **excluding the 17 unreferenced original `.png` source files** (keep those originals in the source project repository).
4. Upload/deploy `backend/` (`0.89 MB` excl. logs/`.env`) to `.../domains/dgmfacilityservices.com/backend/` outside `public_html/`.
5. Run `composer install --no-dev --optimize-autoloader` inside `backend/` (or deploy a matching PHP 8.4 `--no-dev` `vendor/`).
6. Create `backend/.env` on the server (`chmod 600`) using the placeholder template in `backend/README.md` Section 6. Do not copy local dev `.env` or local logs.
7. Confirm `backend/storage/logs/` and `backend/storage/cache/` permissions allow writes by PHP.
8. Verify database connectivity and presence of the 9 active rows in `services`. Do not drop the 13 unused admin/CMS tables or edit migrations `001`–`014`.
9. Purge Hostinger/CDN caches and run the Section 7 post-deployment checklist.

Do not deploy the development project root into `public_html/`.

---

## 7. Post-Deploy Verification Checklist

- [ ] **Redirects & HTTPS:** `http://dgmfacilityservices.com/`, `http://www.dgmfacilityservices.com/`, and `https://www.dgmfacilityservices.com/` all `301` → `https://dgmfacilityservices.com/`.
- [ ] **HSTS & CSP:** HTTPS HTML responses emit `Strict-Transport-Security: max-age=31536000` (without `includeSubDomains`) and `Content-Security-Policy` including `upgrade-insecure-requests` and all `41` JSON-LD hashes.
- [ ] **Security header counts (`= 1` each):** Check both `/` and `/api/v1/services.php` for `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy: geolocation=(), microphone=(), camera=()`, and `Content-Security-Policy`. Confirm **`X-Powered-By` is absent**.
- [ ] **Pages & assets:** All `17` public HTML pages return `200`, CSS returns `text/css`, JS returns `text/javascript`, `.webp` returns `image/webp`, header/footer/3 floating buttons render, zero console errors, Google Fonts and Contact Google Maps iframe load cleanly.
- [ ] **Public APIs:**
  - `GET /api/v1/services.php` (and `/api/v1/services`) → `200`, `9` approved services.
  - `GET /api/v1/csrf-token.php` → `200`, session cookie carries `Secure; HttpOnly; SameSite=Strict`.
  - `GET /api/v1/enquiries/create.php` → `405 METHOD_NOT_ALLOWED`.
  - `POST /api/v1/enquiries/create.php` (same-origin) → `503 ENQUIRY_SUBMISSIONS_DISABLED`.
  - `POST /api/v1/enquiries/create.php` (`Origin: https://evil.example`) → `403 ORIGIN_NOT_ALLOWED`.
- [ ] **Private-file & removed-route blocking (`403` or `404`):** `/.git/HEAD`, `/.git/config`, `/.htaccess`, `/.env`, `/backend/.env`, `/composer.json`, `/admin/`, `/auth/login.html`, `/account/profile.html`, `/api/v1/admin/me.php`, `/api/v1/media/serve.php`.
- [ ] **Custom 404:** `/missing-check` and `/nested/missing-check` return genuine HTTP `404` with branded DGM `404.html`, zero broken assets/components, and zero console errors.
- [ ] **SEO files:** `/robots.txt` and `/sitemap.xml` return `200` with production apex URLs (`404.html` excluded).

### Separate Approval Steps Before Enabling Public Enquiries

Keep enquiries **disabled** on initial launch. Activate only in a separate approved release:

1. Update `privacy-policy.html` (lines `153`, `187`, `297`, `328`, `337`, `392`, `444`) and choose an approved `PRIVACY_POLICY_VERSION`.
2. Configure production SMTP credentials (`tls`/587 or `ssl`/465, SPF/DKIM/DMARC verified), set `MAIL_ENABLED=true`, and verify one controlled test email to an internal DGM inbox.
3. Verify `enquiries`, `enquiry_status_history`, `rate_limits`, and `services` (9 rows) are healthy and backed up.
4. Synchronize activation: set `PRIVACY_POLICY_VERSION=<APPROVED_VERSION>` and `ENQUIRY_SUBMISSIONS_ENABLED=true` in server `backend/.env`; flip `data-api-connected="true"` in `contact.html` and `ENQUIRY_API_FEATURE_ENABLED = true` in `assets/js/pages/contact.js`; update matching test assertions, regenerate `dist/` via `php scripts/build.php`, and redeploy.
5. Run one controlled end-to-end test (`201` + reference code + DB write + internal email + `409` duplicate + `429` rate limit + silent honeypot trap).

---

## 8. Rollback

- Retain the previous `public_html/` release and database backup.
- Restore `public_html/` and `backend/.env` / code together.
- Do not perform destructive schema rollbacks; keep migrations `001`–`014` forward-only.
- Immediately verify CSS MIME types, `services.php`, security headers, and `404.html` after rollback.

---

## 9. Maintenance & Monitoring

- **Daily / weekly:** Check uptime, HTTP `4xx`/`5xx`, `backend/storage/logs/{app,security,mail,php-errors}.log`, disk usage, and rate-limit spikes (once enquiries are enabled).
- **Monthly:** Review PHP 8.4 patches and Composer dependencies (`phpmailer/phpmailer`), test backups, and review Core Web Vitals / asset sizes.
- **Quarterly:** Rotate `APP_KEY` / SMTP / DB credentials where appropriate, verify security headers/CSP hashes, and audit accessibility and SEO.
- **Optional future DB cleanup:** Retire the 13 unused admin/CMS tables only after a full backup and FK removal (see `backend/README.md` Section 7).

---

## 10. Change Management & Healthy Release Criteria

- One logical change per release; do not enable enquiries as part of an unrelated release.
- Update documentation and tests together, and never deploy directly from an unverified working tree.
- Healthy release: tests reproducible and passing (`155/155` Node, `51/51` PHP lint), `APP_DEBUG=false`, `expose_php=Off`, zero secrets exposed, `X-Powered-By` absent, enquiry behavior matches configured gate, backups current, and documentation accurate.
