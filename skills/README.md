# DGM Facility Services — Engineering Skills

These skills define how work is planned, designed, implemented, secured, tested, and deployed on the DGM Facility Services project. They are project-specific standards, not generic tutorials.

---

## 1. Verified Project Baseline

- **Business:** DGM Facility Services — Doorstep General Maintenance
- **Tagline:** Quality Work. Every Time.
- **Location:** Chennai, Tamil Nadu, India
- **Email:** dgmfacilityservices@gmail.com
- **Website:** https://dgmfacilityservices.com
- **Stack:** HTML5, CSS3, vanilla JavaScript ES modules, Fetch API, Core PHP 8.4, MySQL/MariaDB, PDO, PHP sessions, JSON APIs, optional PHPMailer
- **Frontend framework:** None
- **Public pages:** 20 (19 indexable + `404.html`)
- **Build inputs:** 40 HTML (20 root, 17 admin, 2 account, 1 auth)
- **Services:** 9 approved services
- **Enquiry types:** General Enquiry and Maintenance Contracts are separate
- **Migrations:** 14 frozen migrations (`001`–`014`)
- **Database tables:** 18
- **Markdown files:** 16

Current operational caveats:

- Production currently serves a Hostinger parking page.
- Enquiries are intentionally disabled end-to-end.
- SMTP is disabled in the example/local configuration.
- The CMS does not regenerate public static HTML.
- Rollback ZIP archives are private ignored backups; tests verify protection rules without requiring those binaries.
- Backend runtime behavior (MySQL, auth, CMS, SMTP) is source/test verified but not exercised in this audit.

---

## 2. Skills Index

| # | Skill | Use when |
|---|---|---|
| 01 | [Project Governance](01-project-governance.md) | Planning changes, approvals, audits, phase gates |
| 02 | [UI/UX Design](02-ui-ux-design.md) | Designing pages, components, forms, accessibility |
| 03 | [Animation & Interaction](03-animation-interaction.md) | Carousels, drawers, transitions, reduced motion |
| 04 | [Component Architecture](04-component-architecture.md) | Shared headers, footers, banners, build behavior |
| 05 | [Frontend Development](05-frontend-development.md) | HTML, CSS, vanilla JS, Fetch API work |
| 06 | [Backend Development](06-backend-development.md) | PHP controllers, services, repositories, config |
| 07 | [Database & API Engineering](07-database-api-engineering.md) | Schema, migrations, queries, API contracts |
| 08 | [Security & Authentication](08-security-authentication.md) | Auth, sessions, CSRF, RBAC, uploads, headers |
| 09 | [SEO & Content](09-seo-content-development.md) | Metadata, schema, sitemap, page copy |
| 10 | [Image Asset Optimization](10-image-asset-optimization.md) | Image sourcing, sizing, formats, alt text |
| 11 | [Testing, Deployment & Maintenance](11-testing-deployment-maintenance.md) | Test runs, releases, monitoring, upkeep |

---

## 3. How to Use These Skills

1. Read the governance skill before making changes.
2. Load the skill that matches the work.
3. Verify every factual claim against source.
4. Prefer the smallest change that satisfies the requirement.
5. Update documentation and tests with the change.
6. Do not link to files that do not exist.

---

## 4. Documentation Rules

- The `docs/` directory does not exist. Do not reference `docs/...`.
- Use the repository itself as the source of truth.
- Keep commands copy-pasteable.
- State whether a claim is verified, planned, or blocked.
- Update this index when a skill is added or renamed.

---

## 5. Related Documentation

- Root project overview: `../README.md`
- Backend architecture: `../backend/README.md`
- Backend integration tests: `../backend/tests/integration/README.md`
- Integration-test pointer: `../tests/integration/README.md`
