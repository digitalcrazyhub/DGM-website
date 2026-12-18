# Skill 11 — Testing, Deployment & Maintenance

**Applies to:** Test execution, release preparation, production deployment, monitoring, backups, and ongoing upkeep.

---

## 1. Test Suite Baseline

- **45 `*.test.mjs` files**
- **229 `test()` blocks**: 120 frontend, 109 backend
- **0 skipped or todo tests**
- **176 PHP files** under `backend/` and `tests/` pass `php -l`
- Mostly static source/content assertions
- Some tests invoke `php scripts/build.php` and write to `dist/` or `tests/frontend/tmp/`
- Several backend tests read `dist/contact.html`, `dist/privacy-policy.html`, and `dist/terms.html`
- No Playwright/Puppeteer, live MySQL, SMTP, or full HTTP-auth tests

### Generated and private artifacts

Rollback ZIP archives are private, ignored backup artifacts and are not required in a checkout. Tests verify their ignore and HTTP-denial policy instead of requiring binary backups. The Phase 6B isolated regression uses a temporary output directory and fingerprints any pre-existing project `dist/` before and after the run.

The generated `dist/` directory is ignored. Frontend tests rebuild it, so run the complete suite serialized and do not assume it is absent.

### Secondary prerequisite

Backend tests that read `dist/` require a built output. Run the builder first when testing backend files in isolation:

    php scripts/build.php

---

## 2. Running Tests

Run the full suite serialized:

    node --test --test-concurrency=1

Serialization avoids races between frontend tests that build `dist/` and backend tests that read it.

Individual files:

    node --test --test-concurrency=1 tests/frontend/homepage.test.mjs
    node --test --test-concurrency=1 backend/tests/integration/schema-contract.test.mjs

PHP syntax:

    php -l backend/app/Controllers/AuthController.php

Tests may rebuild `dist/` or create temporary artifacts under `tests/frontend/tmp/`.

---

## 3. Test Layers

| Layer | Current state | Needed |
|---|---|---|
| Static HTML/CSS/JS | Strong | Keep |
| PHP syntax | Strong | Keep |
| API bootstrap | Smoke only | Expand |
| Database | None live | Add isolated MySQL tests |
| Auth/CSRF/RBAC | Static | Add HTTP tests |
| Uploads | Static | Add real file tests |
| Mail | None | Add sandbox SMTP test |
| Browser/E2E | None | Add critical-path browser tests |
| Accessibility | Partial static | Add automated + manual checks |
| Performance | Weak | Add image/LCP budgets |

---

## 4. Deployment Preflight

- [ ] Production domain points to the correct hosting plan and document root
- [ ] Site returns the application, not a parking page
- [ ] `/assets/css/components.css` returns `text/css`
- [ ] All four stylesheets load and computed styles apply
- [ ] `.htaccess` is active
- [ ] HTTPS and non-WWW redirects work
- [ ] `APP_ENV=production`, `APP_DEBUG=false`
- [ ] `APP_KEY` is strong and unique
- [ ] Database credentials are least-privilege
- [ ] Migrations are applied and checksums match
- [ ] Admin user exists; no public creation endpoint
- [ ] SMTP is configured and tested
- [ ] Enquiry gate and privacy version are intentionally set
- [ ] CSP hashes match current inline scripts
- [ ] HSTS is enabled
- [ ] Sitemap and canonical URLs use the production host
- [ ] Backups are recent and restorable

---

## 5. Deployment Steps

1. Run `php scripts/build.php` and confirm 40 HTML pages and 24 stylesheets in `dist/`.
2. Back up the database and current release.
3. Upload the **contents of `dist/`** to `public_html/`.
4. Keep `backend/` outside `public_html/` as a private sibling.
5. Install Composer dependencies in `backend/` with `--no-dev` as appropriate. Never deploy `backend/vendor/` from a development checkout.
6. Create `backend/.env` on the server with production values. Never commit it.
7. Run migrations from the backend directory.
8. Verify writable `backend/storage/` paths.
9. Purge caches.
10. Run smoke checks.
11. Verify CSS, forms, admin login, and 404 behavior.
12. Monitor logs and error rates.

Do not deploy the project source root to `public_html/`. The source root is for development; `dist/` is the production webroot.

---

## 6. Post-Deploy Verification

- Homepage and all 19 indexable pages return 200
- CSS and JS return correct MIME types
- No console errors
- Enquiry form state matches the backend gate
- Admin login works; unauthorized API calls return 401/403
- CSRF rejection works
- Rate limiting works
- Uploads work and reject invalid files
- Mail sends or fails safely
- `404.html` is served for unknown paths
- Sitemap URLs resolve
- Security headers present

---

## 7. Rollback

- Keep the previous release available.
- Keep a database backup before migrations.
- Prefer forward fixes for schema changes; do not improvise destructive rollbacks.
- Restore code and configuration together.
- Verify CSS and auth immediately after rollback.
- Record the reason and follow-up.

---

## 8. Maintenance

### Daily / weekly

- Check error logs
- Check mail failures
- Check disk usage for logs/uploads
- Verify uptime

### Monthly

- Review admin activity logs
- Review dependencies and PHP version
- Test backups
- Check image/page performance
- Review enquiry conversion and failures

### Quarterly

- Rotate secrets where appropriate
- Review access and admin accounts
- Run accessibility and security checks
- Update documentation
- Reconcile schema and migrations

---

## 9. Monitoring

- Uptime and HTTP status
- CSS/JS MIME and 404 rates
- PHP fatal errors
- Database connection failures
- Mail delivery failures
- Rate-limit spikes
- Disk and log growth

---

## 10. Change Management

- One logical change per release where possible.
- Document the change, risk, verification, and rollback.
- Update tests and docs together.
- Never deploy directly from an unverified working tree.
- Do not enable enquiries as part of an unrelated release.

---

## 11. Definition of a Healthy Release

- Tests reproducible and passing, or blockers explicitly documented
- No debug mode
- No secrets exposed
- CSS and assets served correctly
- Enquiry behavior matches its configured state
- Backups current
- Monitoring active
- Documentation accurate
