# Skill 02 — UI/UX Design System Execution

> **Current source path:** shared design tokens live in `assets/css/root.css`; author public styles in `assets/css/` and inspect generated output in `dist/`.

> **Applies To:** CSS design tokens, page layouts, visual hierarchy, responsive design, Admin UI styling, and WCAG AA usability  
> **Project:** DGM Facility Services · *Quality Work. Every Time.* · Premium Corporate

---

## 1. Skill Purpose

Translate and enforce DGM Facility Services' approved **Premium Corporate** design system consistently across all 20 public pages and the internal Admin Dashboard—delivering calm visual authority, crisp conversion pathways, mobile-first responsiveness, and WCAG 2.1 Level AA accessibility.

---

## 2. When to Use This Skill

- Creating or updating `assets/css/root.css`, `global.css`, `components.css`, or page-specific CSS overrides.
- Designing or reviewing any public page layout (Homepage, Services, Residential, Commercial, Contracts, Contact, Gallery, Legal, 404) or Admin Dashboard view.
- Auditing visual hierarchy, contrast, spacing rhythm, or responsive reflow across desktop, tablet, and mobile viewports.

---

## 3. Required Reference Documentation

- [`../README.md`](../README.md) — Verified project baseline and repository map
- [`../assets/css/root.css`](../assets/css/root.css) — Source of truth for design tokens
- [`05-frontend-development.md`](05-frontend-development.md) — HTML, CSS, JavaScript, accessibility, and form rules
- [`03-animation-interaction.md`](03-animation-interaction.md) — Motion, drawer, carousel, modal, and reduced-motion rules

---

## 4. Mandatory Rules

1. **Premium Corporate Restraint:** Maintain a modern, minimal, structured corporate aesthetic—no flashy gradients, glowing neon effects, decorative clutter, or bubbly pill overuse.
2. **Brand Asset Priority & Token Exclusivity:** Reference colours, font sizes, spacing, radii, and shadows via CSS custom properties in `assets/css/root.css`. The verified base uses Nunito, not Plus Jakarta Sans or Inter. Never hardcode arbitrary values in page CSS.
3. **Strict Gold Contrast Rule:** Never place Gold (`#F2C34B`) text on White (`#FFFFFF`). Use Gold exclusively on Deep Navy (`#102D55`) surfaces or as non-text 2–3px accent rules.
4. **Balanced `3 × 3` Service Grid:** Lay out the 9 approved services on `index.html` and `services.html` as `1 col` (mobile) → `2 cols` (`>= 640px`) → **`3 × 3` grid** (`>= 1024px`) with equal-height cards and zero orphan cards.
5. **Mobile-First Breakpoints:** Author base CSS for `320px–639px` first and layer `min-width` enhancements at `640px`, `768px`, `1024px`, and `1280px`. Zero horizontal scroll at `360px` and `390px`.
6. **Typography & Measure Discipline:** Use the Nunito typography tokens and existing fluid heading/body scales, exactly one `<h1>` per page, and `tabular-nums` for phone numbers, dates, and Admin counts.
7. **Touch Targets & Form Ergonomics:** Maintain `>= 44×44px` interactive targets (`48px` primary CTAs and form inputs), `16px` input font size (preventing iOS zoom), and visible `<label>` elements above every form control.
8. **WCAG 2.1 Level AA & Focus Clarity:** Ensure `>= 4.5:1` normal text contrast (`>= 3:1` large text/UI), never disable focus outlines, and enforce visible `:focus-visible` rings (`#2563EB` on light, `#F2C34B` on Deep Navy).
9. **Conversion-Focused Visual Hierarchy:** Present one unmistakable primary CTA per hero/section (Von Restorff Effect) paired with a quieter secondary path so visitors progress cleanly along Journeys A–E.

---

## 5. Step-by-Step Working Procedure

