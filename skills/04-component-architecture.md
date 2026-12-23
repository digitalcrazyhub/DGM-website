# Skill 04 — Component Architecture

**Applies to:** `components/`, root HTML pages, `scripts/build.php`, and shared headers/footers/banners/CTAs.

> **Architecture Update (21 December 2026):** CMS preview rendering and admin/account/auth shells were removed. `scripts/build.php` builds only the 17 root public HTML pages into `dist/`. References below to CMS preview or admin pages are historical only.  
> **Visual Redesign Note (23 December 2026):** Shared components follow the **Soft Card UI** specification in `skills/02-ui-ux-design.md` (`Poppins`, pill buttons, floating translucent pill header over homepage hero, solid bar elsewhere, `navy-950` footer, separate-row one-open accordion with circular arrow button, `--tray` card wrappers).

---

## 1. Current Verified State

This is the most misunderstood area of the project. Read it before editing shared markup.

- The 20 root HTML pages are already assembled.
- They contain a build banner but **no** `@include`, `@page`, or `{{placeholder}}` directives.
- `scripts/build.php` can expand directives when they exist, but there is nothing to expand in the current root pages.
- The builder collects 40 HTML inputs: 20 root, 17 admin, 2 account, and 1 auth page.
- The builder copies static assets, `api/`, `.htaccess`, `robots.txt`, `sitemap.xml`, and `favicon.ico` into `dist/`.
- Editing only a file in `components/` does **not** update the root HTML pages.
- The CMS preview service uses shared partial rendering for previews, but it does not rewrite public root HTML or `dist/`.

Therefore, `components/` and the root pages currently represent two parallel sources. Do not assume one updates the other.

---

## 2. Partial Inventory

| File | Intended role |
|---|---|
| `components/head-base.html` | Shared head base |
| `components/header.html` | Site header, navigation, mobile drawer |
| `components/footer.html` | Site footer |
| `components/breadcrumb.html` | Breadcrumb trail |
| `components/global-cta.html` | Shared CTA band |
| `components/inner-banner.html` | Inner page banner |
| `components/inner-banner-service.html` | Service page banner |

---

## 3. Source-of-Truth Rule

Before changing shared markup, decide explicitly:

**Option A — Root HTML is the source of truth**

- Edit every affected root page directly.
- Update the corresponding `components/` file only to keep it aligned for future use.
- Do not run the builder expecting components to propagate.

**Option B — Components become the source of truth again**

- Reintroduce directives into the root pages.
- Verify `scripts/build.php` expands them correctly.
- Build into `dist/`.
- Compare output against the current pages before replacing anything.

Do not mix the two approaches silently.

---

## 4. Adding a Shared Component

1. Define its semantic HTML and class names (`c-*`).
2. Add styles to `components.css` unless it is page-specific.
3. Add behavior to a focused ES module.
4. Add it to the relevant pages or partials.
5. Verify accessibility and responsive behavior.
6. Add or update tests.
7. Update this document if the component inventory changes.

---

## 5. Build Behavior

    php scripts/build.php

Options:

    php scripts/build.php --root=. --output=dist --json

- Clears and recreates the output directory.
- Collects 20 root + 17 admin + 2 account + 1 auth = 40 HTML inputs.
- Expands directives if present.
- Copies 24 CSS files.
- Copies `assets/css`, `assets/js`, `assets/fonts`, `assets/icons`, and `assets/images`.
- Copies `api/`, `.htaccess`, `robots.txt`, `sitemap.xml`, and `favicon.ico`.
- Strips the development-root block from the copied `.htaccess`.
- Refuses output inside `backend/` or protected source directories.
- Fails on unresolved directives or placeholders.
- Writes `dist/`, the deployable webroot.

`dist/` is generated and ignored. Never edit it by hand.

---

## 6. CMS Relationship

- CMS pages/sections are stored in MySQL.
- `CmsPublishingPreviewService` writes a private JSON snapshot containing all pages.
- Standalone preview HTML is generated only for published pages that pass SEO validation; draft/archived pages are skipped with reasons.
- Previews and manifests go to `backend/storage/cms-preview/`.
- Preview output is private and not the public site.
- Public HTML regeneration is a separate workflow and is not currently automatic.

---

## 7. Verification Checklist

- Search for directives before assuming a build will change output.
- Compare source and built output.
- Check all 20 public pages and the 40 built HTML outputs for header/footer consistency.
- Verify active navigation state.
- Verify mobile drawer markup and behavior.
- Verify CSP hashes if inline scripts changed.
- Confirm no page lost its canonical, JSON-LD, or single `<h1>`.
- Confirm `dist/api/index.php` and `dist/.htaccess` exist after a build.
- Do not commit `dist/`.

---

## 8. Reference Redesign Component Audit

The following component classes are existing contracts that may receive new visual CSS but must not change role or markup semantics without a separate implementation approval:

- Shared header/topbar/mobile drawer: preserve skip links, active navigation, dropdown behavior, CTA, and focus trapping.
- Shared footer: preserve all four desktop information groups and responsive ordering.
- Inner banners: preserve breadcrumbs, H1, imagery, and service/home context.
- CTA bands: preserve primary/secondary destinations and dark/light surface variants.
- Service grids and feature cards: preserve approved names and enquiry links.
- FAQ accordions: preserve `aria-expanded`, `aria-controls`, independent toggles, and hidden panels.
- Admin shell: preserve sidebar grouping, capability checks, breadcrumb/topbar content, tables, forms, modals, toasts, and media pickers.

The approved future visual direction is an editorial/asymmetrical public system and a quieter information-dense admin system. It must use existing markup and the existing 24-stylesheet structure. A redesign implementation must not create replacement component classes as a second architecture, add framework dependencies, or duplicate the public partial hierarchy.
