# DGM Facility Services — Engineering Skills

These skills define project-specific engineering standards for the DGM Facility Services public website and its essential Core PHP 8.4 backend.

> **Architecture Update (21 December 2026):** The admin panel, authentication/RBAC layer, CMS builders, CMS preview publisher, and dynamic CMS media upload pipeline were retired per client decision. The project now runs as **17 static public HTML pages + 3 public PHP API endpoints** (`services.php`, `csrf-token.php`, `enquiries/create.php`). Historical references to admin/CMS/RBAC/uploads inside individual skill files below are retained for reference only and do **not** represent active features.

---

## 1. Current Verified Project Baseline

- **Business:** DGM Facility Services — Doorstep General Maintenance
- **Tagline:** Quality Work. Every Time.
- **Location:** Hasthinapuram, Chennai, Tamil Nadu, India
- **Email:** dgmfacilityservices@gmail.com
- **Website:** https://dgmfacilityservices.com
- **Stack:** HTML5, CSS3 (**Soft Card UI** per `02-ui-ux-design.md`, Google Fonts `Poppins`), vanilla JavaScript ES modules, Fetch API, Core PHP 8.4, MySQL/MariaDB (PDO), PHPMailer (`^7.5`), JSON APIs
- **Frontend framework:** None
- **Public pages:** 17 (16 indexable in `sitemap.xml` + `404.html`)
- **Build output (`dist/`):** Generated production output (absent until `php scripts/build.php` is run) — compiles 17 standalone HTML pages, 20 CSS files, static assets, runtime shared components (`header.html`, `footer.html`, `floating-actions.html`), and public API shim (`api/index.php`)
- **Services:** 9 approved services
- **Backend app classes:** 36 PHP classes (down from 94; zero admin/CMS runtime code)
- **Public API endpoints:** 3 (`GET /api/v1/services.php`, `GET /api/v1/csrf-token.php`, `POST /api/v1/enquiries/create.php`)
- **Migrations:** 14 frozen SQL migrations (`001`–`014`); no tables dropped

Current operational caveats:
- Public enquiry submissions remain intentionally disabled (`ENQUIRY_SUBMISSIONS_ENABLED=false`, `data-api-connected="false"`, `ENQUIRY_API_FEATURE_ENABLED = false`) pending production SMTP, `PRIVACY_POLICY_VERSION`, and Privacy Policy Section 06 approval.
- Production server must set `expose_php = Off` in `php.ini`.

---

## 2. Skills Index

| # | Skill | Use when |
| --- | --- | --- |
| 01 | [Project Governance](01-project-governance.md) | Planning changes, approvals, audits, phase gates |
| 02 | [UI/UX Design](02-ui-ux-design.md) | Designing public pages, components, forms, accessibility |
| 03 | [Animation & Interaction](03-animation-interaction.md) | Carousels, drawers, transitions, reduced motion |
| 04 | [Component Architecture](04-component-architecture.md) | Shared headers, footers, floating actions, build behavior |
| 05 | [Frontend Development](05-frontend-development.md) | HTML, CSS, vanilla JS, Fetch API work |
| 06 | [Backend Development](06-backend-development.md) | PHP enquiry/catalogue/CSRF controllers, services, config |
| 07 | [Database & API Engineering](07-database-api-engineering.md) | Schema, migrations, queries, public API contracts |
| 08 | [Security & Authentication](08-security-authentication.md) | Sessions (CSRF), rate limits, honeypot, headers, CSP |
| 09 | [SEO & Content](09-seo-content-development.md) | Metadata, JSON-LD + CSP hashes, sitemap, page copy |
| 10 | [Image Asset Optimization](10-image-asset-optimization.md) | Static WebP/JPG optimization, sizing, alt text |
| 11 | [Testing, Deployment & Maintenance](11-testing-deployment-maintenance.md) | Test runs, releases, monitoring, upkeep |

---

## 3. Related Documentation

- Root project overview: `../README.md`
- Backend architecture & DB cleanup recommendation: `../backend/README.md`
- Backend integration tests: `../backend/tests/integration/README.md`
- Integration-test pointer: `../tests/integration/README.md`
