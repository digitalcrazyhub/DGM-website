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

The schema-contract test verifies that rollback archives are ignored by Git and denied by the root web-server rules; private backup binaries are not checkout prerequisites.

---

## 3. Commands

Run the API bootstrap smoke file:

    node --test --test-concurrency=1 backend/tests/integration/api-bootstrap.test.mjs

Run the schema contract file:

    node --test --test-concurrency=1 backend/tests/integration/schema-contract.test.mjs

Run the directory:

    node --test --test-concurrency=1 backend/tests/integration/

The directory command includes the schema-contract test and is runnable without private rollback archives.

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

## 6. Artifacts

These two integration tests do not invoke the static builder and do not require `dist/`.

The wider backend test suite reads built files such as `dist/contact.html`, `dist/privacy-policy.html`, and `dist/terms.html`. Frontend tests invoke `php scripts/build.php` and rebuild:

- `dist/`
- `tests/frontend/tmp/`

The ignore list also reserves `tests/integration/tmp/` and `backend/tests/tmp/`, but current tests do not write there. Do not commit generated artifacts.

---

## 7. Adding Tests

- Prefer behavior assertions over string matching.
- Use a temporary database or fixtures for persistence tests.
- Never require production credentials.
- Assert both success and failure paths.
- Add a regression test for every fixed defect.
- Keep tests deterministic and independent of execution order.
