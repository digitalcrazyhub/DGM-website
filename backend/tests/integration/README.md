# Backend Integration Tests

This directory contains two backend integration/contract test files for the public-website-only PHP backend. They verify API bootstrap behavior without MySQL and schema/CSP/security contracts. They do not run a live database, SMTP, or browser.

## Files and Coverage

### `api-bootstrap.test.mjs` — 2 tests
- PHP API bootstrap dispatches a JSON 404 without opening MySQL.
- Router, the 3 retained public compatibility stubs (`csrf-token.php`, `services.php`, `enquiries/create.php`), Origin guard, disabled enquiry `503` gate, and `404` responses on removed admin/CMS/media routes behave cleanly without MySQL.

### `schema-contract.test.mjs` — 3 tests
- Backticked SQL identifiers in retained PHP persistence code exist in migrations `001`–`014`.
- Public CSP SHA-256 JSON-LD hashes match all 17 root and `dist/` public HTML pages (zero missing, zero stale), HSTS stays production-only, and `api.php` exposes only the 3 public endpoints without `AuthMiddleware`/`RoleMiddleware`.
- `.htaccess` and project hygiene block dotfiles/`.git`, internal directories, and archives, and scope caching safely.

## Commands

Run from the project root after building `dist/` (`php scripts/build.php`):

```powershell
node --test --test-concurrency=1 backend/tests/integration/api-bootstrap.test.mjs backend/tests/integration/schema-contract.test.mjs
```

## Database Safety

- Do not point tests at production or run destructive SQL.
- Migrations `001`–`014` remain frozen. See `backend/README.md` Section 7 for the read-only cleanup recommendation.