1. **Review Page Journey & Section Plan:** Confirm the target page's audience, H1 direction, required sections, and primary/secondary CTAs from the existing root or service HTML.
2. **Map Tokens Before Styling:** Verify every colour, spacing unit (`--space-1` through `--space-24`), container width (`1240px` / `1024px` / `760px`), radius (`4px`/`8px`/`12px`), and shadow (`--shadow-sm/md/lg`) exists in `assets/css/root.css`.
3. **Establish Mobile Layout First:** Build single-column mobile flow so the headline, core value, and primary CTA appear cleanly above the fold without vertical bloat.
4. **Scale Up Grid Tracks:** Add `sm`, `md`, `lg`, and `xl` grid rules (including the `3 × 3` 9-service grid, `6/6` or `5/7` editorial/contact splits, and 4-column desktop footer).
5. **Verify Interactive States:** Style default, `:hover`, `:active`, `:focus-visible`, disabled, and form validation error/success states consistently. Ensure non-clickable feature cards do not show fake hover lifts.
6. **Audit Contrast & Keyboard Order:** When a browser is available, inspect `1440×900`, `768×1024`, and `390×844` views and check contrast, focus visibility, tap target size, visual rhythm, and local CSS rendering. Do not claim browser success without a fresh browser check.

---

## 6. Quality Checklist

- [ ] All colours, typography, spacing, radii, and shadows come exclusively from `assets/css/root.css`.
- [ ] Homepage and Services page display all 9 services in a balanced `3 × 3` desktop grid.
- [ ] Text contrast meets WCAG 2.1 AA (`>= 4.5:1`); no Gold text appears on light surfaces.
- [ ] Every interactive control meets `>= 44×44px` tap target and displays a crisp `:focus-visible` ring.
- [ ] Forms have visible `<label>` tags, `>= 48px` inputs, `16px` font size, and clear error/success visual states.
- [ ] Zero horizontal overflow on `360px` and `390px` mobile screens.
- [ ] Admin Dashboard reuses `root.css` for consistent corporate typography and colour hierarchy.

---

## 7. Common Mistakes to Avoid

- Hardcoding arbitrary pixel margins (`margin-top: 37px`) or off-palette hex colors outside `tokens.css`.
- Using placeholder text inside inputs instead of visible `<label>` elements.
- Putting 3+ bright competing buttons in one hero or card, diluting conversion hierarchy.
- Styling non-interactive information cards with hover elevations that trick users into clicking them.
- Leaving orphan cards or uneven row heights in the 9-service grid.

---

## 8. Approval or Completion Criteria

UI/UX design implementation for a token layer, component, or page is complete when desktop, tablet, and mobile inspection evidence confirms zero contrast/overflow defects and clear primary CTA focus.

---

## 9. Related Skills

- [`./01-project-governance.md`](./01-project-governance.md) — Brand calibration & design freeze governance
- [`./03-animation-interaction.md`](./03-animation-interaction.md) — Subtle corporate motion & reduced-motion rules
- [`./04-component-architecture.md`](./04-component-architecture.md) — Reusable component visual contracts
- [`./05-frontend-development.md`](./05-frontend-development.md) — Modular CSS3 cascade & semantic HTML5

---

## 10. Reference Design Audit — 15 December 2026

**Audit status:** Complete. This is an implementation guardrail, not an implementation instruction.

### Reference direction

The supplied reference uses an appliance-service visual language: a calm blue-and-white palette, a compact editorial hero, rounded photo cards, repeated service problem clusters, restrained blue promotion bands, dark-to-light image overlays, an accordion-based FAQ, and a broad but dense mobile narrative. Its business names, telephone data, rates, claims, and appliance-specific content must not be copied into DGM.

For DGM, the useful visual ideas are composition and rhythm:

- A compact, image-led hero rather than the full-width 400px carousel treatment.
- Strong left-aligned headline structure with a clear primary CTA.
- Asymmetrical service storytelling instead of a uniform card wall.
- Mosaics and paired image panels for sector/service sections.
- Blue promotional panels that connect image, copy, and one action.
- Two-column editorial feature sections on desktop and a deliberate single-column sequence on mobile.
- Accessible accordion presentation for FAQs and feature comparisons.
- A denser but ordered mobile page without reducing text or hiding essential navigation.

### Complete project UI audit

#### Inspected public screens

All 20 public HTML screens were audited:

- Public root pages: `404.html`, `about.html`, `ac-services.html`, `carpentry-services.html`, `commercial.html`, `contact.html`, `deep-cleaning.html`, `electrical-services.html`, `gallery.html`, `index.html`, `maintenance-contracts.html`, `painting-services.html`, `pest-control-services.html`, `plumbing-services.html`, `privacy-policy.html`, `residential.html`, `services.html`, `structural-repairs.html`, `terms.html`, and `waterproofing-services.html`.
- Nine approved service-detail pages were checked as a family, with their unique page copy and shared service presentation patterns.

