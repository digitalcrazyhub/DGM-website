# Skill 09 — SEO & Valuable Content Development

> **Applies To:** All 17 public HTML pages (16 indexable + `404.html`), metadata, JSON-LD structured data (synced with `.htaccess` CSP SHA-256 hashes), internal linking, `sitemap.xml`, `robots.txt`, and all website copy. (CMS SEO editors were removed on 21 December 2026; manage metadata directly in root HTML and update CSP hashes.)
> **Project:** DGM Facility Services · Chennai Local SEO · 9 Individual Service Pages · Zero Fabricated Claims

---

## 1. Skill Purpose

Author genuinely useful, corporate-grade, Chennai-focused website copy and implement complete technical & on-page SEO across all **19 indexable public pages** (including all **9 approved individual service detail pages**) and the non-indexed `404.html` error page without filler text, keyword stuffing, or unverified claims.

---

## 2. When to Use This Skill

- Writing copy, headings, FAQs, `<title>`, `<meta name="description">`, canonicals, Open Graph/Twitter tags, or JSON-LD schema for any public page.
- Building or reviewing any of the **9 individual service detail pages** (`electrical-services.html`, `plumbing-services.html`, `ac-services.html`, `deep-cleaning.html`, `pest-control-services.html`, `painting-services.html`, `carpentry-services.html`, `structural-repairs.html`, `waterproofing-services.html`).
- Editing root `sitemap.xml` or `robots.txt` sources and auditing internal links or factual accuracy; the build copies them into `dist/`.

---

## 3. Required Reference Documentation

- [`../README.md`](../README.md) — Verified company, stack, service catalogue, and project status
- [`../sitemap.xml`](../sitemap.xml) — Existing indexable URL source
- [`../robots.txt`](../robots.txt) — Existing crawler rules
- [`../index.html`](../index.html) — Existing public homepage and organization metadata
- [`../services.html`](../services.html) — Existing approved service catalogue and linking structure

---

## 4. Mandatory Rules

1. **Valuable Content Only:** Every heading, paragraph, list, and FAQ must answer a real question for Chennai homeowners, apartment owners, RWAs, commercial property owners, or office/building managers, or help them enquire. Cut filler intros and repeated slogans.
2. **Strict Factual Integrity (Zero Fabrication):**
   - Publish only facts verified against the live HTML and root README: DGM Facility Services, Doorstep General Maintenance, *Quality Work. Every Time.*, the published Chennai address and email, and the nine approved services.
   - **Never invent** years of experience, technician counts, client counts, completed project numbers, awards, registration/GST numbers, partner names, reviews, star ratings, or response-time SLAs.
   - Hold *"Managed by Certified Professionals."* off live pages until credentials are verified (`CP-04`).
   - Omit phone numbers, WhatsApp links, and opening hours completely until confirmed (`CP-01`–`CP-03`).
3. **Unique SEO & Content Across All 9 Service Pages:** Each of the 9 service pages MUST have:
   - Unique `<title>` (`50–60 chars`), `<meta name="description">` (`145–155 chars`), self-referencing HTTPS `<link rel="canonical">`, and Open Graph / Twitter tags.
   - Single `<h1>` aligned to its Chennai target keyword, service-specific introduction, realistic Scope of Work, practical Chennai maintenance guidance, property/customer relevance, useful FAQs, and a pre-selected enquiry CTA (`?service=<exact-slug>`).
4. **Honest Schema.org JSON-LD Only:**
   - `HomeAndConstructionBusiness` (`LocalBusiness`) on Homepage & Contact page using verified Hasthinapuram address, email, and Chennai `areaServed` (append `telephone`/`openingHoursSpecification`/`logo` ONLY after confirmation; **never** add `aggregateRating` or fake reviews).
   - `Service` JSON-LD on each of the 9 service pages + Residential/Commercial/Contracts pages referencing `@id: https://dgmfacilityservices.com/#organization`.
   - `BreadcrumbList` JSON-LD on all 18 interior pages mirroring visible breadcrumb UI.
   - `FAQPage` JSON-LD **only** for FAQs visibly rendered on the same page.
