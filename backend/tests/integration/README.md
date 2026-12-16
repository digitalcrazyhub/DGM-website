# Backend Integration Tests

This directory contains two backend integration/contract test files. They verify API bootstrap behavior without MySQL and schema/security contracts. They do not run a live database, SMTP, or browser.

---

## 1. Prerequisites

- PHP 8.4 available as `php` or via `PHP_BINARY`
- Node.js 18.19+ (required by `--test-concurrency`)
- No live MySQL required for these tests
- Never point tests at production

---

## 2. Files and Coverage

### `api-bootstrap.test.mjs` — 2 tests

- PHP API bootstrap dispatches a JSON 404 without opening MySQL.
- Router, stubs, validation handling, and protected endpoints behave cleanly without MySQL.

### `schema-contract.test.mjs` — 5 tests

- CMS repositories use the actual migration 010–014 column and table names.
- Backticked SQL identifiers in PHP persistence code exist in migrations 001–014.
- CMS seed targets exactly the 20 shipped HTML pages and preserves existing CMS edits.
- Public CSP and production-only HSTS leave the API security middleware intact.
- `.htaccess` and project hygiene protect root archives, prune obsolete rules, and scope caching safely.

The last test currently asserts the presence of two rollback ZIP archives; see the blocker below.

---

## 3. Commands

Run the API bootstrap smoke file:

    node --test --test-concurrency=1 backend/tests/integration/api-bootstrap.test.mjs

Run the schema contract file:

    node --test --test-concurrency=1 backend/tests/integration/schema-contract.test.mjs

Run the directory:

    node --test --test-concurrency=1 backend/tests/integration/

The directory command includes the blocked schema-contract test, so it cannot pass until the ZIP issue is resolved.

PHP syntax checks:

    php -l backend/tests/integration/api-bootstrap-smoke.php

Some tests invoke PHP scripts directly. Keep the working directory at the project root.

---

## 4. What Is Not Covered

These are not full integration tests. They do not prove:

- Live MySQL behavior or migrations
- SMTP delivery
- Browser behavior
- End-to-end authentication or RBAC
- Upload handling
- CMS preview rendering

CMS rendering and wider backend contract tests live under `backend/tests/`, not this directory.

---

## 5. Database Safety

- Use a dedicated test database, never production.
- Do not run destructive SQL against shared environments.
- Migrations are forward-only and checksum-verified.
- Tests must not assume the presence of seeded production data.
- Clean up test artifacts after runs.

---

## 6. Known Blocker

`backend/tests/integration/schema-contract.test.mjs` currently asserts that these files exist:

- `DGM-flat-root-rollback-20261214.zip`
- `DGM-stack-removal-rollback-20261214.zip`

Both are absent. The repository `.gitignore` ignores `*.zip`, so a fresh checkout cannot satisfy the assertion. The suite therefore cannot pass as written.

Resolution requires an explicit decision:

1. Restore the archives to the expected location and document why they are required, or
2. Replace the assertion with a durable backup-policy check that does not depend on binary artifacts.

Do not claim a passing suite until this is resolved and reproduced.

---

## 7. Artifacts

These two integration tests do not invoke the static builder and do not require `dist/`.

The wider backend test suite reads built files such as `dist/contact.html`, `dist/privacy-policy.html`, and `dist/terms.html`. Frontend tests invoke `php scripts/build.php` and write:

- `dist/`
- `tests/frontend/tmp/`

The ignore list also reserves `tests/integration/tmp/` and `backend/tests/tmp/`, but current tests do not write there. Do not commit generated artifacts.

---

## 8. Adding Tests

- Prefer behavior assertions over string matching.
- Use a temporary database or fixtures for persistence tests.
- Never require production credentials.
- Assert both success and failure paths.
- Add a regression test for every fixed defect.
- Keep tests deterministic and independent of execution order.