#### Inspected application screens

All application UI shells and dynamic screens were audited:

- 17 admin HTML screens: `admin/index.html`, dashboard, enquiries, activity, pages list/create/edit, sections, media, navigation, footer, design tokens, SEO, services, settings, and users.
- 2 account screens: profile and account security/settings.
- 1 authentication screen: admin sign-in.

#### Shared UI and implementation inventory

- Shared public markup lives in `components/`: header, footer, breadcrumb, CTA, and two inner-banner variants.
- The public HTML currently uses root CSS, global CSS, shared components CSS, and one page stylesheet per public page.
- The project has 24 existing stylesheets: 4 shared/layer files plus 20 public page stylesheets.
- `admin.css` serves the auth, account, and CMS/admin shells.
- Public interactions are implemented by `main.js`, the navigation, carousel, accordion, motion, gallery, and contact modules.
- Admin interactions are implemented through dynamic API-backed JavaScript and reusable shell, modal, table, badge, toast, media-picker, and status helpers.

### Existing design problems

1. The homepage is dominated by a fixed, edge-to-edge 400px desktop carousel with a large left white scrim. It is visually close to the old corporate/full-bleed image treatment and should be replaced by a more compact editorial hero.
2. The existing top bar and tall desktop navigation create a heavy header stack. The approved navigation content must remain, but its visual weight should be reduced.
3. The uniform 3 × 3 service grid is predictable and should become a mixed, asymmetric service story with fewer repeated card treatments.
4. Several public pages reuse the same dark band, copy/visual split, and card patterns. Reuse should remain structural, but surfaces, density, and proportions should vary more intentionally.
5. CTA bands currently rely heavily on full-width dark navy surfaces and a gold accent. Use quieter image/text combinations, pale surfaces, and blue panels for a more contemporary visual system.
6. FAQ presentation is functionally accessible but visually can become more editorial: a wider answer rail, tighter question separators, and clear expanded-state treatment.
7. The inner-page banners are currently consistent image overlays. They may remain as a shared contract, but should receive a more compact and asymmetric composition.
8. The contact and legal pages contain dense real content and must not sacrifice readability or labels for visual effect.
9. Admin UI is information-dense and genuinely enterprise-oriented. It must not be redesigned as a marketing page, but its fixed-height sidebar, repeated panels, table density, and bright/deep navy shell can be modernized substantially.
10. The existing stylesheet architecture is already large; the redesign must modify those CSS files rather than create a parallel design system or replacement architecture.

### Elements to replace visually

- Homepage hero presentation and carousel-dominant composition.
- Header/top-bar proportions and dropdown presentation.
- Home and services service-card repetition.
- Generic copy/visual splits and oversized banner blocks.
- Footer density and CTA treatment.
- Inner-page banner proportions.
- FAQ visual density and answer framing.
- Gallery and sector image arrangements.
- Admin sidebar, top bar, cards, tables, form fields, badges, modals, and toasts.
- Account/auth shells that share the enterprise admin appearance.

### Functional elements that must remain unchanged

- The exact nine approved service names and links.
- The General Enquiry and Maintenance Contracts enquiry options.
- Disabled enquiry and mail feature gates.
- Public CMS, API, authentication, CSRF, RBAC, session, upload, and preview behavior.
- Existing carousel, navigation drawer, accordions, gallery filters, form validation, anchor focus, and admin CRUD behavior.
- Existing public and protected route boundaries.
- SEO metadata, canonicals, JSON-LD, sitemap, robots, one-H1 rules, and visible/structured FAQ agreement.
- Existing 40-page build input and 24-stylesheet copy behavior.
- The source-versus-`dist/` and partial/source-of-truth rules.

### Proposed global visual direction

Adopt an editorial-maintenance direction:

