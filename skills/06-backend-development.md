# Skill 06 — Backend Development (Core PHP 8.4)

> **Current layout (21 December 2026 — public-website-only backend):** 36 PHP classes live in `backend/app/{Config,Controllers,Middleware,Models,Repositories,Routes,Services,Utils}/`; bootstrap code is in `backend/bootstrap/`; HTTP entrypoints are in `backend/public/api/` (`csrf-token.php`, `services.php`, `enquiries/create.php`). `backend/bin/` and all admin/CMS/upload classes were removed per client decision. The project-root `api/index.php` is the forwarding shim included in `dist/`. Keep `backend/` outside the Apache document root. References below to admin/CMS/RBAC/uploads are historical only.

> **Applies to:** Existing PHP API, authentication, database, mail, CMS preview, CLI, and Apache boundary code. Follow this skill with [the backend architecture](../backend/README.md), [database and API rules](07-database-api-engineering.md), [security rules](08-security-authentication.md), and [the root project overview](../README.md).

## 1. Purpose and scope

Maintain the existing Core PHP application and its JSON API without adding a PHP framework or mixing PHP into the standalone HTML pages. Inspect the current classes and routes before changing them; do not scaffold older `core/`, `controllers/`, `repositories/`, or `config/env.php` layouts from historical plans.

## 2. Mandatory rules

1. Start every PHP source file with `<?php declare(strict_types=1);`; use explicit parameter and return types, prepared PDO statements, and the existing PSR-4 autoloader.
2. Keep HTTP code in `backend/public/api/` and the application private in `backend/app/`. The root `api/index.php` only forwards requests to the backend router.
3. Keep real settings in the ignored `backend/.env`. Keep `backend/.env.example` free of credentials. Never echo environment values, passwords, hashes, session identifiers, CSRF tokens, SQL, or stack traces to clients or logs.
4. Preserve existing session, CSRF, RBAC, validation, rate-limiting, and JSON response behavior. Deny access by default and use the current capability checks.
5. Preserve the existing database contract. Migrations `001`–`014` are the full schema history; do not modify them, add migration 015, or run the migration command during static work.
6. Keep enquiry and SMTP feature gates disabled unless a separate task authorizes enabling them. SMTP uses Composer PHPMailer; do not replace it with PHP `mail()` or hand-written SMTP.
7. CMS generation is private preview-only. Use `php backend/bin/cms-preview.php` after database configuration. Snapshot and rendered preview files must stay under `backend/storage/cms-preview/`; never overwrite `dist/` or publish live pages.
8. Keep build tooling independent of the backend database. `php scripts/build.php` assembles static pages only. Do not add Node packages or frameworks to the frontend for PHP API work.
9. Report environment boundaries accurately. Static PHP checks do not establish Apache routing, MySQL behavior, SMTP delivery, or authenticated end-to-end behavior.

## 3. Verification

- Run `php -l <file>` on changed PHP files.
- Run `php backend/tests/cms-rendering.php` for the database-free CMS rendering checks.
- Run `node --test --test-concurrency=1` for the optional project test suite when Node is available; it has no npm dependencies.
- Run API, session, CSRF, database, media, and SMTP checks only on a configured PHP/Apache/MySQL host. Live verification was not part of the framework-removal migration.
- Composer dependencies belong in private `backend/vendor/`. The project uses PHP 8.4 and `phpmailer/phpmailer` `^7.5`; confirm the PHP OpenSSL extension is enabled for Composer TLS and SMTP TLS.

## 4. Related skills

- [`05-frontend-development.md`](./05-frontend-development.md) — Static HTML, CSS, browser JavaScript, and API client behavior
- [`07-database-api-engineering.md`](./07-database-api-engineering.md) — Existing schema, PDO repositories, and API contracts
- [`08-security-authentication.md`](./08-security-authentication.md) — Sessions, CSRF, access control, and secret handling
- [`11-testing-deployment-maintenance.md`](./11-testing-deployment-maintenance.md) — Local host checks and private backend deployment
