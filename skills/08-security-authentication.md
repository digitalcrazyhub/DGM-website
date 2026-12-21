# Skill 08 — Security, Authentication & Hardening

**Applies to:** Public forms, the 3 public `/api/v1/*` routes, CSRF sessions, rate limits, honeypot, security headers, CSP, `.git`/dotfile blocking, secrets, and deployment.

> **Architecture Update (21 December 2026):** Admin authentication, RBAC, and CMS media uploads were removed per client decision. Active security controls focus on public CSRF sessions, HMAC rate limiting, honeypot, Origin checks, CSP SHA-256 hashes, `.htaccess` hardening, and `expose_php = Off` in production. References below to admin auth/RBAC/uploads are historical only.

---

## 1. Security Model

Defense in depth:

- Validate input at the edge.
- Authenticate and authorize every protected action.
- Use CSRF protection for state-changing requests.
- Rate-limit abuse-prone endpoints.
- Store secrets only in the environment.
- Fail closed when configuration is missing.
- Log failures without logging secrets.

---

## 2. Authentication

- Argon2id preferred; bcrypt fallback.
- Password policy: 12–128 characters.
- Generic login failure messages.
- Regenerate session IDs after login.
- Enforce idle timeout (30 minutes).
- Destroy sessions on logout.
- Administrator provisioning is CLI-only.
- Do not add a public registration endpoint.

---

## 3. Sessions

- HttpOnly cookies
- `SameSite=Strict`
- Secure cookies on HTTPS and in production
- Strict session mode and cookie-only session IDs
- No session identifiers in URLs
- No sensitive data in client storage

---

## 4. CSRF

- Validate tokens on all state-changing requests.
- Compare with `hash_equals`.
- Do not accept tokens from query strings.
- Expose a CSRF endpoint for the admin frontend: `/api/v1/csrf-token` and `/api/v1/csrf-token.php`.
- Reject missing or mismatched tokens with 403.

---

## 5. Authorization

- Default deny.
- Check permissions per route, not only in the UI.
- Admin HTML pages are not the security boundary; the API is.
- Return 403 without leaking resource existence.
- Audit sensitive mutations.
- `login`, `logout`, and `me` are the explicit auth exceptions.

---

## 6. Input and Output

- Validate type, length, format, and allowed values.
- Normalize email addresses.
- Reject malformed JSON.
- Escape output in HTML contexts.
- Do not build SQL with input.
- Do not trust `Origin`/`Referer` alone.

---

## 7. Uploads

- JPEG, PNG, WebP only.
- Maximum 5 MB.
- Verify MIME with `finfo`.
- Sanitize image metadata.
- Generate random stored filenames.
- Store outside the public document root.
- Serve through a controller with an allowlist and traversal protection.
- Never trust the client-provided filename or MIME type.

---

## 8. Headers and CSP

- `Content-Security-Policy`
- `X-Frame-Options: DENY`
- `X-Content-Type-Options: nosniff`
- Referrer policy
- Permissions policy
- HSTS when `DGM_PRODUCTION_HTTPS` is set

The CSP is hash-pinned for inline `<script>` blocks. Any inline script change requires updating the CSP hash. Prefer external modules.

---

## 9. Rate Limiting

- Login and enquiry endpoints are rate-limited.
- Counters are database-backed and HMAC-scoped with `APP_KEY`.
- Return 429 with a stable code.
- Do not rely on client-side throttling.

---

## 10. Secrets

- `backend/.env` only.
- Never commit credentials, SMTP passwords, or `APP_KEY`.
- `backend/.env.example` contains 37 keys with non-secret local defaults and empty secret fields. It must never contain real credentials.
- Current example defaults include `APP_ENV=local`, `APP_DEBUG=true`, `DB_NAME=dgm_facility_services`, `SESSION_SAMESITE=Strict`, `MAIL_ENABLED=false`, and `ENQUIRY_SUBMISSIONS_ENABLED=false`.
- Empty secret fields include `APP_KEY`, `DB_PASSWORD`, `MAIL_PASSWORD`, and `PRIVACY_POLICY_VERSION`.
- Rotate secrets after exposure.
- Do not print secrets in logs or error pages.

---

## 11. Mail Security

- Authenticated TLS/SSL SMTP only.
- Verify peer certificates.
- Strip CRLF from headers.
- Send after commit.
- Treat mail failure as a delivery failure, not a reason to lose the enquiry.
- PHPMailer must be installed via Composer; `openssl` must be enabled.
- `MAIL_ENABLED=false` disables mail in the example/local configuration.

---

## 12. Logging

- Log authentication failures, authorization failures, rate-limit blocks, upload rejects, and mail failures.
- Redact passwords, tokens, session IDs, and credentials.
- Keep logs private.
- Do not log full request bodies containing personal data.

---

## 13. Deployment Checklist

- `APP_DEBUG=false`
- HTTPS enforced
- Non-WWW redirect
- HSTS enabled
- Private directories denied
- `.env` outside version control
- `backend/` outside the public webroot
- Database least-privilege credentials
- SMTP credentials configured
- Enquiries enabled only after privacy version approval
- CSP hashes verified
- Backups tested

---

## 14. Incident Response

1. Contain: disable the affected feature or credential.
2. Rotate secrets and sessions.
3. Preserve logs.
4. Identify scope.
5. Patch the root cause.
6. Verify.
7. Document the incident and follow-up actions.

---

## 15. Review Checklist

- Auth and RBAC on every protected admin route
- CSRF on every mutation
- Prepared statements
- Output escaped
- Upload allowlist and MIME checks
- No secrets in source
- Rate limits present
- Security headers present
- Error messages non-sensitive
- Session configuration correct