- White and very pale-blue surfaces as the default background.
- Deep navy for structural frames and high-emphasis text.
- Royal blue for active, interactive, and highlighted elements.
- Gold retained only for approved accent moments and focus/dark-surface use.
- Clear hierarchy through scale, asymmetry, and spacing rather than excessive borders.
- Existing border radii and restrained shadows only; avoid a new palette or floating-card aesthetic.
- Replace repeated centered layouts with deliberate left-aligned editorial sections.
- Use image mosaic, split, and full-width promotion compositions instead of repeated equal-card grids.

### Typography

- Preserve Nunito and all existing root typography tokens.
- Keep the existing fluid H1/H2/H3/body scales.
- Increase hierarchy contrast through weight and existing spacing rather than introducing a second font.
- Use eyebrow-style small text sparingly and only where it clarifies category or status.
- Keep long operational/legal text in existing body and lead measures.
- Use exact existing text, UI, and heading weights; do not add an alternate font family.

### Color and surface use

- `--color-navy-950`, `--color-midnight-navy`, and `--color-navy-900` frame navigation, admin structures, overlays, and strong dark bands.
- `--color-blue-600` and `--color-blue-700` identify primary actions and active states.
- `--color-blue-50` and `--color-surface-50/100` provide pale editorial surfaces and admin alternation.
- `--color-white` remains the dominant public surface.
- Gold is a narrow accent, never a default heading or body color.
- Semantic success, warning, and error tokens remain authoritative across forms and admin states.

### Shared components

- Header: compact, sticky, white, with a slimmer top bar and stronger active/hover states.
- Navigation: preserve desktop dropdown and mobile focus trap, but reduce repeated border boxes and make the service menu more editorial.
- Buttons: preserve minimum 44px/48px targets, but use the existing radius tokens and a clearer primary/secondary hierarchy.
- Cards: preserve accessible semantics and equal-height behavior where data grids require it, but use larger image-led panels and asymmetrical arrangements for editorial sections.
- Banners: retain dark overlay options but reduce fixed height and move copy toward a deliberate left-third composition.
- FAQ: keep independent accordion behavior and independent expanded states; change density and answer presentation without changing markup contracts.
- Footer: maintain four-column desktop intent, but reduce visual repetition and preserve the legal/contact structure.

### Public page layouts

- Homepage: compact split hero, one primary CTA, an intentionally selected image, followed by a concise service mosaic, sector split, process, FAQ, and one strong enquiry band.
- Services: replace the uniform 3 × 3 wall with a lead category row plus paired and full-width service treatments.
- Nine service pages: preserve the service-specific copy and scope; vary image/copy ratios by page type without changing content contracts.
- Residential/commercial/contracts: retain their distinct information but present them through more asymmetric editorial grids.
- Gallery: keep filter and section behavior; replace repetitive image blocks with tighter grouped compositions.
- Contact: preserve the disabled form state and direct guidance; modernize information hierarchy, labels, notices, and field grouping.
- 404/legal/privacy/terms: retain semantic structure and improve contrast, spacing, and reading rhythm without altering content.

### Admin, auth, and account layouts

- Preserve the fixed/compact sidebar model and all capability filtering.
- Replace uniform deep-navy framing with stronger light-workspace surfaces and narrower, quieter navigation.
- Modernize dashboard summaries as compact status blocks and a cleaner recent-enquiry table.
- Retain explicit table headers, empty/loading/error states, bulk/modal behavior, and confirmation safeguards.
- Keep auth sign-in as a centered, low-distraction shell with existing dark brand structure.
- Preserve account forms and password/security confirmation behavior.

### Mobile-first responsive strategy

- Base: 320–639px, single-column flow, no off-canvas content loss, 16px inputs, 44px controls, and long text allowed to wrap.
- Small: 640–767px, limited 2-column groups where content remains readable.
- Tablet: 768–1023px, compact header/topbar behavior, paired editorial grids, and preserved drawer focus behavior.
- Desktop: 1024–1279px, two-column/split layouts and the desktop service dropdown.
- Wide: 1280px+, use the existing 1240px container and preserve balanced page margins.
- Zero horizontal overflow and no fixed-height text containers at all widths.

### Motion

- Preserve existing durations and reduced-motion rules.
- Favor 150ms state feedback and 220ms layout/overlay transitions.
- Use 340ms for more deliberate section transitions, never for essential content.
- Carousel movement is a replaceable visual treatment; any redesign must retain pause, keyboard, swipe, and reduced-motion behavior.

