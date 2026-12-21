# Skill 07 — Database & API Engineering

**Applies to:** `backend/database/`, retained repositories (`ConnectionFactory`, `EnquiryRepository`, `RateLimitRepository`, `ServiceRepository`), and the 3 public JSON API routes (`services.php`, `csrf-token.php`, `enquiries/create.php`).

> **Architecture Update (21 December 2026):** All `/api/v1/admin/*` and `/api/v1/media/serve.php` endpoints and `backend/database/seeds/` were removed. Migrations `001`–`014` remain frozen with no tables dropped; see `../backend/README.md` Section 7 for the database cleanup recommendation. References below to admin/CMS APIs or tables are historical only.

---

## 1. Database Baseline

- MySQL/MariaDB via PDO.
- **14 frozen migrations** (`001`–`014`).
- **18 tables**:
  - Operational: `schema_migrations`, `admin_users`, `services`, `enquiries`, `enquiry_status_history`, `notifications`, `activity_logs`, `rate_limits`
  - CMS: `cms_pages`, `cms_page_revisions`, `cms_sections`, `cms_navigation_menus`, `cms_navigation_items`, `cms_media`, `cms_settings`, `cms_design_tokens`, `cms_footer_columns`, `cms_footer_links`
- Seeds: `seed_admin.php`, `seed_cms.php`.
- Runner: `php backend/database/migrate.php`.

The schema is 18 tables; older eight-table descriptions are obsolete.

---

## 2. Migration Rules

- Migrations are forward-only and checksum-verified.
- Never edit an applied migration.
- Add a new numbered migration for every schema change.
- In the current project, migrations `001`–`014` are the complete existing set. Do not create migration `015` unless a separate, approved schema-change phase explicitly requires it.
- Run migrations only through the CLI runner.
- Do not wrap DDL in misleading transactions; MySQL/MariaDB implicitly commits.
- Review indexes, nullability, defaults, and foreign keys.
- Back up before destructive production changes.

---

## 3. Query Rules

- Prepared statements only.
- Bind values; never interpolate input.
- Select only needed columns.
- Use transactions for related writes.
- Avoid queries inside loops when a set-based query is practical.
- Use `FOR UPDATE` deliberately and only inside a transaction.
- Keep repository methods focused and named for intent.

---

## 4. Rate Limiting

- Implemented with the `rate_limits` table.
- Fixed-window counters.
- Scope identifiers are HMAC-hashed using `APP_KEY`.
- Concurrency handled with `INSERT IGNORE` and `SELECT ... FOR UPDATE`.
- Login and enquiry buckets are separate.
- Return 429 with a stable error code.

---

## 5. API Conventions

- Public base path: `/api/v1/`.
- The root `.htaccess` rewrites `/api/...` to `api/index.php`.
- The root shim requires `backend/public/api/index.php`, the API front controller.
- The 68 scripts under `backend/public/api/v1/` are compatibility entry points that delegate to the front controller.
- The router registers extensionless paths and `.php` aliases.
- JSON request and response bodies.
- Standard envelope:

      { "success": true, "data": {} }
      { "success": false, "error": { "code": "...", "message": "..." } }

- Use correct methods and status codes.
- Validate content type and required fields.
- Reject unknown or malformed input explicitly.
- Do not expose internal identifiers unnecessarily.
- Keep error messages stable and non-sensitive.

---

## 6. Route Protection

Every protected state-changing admin route requires:

- Authenticated session
- Authorization check
- CSRF validation
- Rate limiting where abuse is plausible
- Audit logging for sensitive mutations

`login`, `logout`, and `me` are the explicit auth exceptions.

Public enquiry submission requires validation, honeypot handling (`website_url`), deduplication, rate limiting, the feature gate, and the privacy-version check.

---

## 7. Transactions

Use transactions when:

- Creating an enquiry and its status history
- Creating revisions and updating pages
- Mutating multiple CMS records
- Any operation where partial success would corrupt state

Dispatch mail after commit.

---

## 8. Enquiries

- General Enquiry and Maintenance Contracts are distinct types.
- Service-specific enquiries resolve an active service by slug.
- Deduplication uses a keyed fingerprint and a time window.
- Enquiries are stored only when the server gate and privacy version are configured.
- Mail failure does not delete the enquiry.
- The current local configuration has the gate disabled.

---

## 9. CMS Data

- Pages have status (`draft`, `published`, `archived`) and revisions.
- Core public slugs cannot be renamed.
- Sections belong to pages and have ordering.
- Media records store MIME, size, dimensions, and stored filename.
- Settings and design tokens are key/value-like records.
- The CMS preview JSON snapshot includes all pages; standalone preview HTML is generated only for published pages that pass SEO validation.
- Preview snapshots are not the public database or the public site.

---

## 10. Adding an API Endpoint

1. Define the contract.
2. Add the route and middleware.
3. Validate input.
4. Implement service logic.
5. Add repository queries.
6. Use a transaction if needed.
7. Return the envelope and status code.
8. Add tests for success and failure.
9. Update documentation.

---

## 11. Review Checklist

- No string-interpolated SQL
- Correct transaction boundaries
- No N+1 patterns where avoidable
- Indexes support the query
- Errors do not leak data
- Auth/CSRF/rate limits present
- Migrations untouched
- Schema documentation matches the 18-table reality
- Root API shim and front-controller path are documented correctly
