# Skill 10 — Image Asset Optimization

**Applies to:** Static `assets/images/` (optimized WebP/JPG + preserved PNG originals), `<img>`/`<picture>` markup, sourcing, licensing, alt text, and performance budgets.

> **Architecture Update (21 December 2026):** Dynamic CMS uploads (`backend/storage/uploads/` and `/api/v1/media/serve.php`) were removed. All images are managed statically under `assets/images/`.

---

## 1. Current Inventory Problem

The homepage carries a very large image payload:

- **9 service card PNGs**: 1672×941, roughly 1.90–2.34 MB each, **18.79 MB total**
- **5 hero PNGs**: 1200×400, roughly 0.48–0.60 MB each, **2.80 MB total**

The repository contains 191 WebP files and 15 PNG files. Some placements already use responsive WebP variants. These homepage PNGs do not. This is a verified performance issue, not a theoretical one.

---

## 2. Goals

- Fast Largest Contentful Paint on mobile
- No layout shift
- Correct rendering at all breakpoints
- Accessible alternatives
- Commercially safe sourcing

---

## 3. Formats

- Prefer WebP or AVIF for photographic imagery.
- Use PNG only for transparency or sharp graphics.
- Use SVG for icons and simple shapes where appropriate.
- Keep original masters outside the deployed asset path if they are large.
- Never serve a 2 MB image for a 400 px card.

---

## 4. Dimensions and Budgets

Recommended starting budgets:

| Placement | Target |
|---|---|
| Hero (mobile) | ≤ 150 KB |
| Hero (desktop) | ≤ 300 KB |
| Service card | ≤ 80 KB |
| Content image | ≤ 150 KB |
| Thumbnail | ≤ 30 KB |

Resize to the largest rendered size, then provide `srcset` variants.

---

## 5. Responsive Markup

    <img
      src="assets/images/example-800.webp"
      srcset="assets/images/example-400.webp 400w,
              assets/images/example-800.webp 800w,
              assets/images/example-1200.webp 1200w"
      sizes="(max-width: 768px) 100vw, 50vw"
      width="800" height="500"
      loading="lazy" decoding="async"
      alt="Descriptive text">

For the first hero image, use `loading="eager"` and `fetchpriority="high"`. Lazy-load below-the-fold images.

---

## 6. Alt Text

- Describe the subject and context.
- Keep it concise.
- Do not start with “image of.”
- Decorative images use `alt=""`.
- Do not repeat the caption verbatim.
- Include service relevance only when accurate.

---

## 7. Naming and Organization

Use lowercase, hyphenated names that describe the subject and size:

- `electrical-services-card-800.webp`
- `hero-technician-1200.webp`

Keep directories by purpose: `hero/`, `services/`, `gallery/`, `brand/`.

---

## 8. Licensing and Authenticity

- Use owned, commissioned, or properly licensed images.
- Keep attribution/license records.
- Do not imply images show real DGM staff or completed work unless they do.
- Avoid misleading before/after imagery.
- Do not fabricate visual evidence.

---

## 9. Optimization Workflow

1. Select the source image.
2. Crop to the intended aspect ratio.
3. Resize to the largest rendered dimension.
4. Export WebP/AVIF at target quality.
5. Generate responsive widths.
6. Compare visual quality.
7. Update markup with dimensions and `srcset`.
8. Verify layout and LCP.
9. Remove unused originals from the deployed path.

---

## 10. Review Checklist

- No homepage image above the budget
- Responsive variants exist
- `width` and `height` set
- Correct `loading` and `fetchpriority`
- Alt text meaningful
- No layout shift
- No unlicensed assets
- No misleading imagery
- Total page image weight measured
