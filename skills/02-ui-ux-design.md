---
name: soft-card-ui
description: Design and build clean, modern, responsive interfaces with a soft rounded-card style, one brand accent colour, a deep dark colour and pill buttons. Use whenever the user asks to design, build or restyle a website, landing page, marketing page, web app screen or dashboard and has not asked for a different style, for any industry, even if they don't say "UI".
---

# Soft Card UI

Calm, spacious and friendly: white surfaces, grouped rounded cards, one accent colour for emphasis and a dark colour for weight. It suits services, SaaS, health, education, finance, property, travel and commerce.

## 1. Start every project here

Take these from the request or project files. Ask only if the purpose is unclear; otherwise state your assumption and continue.

1. **Product and audience:** what is it, and for whom?
2. **Main action:** book, sign up, buy, contact or complete a task.
3. **Brand:** name, logo, accent colour and font, if any.
4. **Page type:** marketing page or app screen.
5. **Stack:** follow the existing one. If none, use HTML with CSS variables.

The project's own brand and design system override the defaults below.

## 2. Tokens

Use this palette on every project unless the user supplies a different one.

```css
:root {
  /* brand and corporate palette */
  --color-navy-950: #08182E;
  --color-midnight-navy: #0A1E3B;
  --color-navy-900: #102D55;
  --color-navy-800: #183D6E;
  --color-blue-600: #2563EB;
  --color-blue-700: #1D4ED8;
  --color-blue-50: #EFF6FF;
  --color-gold-400: #F2C34B;
  --color-gold-500: #D9A72A;
  --color-gold-50: #FEFCE8;
  --color-white: #FFFFFF;

  /* roles: components use these */
  --accent: var(--color-blue-600);
  --accent-hover: var(--color-blue-700);
  --accent-soft: var(--color-blue-50);
  --deep: var(--color-midnight-navy);
  --highlight: var(--color-gold-400);
  --highlight-hover: var(--color-gold-500);
  --highlight-soft: var(--color-gold-50);
  --font: "Poppins", system-ui, sans-serif;

  /* shared */
  --ink: var(--color-navy-900);
  --muted: #5B6472;
  --surface: var(--color-white);
  --tray: #F4F5F8;
  --line: #E8EAEF;
  --success: #15803D; --warning: #B45309; --danger: #B91C1C;

  --r-sm: 12px; --r-md: 18px; --r-lg: 24px; --r-pill: 999px;
  --shadow: 0 8px 24px rgb(15 23 42 / .06);
  --s1: 4px; --s2: 8px; --s3: 12px; --s4: 16px;
  --s6: 24px; --s8: 32px; --s12: 48px; --s24: 96px;
}
```

### Where each colour goes

| Colour | Use |
|---|---|
| Navy 950 | footer, darkest overlay |
| Midnight navy | dark buttons, floating nav, dark sections |
| Navy 900 | headings on light surfaces, cards on dark sections |
| Navy 800 | borders and hover on dark surfaces |
| Blue 600 | primary buttons, links, key heading phrase, icon circles |
| Blue 700 | hover and pressed state of blue |
| Blue 50 | selected rows, info panels, soft icon backgrounds |
| Gold 400 | premium highlight, badges, main button on navy |
| Gold 500 | hover state of gold, decorative lines |
| Gold 50 | soft highlight panels |
| White | page and card surfaces, text on navy and blue |

Aim for roughly 70% white and pale neutrals, 20% navy, 8% blue and 2% gold.

**Contrast rules:** text on gold is always navy 950. Never use gold text or thin gold icons on white, and don't put blue text on navy. Warning states need an icon and label so they aren't mistaken for gold highlights.

## 3. Typography

| Role | Marketing | App | Mobile (marketing) |
|---|---|---|---|
| Hero / page title | 56px | 28px | 32px |
| Section title | 44px | 20px | 28px |
| Card title | 22px | 16px | 18px |
| Body | 16px | 14px | 15px |
| Caption, button | 14px | 13px | 14px |

Headings use weight 500 and line height 1.2. Body uses 400 and 1.6. Use sentence case. In marketing section titles, one key phrase may take the accent colour.

## 4. Layout

- **Marketing:** 1200px container, 96px between sections (56px mobile).
- **App:** 240px sidebar, fluid content, 24px padding, denser 16px gaps.
- Group related cards inside a `--tray` wrapper.
- One main action per view or section.
- Vary section layouts: centred grid, split text and media, bento, banner.

## 5. Core components

- **Buttons:** pills, 44px minimum height. Primary (blue), dark (navy), gold (on navy, navy text), light (on photos), outline (secondary).
- **Cards:** white, `--r-md`, 1px `--line` border, soft shadow only where lift is needed.
- **Icons:** one outline set, 2px stroke, in accent circles for feature cards.
- **Inputs:** visible label, 44px height, `--line` border, pill shape for search or single-field forms.
- **Navigation:** floating translucent pill over a hero; solid bar elsewhere.
- **Accordion:** separate rows, circular arrow button, one open at a time.
- **Image card:** photo with a dark bottom gradient and white text.
- **Tables:** inside a card, 48px rows, thin dividers, no vertical lines.
- **Badges:** small pills with a text label, never colour alone.

## 6. Page recipes

Pick only the sections the content supports. Don't invent statistics, reviews or partners.

| Page | Suggested order |
|---|---|
| Local service | Hero, problems, services bento, location finder, why us, FAQ, footer |
| SaaS | Hero with product shot, features, how it works, pricing, FAQ, call to action |
| Shop | Hero, categories, products, benefits, reviews, footer |
| Portfolio | Intro, selected work, services, about, contact |
| Dashboard | Sidebar, page title and action, key figures, chart, table |

## 7. One highlight per page

Give one element extra emphasis: a solid accent card, a tilted card over a photo, or a large photo hero. Keep everything around it quiet. In app screens, skip tilts and decoration.

## 8. States and responsiveness

- Design default, hover, focus, disabled, loading, empty and error states.
- Errors say what happened and how to fix it.
- At 1024px and up use the full layout; 640–1023px two columns; below 640px one column.
- On mobile, stack hero text above the image, collapse the sidebar into a menu and let wide tables scroll inside their card.
- Hover and open transitions take 150–200ms. Respect reduced motion.

## 9. Avoid

Colours outside the palette and status tokens, gold used widely, heavy shadows, square corners mixed with round ones, text over busy photos, every section in identical cards, and copying another company's name, logo or images.

## 10. Check before delivering

- [ ] Main action is clear on the first screen
- [ ] Text contrast meets WCAG AA
- [ ] Keyboard focus is visible and controls have labels
- [ ] No sideways page scroll at 360px
- [ ] Only brand tokens, not stray colour values