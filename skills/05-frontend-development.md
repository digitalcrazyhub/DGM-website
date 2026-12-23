# Skill 05 — Frontend Development

**Applies to:** Root HTML (17 public pages), `assets/css/`, `assets/js/`, and `components/`.

> **Architecture Update (21 December 2026):** `admin/`, `account/`, `auth/`, `assets/js/admin/`, and `assets/css/admin.css` were removed per client decision. References below to admin/account/auth shells are historical only.

---

## 1. Purpose

Build fast, accessible, framework-free pages using HTML5, modular CSS3, vanilla JavaScript ES modules, and the Fetch API.

---

## 2. Current Paths

| Path | Contents |
|---|---|
| Root `*.html` | 20 assembled public pages |
| `assets/css/root.css` | Tokens |
| `assets/css/global.css` | Base and layout |
| `assets/css/components.css` | Shared components |
| `assets/css/pages/` | 20 page-specific stylesheets |
| `assets/css/admin.css` | Admin UI |
| `assets/js/main.js` | Global public bootstrap: navigation, motion, accordions, anchor focus |
| `assets/js/modules/` | Shared public modules: `accordion.js`, `carousel.js`, `motion.js`, `navigation.js` |
| `assets/js/pages/` | Page modules for `home.js`, `contact.js`, and `gallery.js` only |
| `assets/js/admin/` | 18 admin modules; `shell.js` exports the shared `esc()` helper |
| `assets/js/components/` | Empty placeholder |
| `components/` | Seven partials |
| `admin/`, `account/`, `auth/` | Admin/account/auth shells; all `noindex` |
| `scripts/build.php` | Static builder |

There is no `assets/js/core/` directory.

---

## 3. HTML Rules

- Semantic landmarks and heading order.
- One `<h1>` per page.
- Unique, descriptive `<title>` and meta description.
- Canonical URL on every public page.
- JSON-LD where appropriate.
- `404.html` remains `noindex, nofollow`.
- Images include `width` and `height`.
- First meaningful hero image may be `eager`/`fetchpriority="high"`; others lazy-load.
- No inline event handlers (`onclick`, `onmouseover`, etc.).
- Inline `<script>` blocks are hash-pinned in the CSP; update the hash whenever one changes. Prefer external modules.

---

## 4. CSS Rules

- Use tokens from `root.css` (Soft Card UI: `Poppins`, rounded `--r-sm`/`--r-md`/`--r-lg`/`--r-pill` radii, `--tray` wrappers, `--accent`/`--deep`/`--highlight` roles) and `motion.css` (`--motion-fast`/`--motion-base`/`--motion-slow`, `--ease-out`, `--ease-in-out`, `data-animate`).
- Keep page CSS scoped to the page.
- Prefer classes over IDs.
- Avoid `!important` except for documented utility/state needs.
- Maintain mobile-first media queries.
- Do not remove focus outlines without a replacement.
- Respect `prefers-reduced-motion`.
- Keep selectors shallow and reusable.

---

## 5. JavaScript Rules

- Use ES modules with `type="module"`.
- Public shared behavior belongs in `assets/js/main.js` or `assets/js/modules/`.
- Page-specific behavior belongs in `assets/js/pages/` and only home, contact, and gallery currently have page modules.
- Admin behavior belongs in `assets/js/admin/`; import `esc()` from `assets/js/admin/shell.js` for rendered API data.
- Avoid global variables.
- Guard against missing DOM nodes.
- Use `textContent` or an `esc()` helper for untrusted data.
- Do not use `innerHTML` with unsanitized API or user data.
- Handle network failure, non-JSON responses, and non-2xx statuses.
- Do not assume a successful API response.

---

## 6. Fetch API Pattern

    const response = await fetch(url, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-Token': token
      },
      credentials: 'same-origin',
      body: JSON.stringify(payload)
    });

    const data = await response.json();

Check `response.ok`, `data.success`, and `data.error` explicitly.

---

## 7. Forms

- Client validation improves UX; server validation is authoritative.
- Show inline errors and a summary where useful.
- Keep consent unchecked.
- Honeypot fields must remain hidden.
- Do not store personal form data in browser storage.
- Do not fake success when the API is disabled.
- Current gate: `assets/js/pages/contact.js` exports `ENQUIRY_API_FEATURE_ENABLED = false`; the form has `data-api-connected="false"` and states it is not connected.

---

## 8. Admin Frontend

- Admin/account/auth pages are `noindex`.
- Authenticate through the API; do not hard-code identities.
- Use `esc()` from `assets/js/admin/shell.js` for rendered data.
- Handle 401/403 by returning to login.
- Do not expose CSRF tokens in URLs.
- Keep destructive actions confirmed and explicit.

---

## 9. Performance

- Optimize images before adding them.
- Avoid render-blocking third-party scripts.
- Keep CSS and JS page-specific.
- Use `loading="lazy"` and `decoding="async"` below the fold.
- Do not ship unused libraries.
- Test on a throttled connection.

---

## 10. Accessibility

- Keyboard-operable controls
- Visible focus
- Labels and error associations
- Sufficient contrast
- Reduced motion
- Screen-reader state for drawers, carousels, and modals
- Skip link

---

## 11. Testing

- No console errors
- Responsive at 320/768/1024/1440
- Keyboard-only pass
- Form validation and disabled state
- API failure handling
- PHP lint and Node tests where applicable
- Verify the page still works with the enquiry gate off

---

## 12. Reference Redesign Implementation Boundary

No redesign implementation has been approved. Before implementation begins, preserve these source contracts:

- Edit existing HTML and existing stylesheet/page architecture only.
- Do not create a second CSS framework or parallel component namespace.
- Preserve the 20 public HTML sources, 17 admin HTML sources, 2 account sources, 1 auth source, and 24 existing stylesheets.
- Preserve the existing markup hooks used by navigation, drawers, dropdowns, accordions, carousel, gallery filters, contact forms, and admin dynamic rendering.
- Use root design tokens rather than inventing brand colors or new typography families.
- Keep `assets/css/pages/` for public page-specific styling and `assets/css/admin.css` for admin/account/auth surfaces.
- Keep public image and component behavior source-of-truth rules unchanged.
- Preserve all API calls, form gates, session checks, CSRF tokens, modal focus behavior, and text escaping.