5. **Strict Indexing Hygiene:**
   - Root `sitemap.xml` lists exactly **19 indexable URLs** (8 Main + 9 Service Detail + 2 Legal); the build copies it to `dist/`.
   - Root `404.html` carries `<meta name="robots" content="noindex, nofollow">`, is excluded from `sitemap.xml`, and should be served with real Apache HTTP `404 Not Found`.
   - Root `robots.txt` is copied to `dist/`; it disallows `/admin/`, `/api/`, `/backend/`, `/storage/`, and `/database/`, and declares `Sitemap: https://dgmfacilityservices.com/sitemap.xml`.
6. **Natural Chennai Local SEO:** Maintain identical NAP formatting across Footer, Contact page, Legal pages, and JSON-LD. Reference Chennai climate/property context naturally (e.g., summer cooling load for AC Services, coastal saline air for Structural Repairs, monsoon prep for Waterproofing Services)—never stuff lists of suburbs.

---

## 5. Step-by-Step Working Procedure

1. **Pull Page Blueprint:** Inspect the target public HTML and existing related pages before changing copy or structure.
2. **Draft Metadata & Schema First:** Write unique `<title>`, `<meta description>`, `<link rel="canonical">`, OG/Twitter meta tags, and validated JSON-LD matching existing page conventions.
3. **Write Structured, Actionable Copy:** Use concise 2–3 sentence paragraphs, concrete scope bullets, clear Indian English corporate terminology, and genuine FAQs—zero fluff.
4. **Wire Internal Links:** Add accurate breadcrumb links, approved related-service links, and conversion links to `contact.html?service=<slug>`.
5. **Run Factual & Technical SEO Audit:** Validate JSON-LD syntax, check single `<h1>` and sequential headings, verify exact 9 service names/slugs, verify `sitemap.xml` count (19) and `404.html` `noindex`, and cross-check every factual statement against live project files.

---

## 6. Quality Checklist

- [ ] Title (`50–60 chars`), meta description (`145–155 chars`), canonical URL, and OG/Twitter tags are unique and accurate.
- [ ] Exactly one `<h1>` per page with zero skipped heading levels.
- [ ] All 9 individual service pages have distinct, non-duplicated scope, maintenance insights, FAQs, and pre-selected enquiry links.
- [ ] JSON-LD parses cleanly with zero syntax errors and contains zero fabricated ratings, reviews, hours, or unconfirmed phone numbers.
- [ ] Internal links match the hub-and-spoke matrix with descriptive anchor text (zero `"Click here"` links, zero orphan pages).
- [ ] `sitemap.xml` lists exactly 19 indexable URLs; `404.html`, `/admin/`, and `/api/` are excluded and marked `noindex`.
- [ ] Zero prohibited claims, unconfirmed services, fake testimonials, or embargoed certification claims appear anywhere in copy or metadata.

---

## 7. Common Mistakes to Avoid

- Reusing generic template copy across the 9 service pages with only the service name swapped (creates thin/duplicate SEO content).
- Adding `FAQPage` JSON-LD whose answers differ from—or aren't visible in—the page's HTML accordion.
- Including `/404.html` or `/admin/` inside `sitemap.xml`, or forgetting `ErrorDocument 404 /404.html` so Apache returns soft-404 `200 OK`.
- Forgetting to link `index.html`, `services.html`, and `contact.html` consistently to all 9 approved service pages.

---

## 8. Approval or Completion Criteria

SEO and content work for any page is complete when metadata, JSON-LD, internal linking, and factual copy pass automated checks and manual review against the actual project files.

---

## 9. Related Skills

- [`./01-project-governance.md`](./01-project-governance.md) — Single Source of Truth factual guardrails
- [`./04-component-architecture.md`](./04-component-architecture.md) — Build-time standalone HTML delivery & breadcrumb/accordion components
- [`./10-image-asset-optimization.md`](./10-image-asset-optimization.md) — SEO-compliant descriptive `alt` text & OG share card specs
- [`./11-testing-deployment-maintenance.md`](./11-testing-deployment-maintenance.md) — Automated SEO/link validation & HTTP 404 header checks
