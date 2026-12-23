---
name: animate
description: Plan and apply website animations to a finished UI. Audits the pages, maps suitable motion to each element, gets approval, then implements with CSS, IntersectionObserver or GSAP, with reduced-motion and performance checks. Use after UI work is complete, when the user asks for animations, motion, transitions, scroll or hover effects, or types /animate, even if they only say "make the site feel alive".
---

# Animate: plan first, then apply

Run this **after the UI is complete**. It adds motion only; layout, content, branding, routes and back-end behaviour stay unchanged.

## 0. Commands

| Command | What to do | Output |
|---|---|---|
| `/animate audit` | Read the code; list pages, elements, existing motion, libraries and conflicts | `docs/motion/01-audit.md` |
| `/animate plan [level]` | Choose animations per element (sections 1–4) | `docs/motion/02-plan.md` |
| `/animate apply [page or all]` | Implement the approved plan | code |
| `/animate add <element> <name>` | Add one animation and record it in the plan | code |
| `/animate check` | Test against section 7; change nothing | `docs/motion/03-check.md` |
| `/animate remove <element or name>` | Remove it and clean up listeners and timelines | code |

**Gate:** never edit code before the user approves the plan. `apply` without a plan means: write the plan, show it, stop.

If there is no code or running site to inspect, ask for it. Don't plan against imagined elements.

## 1. Motion ROOT (edit per project)

```css
:root {
  --motion-fast: 150ms;    /* hover, press */
  --motion-base: 250ms;    /* menus, accordion, tabs */
  --motion-slow: 600ms;    /* entrances, reveals */
  --motion-distance: 24px;
  --motion-stagger: 80ms;
  --ease-out: cubic-bezier(.22, 1, .36, 1);
  --ease-in-out: cubic-bezier(.65, 0, .35, 1);
}
```
`level: auto` (or subtle / standard / expressive)

## 2. Choose the level

Read `docs/ui/` if present (from the `ui` skill) for site type and concept.

| Level | For (UI concept) | Signature moments | Allowed |
|---|---|---|---|
| Subtle | dashboards, commerce, civic, app (C2, C6 dense, C8) | 0 | feedback, state changes, light fades |
| Standard | corporate, services, food, SaaS (C1, C4, C6) | 1 | plus scroll reveal, stagger, hover lift, counters |
| Expressive | premium, editorial, creative (C3, C5, C7) | up to 2 | plus parallax, masks, pinned scroll, text reveals |

## 3. Element map

Start here, then use the catalogue (section 8) if something fits better.

| Element | First choice | Optional (expressive) | Avoid |
|---|---|---|---|
| Header | Transparent to Solid, Smart Header | Blur Header | large size jumps |
| Mobile menu | Hamburger Morph, Menu Stagger | Fullscreen Menu | slow opening |
| Hero | Hero Text Stagger, Image Fade | Ken Burns, Split Reveal, Layered Parallax | delaying the headline or button |
| Section headings | Scroll Fade Up | Line Reveal | per-letter effects on long text |
| Cards, grids | Card Stagger, Hover Lift, Image Zoom | Tilt, Spotlight | flipping essential content |
| Images | Image Fade In | Mask / Clip Reveal | distortion on product photos |
| Buttons | Fill, Arrow Slide, 3D Press | Magnetic (one main CTA) | endless pulsing |
| Stats | Count Up once | Rolling Counter | counting from zero on every scroll |
| Process steps | Scroll Stagger, line draw | Pinned Scroll | pinning on mobile |
| Accordion, tabs | Height, Indicator | Content Crossfade | bounce |
| Carousel | Slide or Fade, drag | Coverflow | auto-play without pause |
| Forms | Focus, Validation Reveal, Submit Loading/Success | Floating Label | animating while the user types |
| Cart, like, copy | Add to Cart, Heart, Copy Success | | long flights across the screen |
| Loading | Skeleton, Spinner, Progress | Logo Reveal | forced preloader on fast pages |
| Modal, toast | Fade with Scale or Slide | Modal Morph | blocking exit motion |
| Charts | Bar Grow, Line Draw | Graph Morph | motion that hides values |
| Footer | Link Underline, Back to Top | Footer Reveal | heavy background loops |

## 4. Plan format

```markdown
# Motion plan: [project]
Level / Libraries (and why):
Signature moment:

| ID | Page | Element (selector) | Animation | Trigger | Duration, easing, delay | Method | Mobile | Reduced motion |

Not animated, and why:
Risks or conflicts:
```
Every row needs a purpose: guide attention, show a change, confirm an action or tell the story. Otherwise drop it.

## 5. Choose the method

Use the lightest tool that works.

| Need | Use |
|---|---|
| Hover, focus, state change | CSS transitions |
| Small loops, loaders | CSS keyframes |
| Reveal on scroll | IntersectionObserver |
| Timelines, pinning, scrubbing, text splitting | GSAP, ScrollTrigger, SplitText |
| React layout and exit motion | Motion |
| Carousels | Swiper |
| Vector or state-driven art | Lottie or Rive |
| Smooth scroll | Lenis, only if the plan justifies it |
| 3D | Three.js, lazy-loaded |
| Page transitions | View Transitions API, or Barba.js for multi-page sites |

Keep the project's existing library. Don't load two that do the same job. Check the current official docs for unfamiliar APIs.

## 6. Implementation rules

- Animate `transform` and `opacity`; avoid width, height, top and left. For accordions use `grid-template-rows`.
- Content must be visible if JavaScript fails. Add hidden start states only after the script marks `<html class="js-motion">`.
- One `motion.css` and one `motion.js`; target `data-animate="fade-up"` attributes rather than styling classes.
- Entrances play once. Stagger at most 6 items, then show the rest together.
- Hover effects sit behind `@media (hover: hover)`; give touch users a tap or default state.
- Disconnect observers and kill timelines on unmount or route change.

```css
@media (prefers-reduced-motion: reduce) {
  *, *::before, *::after {
    animation-duration: .01ms !important; animation-iteration-count: 1 !important;
    transition-duration: .01ms !important; scroll-behavior: auto !important;
  }
}
```
CSS alone does not stop JavaScript motion: check `matchMedia('(prefers-reduced-motion: reduce)')` and skip parallax, smooth scroll, autoplay and counters (show final values).

## 7. Check

- [ ] Everything in the plan works; nothing extra added
- [ ] No console errors; navigation, forms and scrolling behave as before
- [ ] No layout shift or horizontal scroll; hero content is immediately usable
- [ ] Tested at mobile, tablet, laptop, desktop and wide widths
- [ ] Reduced motion, keyboard and touch work
- [ ] Looping motion over 5 seconds can be paused; nothing flashes more than 3 times a second

Report which checks you could not run.

## 8. Catalogue

Names from the source library. `/` separates variants. Pick by purpose, never to use more effects.

**1. Page Load & Entrance Animations** (16): Fade In; Fade In Up / Down / Left / Right; Diagonal Fade In; Fade In Scale; Zoom In / Zoom In Up / Down / Left / Right; Slide In / Slide In Up / Down / Left / Right; Scale In; Rotate In; Flip In X / Flip In Y; Bounce In; Back In; Elastic In; Blur In; Clip Reveal; Curtain Reveal; Unfold In

**2. Page Exit & Disappearance Animations** (11): Fade Out / directional Fade Out; Zoom Out; Slide Out / Slide Out Up / Down / Left / Right; Scale Out; Rotate Out; Flip Out X / Flip Out Y; Collapse; Unfold Out; Blur Out; Clip Out; Bounce Out

**3. Scroll-Triggered Animations** (21): Scroll Reveal; Scroll Fade / Fade Up / Fade Down; Scroll Slide In; Scroll Zoom In / Zoom Out; Scroll Scale; Scroll Parallax; Multi-Layer Parallax; Reverse Parallax; Horizontal Scroll; Pinned Scroll; Sticky Reveal; Scroll Progress; Scroll Scrubbing; Scroll Rotation / Blur / Colour Change; Scroll Clip Reveal; Scroll Text / Image Reveal; Scroll Counter; Scroll Stagger; Scroll Morph; Scroll Storytelling; Scroll Velocity / Direction

**4. Text & Typography Animations** (24): Typewriter / Typing Effect; Text Reveal; Character / Word / Line Reveal; Split Text Animation; Letter Stagger / Word Stagger; Text Fade In / Slide Up / Slide Down / Slide Left / Slide Right; Text Blur Reveal; Text Mask / Clip Reveal; Text Scale / Rotate Reveal; Text Flip; Text Scramble; Text Shuffle; Text Morph; Kinetic Typography; Text Wave / Bounce / Elastic; Text Glitch; Text Glow; Text Gradient Flow; Text Highlight; Text Underline Reveal; Text Strike Through; Circular Text; Marquee / Infinite Text Loop; Split Character Flip

**5. Image & Media Animations** (22): Image Fade In / Zoom In / Zoom Out; Image Slide In; Image Reveal; Image Mask Reveal / Clip Path; Image Curtain Reveal; Image Wipe / Split Reveal; Image Parallax; Image Pan; Ken Burns Effect; Image Rotation / Perspective; Image 3D Tilt; Image Distortion / Displacement; Image Blur Reveal; Image Grayscale Reveal / Colour Reveal; Image Crossfade; Image Morph; Image Hover Zoom / Pan / Reveal / Swap; Image Gallery / Carousel Transition; Image Stack Animation; Image Trail; Image Liquid Reveal; Image Pixel Reveal

**6. Hover Animations & Interactive Effects** (20): Hover Scale / Scale Down; Hover Lift / Drop; Hover Rotate / Tilt / Skew; Hover 3D Tilt; Hover Bounce / Pulse / Elastic; Hover Glow / Shadow; Hover Border / Border Draw; Hover Underline / Underline Slide; Hover Background Fill; Hover Colour / Gradient Change; Hover Reveal / Image Reveal / Image Swap; Hover Icon Move / Arrow Slide / Arrow Rotate; Hover Text Slide; Hover Split / Morph; Hover Magnetic / Cursor Follow; Hover Perspective / 3D Tilt; Hover Shine / Sweep; Hover Ripple; Hover Glitch / Blur; Hover Spotlight / Parallax

**7. Button & CTA Animations** (14): Button Pulse / Bounce / Scale; Button Ripple; Button Fill / Slide Fill; Button Border Draw; Button Glow / Shine; Button Arrow Slide / Arrow Rotate; Button Icon Swap / Text Swap; Button Magnetic; Button 3D Press; Button Elastic / Flip / Morph; Button Loading / Progress; Button Success / Error; Button Circular Reveal; Button Text Slide

**8. Navigation & Header Animations** (18): Sticky Header; Smart Header; Shrinking / Expanding Header; Header Fade / Slide; Transparent to Solid; Blur / Glassmorphism Header; Mega Menu Reveal; Dropdown Slide / Fade / Scale / Clip; Fullscreen Menu; Hamburger Morph; Menu Stagger; Menu Curtain / Split / Overlay; Menu Backdrop Blur; Active Link Indicator; Animated Underline; Mobile Menu Accordion; Breadcrumb Reveal; Navigation Page Transition

**9. Page & Section Transitions** (17): Fade Transition; Slide / Horizontal Slide / Vertical Slide; Zoom Transition; Crossfade Transition; Curtain Transition; Split Screen Transition; Diagonal Wipe / Circle Reveal; Liquid Transition; Morph Transition; Flip / Perspective Transition; Cube Transition; Push / Pull Transition; Glitch / Blur Transition; Shutter Transition; Grid / Pixel Transition; Staggered Panel Transition; WebGL Transition

**10. Hero Section Animations** (19): Hero Fade Reveal; Hero Split Reveal; Hero Text Stagger; Hero Image Zoom / Ken Burns; Hero Parallax / Layered Parallax; Hero Video Reveal; Hero Curtain / Mask / Diagonal Reveal; Hero Text Mask; Hero Background Morph / Gradient Flow; Hero Particle Animation; Hero 3D Object; Hero Scroll Zoom; Hero Horizontal Movement; Hero Spotlight; Hero Floating Elements; Hero Cinematic Reveal; Hero Text Scramble; Hero Video Scrubbing; Hero Split Screen

**11. Card & Grid Animations** (17): Card Fade In / Slide Up / Scale In; Card Stagger; Card Hover Lift / Tilt / 3D Tilt; Card Flip; Card Expand / Collapse; Card Reveal; Card Image Zoom / Pan; Card Border Glow / Gradient Border; Card Spotlight; Card Magnetic; Card Stack / Shuffle; Grid Stagger / Reveal; Grid Morph / Reorder; Grid Masonry; Grid Filter; Grid Expand / Collapse; Grid Parallax / Shuffle

**12. Background & Ambient Animations** (21): Gradient Animation; Animated Mesh Gradient; Aurora Animation; Fluid Gradient / Liquid Background; Particle / Floating Particle Background; Connected Particles / Network Animation; Starfield / Shooting Stars; Snowfall / Rain; Fire / Smoke / Fog; Wave / SVG Wave; Blob / Morphing Blob; Grid Background; Moving Lines / Light Beam; Spotlight Background; Noise Animation; Scanline Animation; Glitch Background; Geometric / Floating / Rotating Shapes; Parallax Background; Canvas Animation; WebGL Background

**13. Cursor & Mouse Animations** (12): Custom Cursor; Cursor Follower / Dot / Ring; Cursor Scale / Hover Expansion; Cursor Magnetic; Cursor Text / Icon; Cursor Blend Mode / Invert; Cursor Spotlight; Cursor Trail / Particle Trail; Cursor Bubble; Cursor Image Preview / Image Trail; Cursor Distortion / 3D Movement; Cursor Ripple

**14. Loading & Preloader Animations** (16): Spinner Loader; Circular Loader / Ring Loader / Dual Ring Loader; Dots Loader / Bouncing Dots; Pulsing Loader; Bar Loader / Progress Bar; Skeleton Loader; Shimmer Loader; Wave Loader / Equalizer Loader; Orbit Loader; Infinity Loader; Heartbeat Loader; Liquid / Morphing Loader; Logo Loader / Logo Draw Loader / Logo Reveal Loader; Text Loader / Percentage Loader; Image Preloader; Page / Split / Curtain / Zoom Preloader

**15. Logo & Branding Animations** (11): Logo Fade In / Scale In / Rotate In; Logo Reveal; Logo Draw / Stroke Animation; Logo Fill Animation; Logo Morph; Logo Flip / Bounce; Logo Glow / Shine; Logo Particle / Disintegration / Assembly; Logo 3D Rotation; Logo Parallax; Logo Liquid / Glitch / Zoom Reveal

**16. Form & Input Animations** (20): Floating Label; Label Slide; Input Focus Glow; Input Border Draw / Border Fill; Input Underline; Input Expand; Input Shake; Input Success / Input Error; Input Clear / Icon Move; Input Text Reveal; Checkbox Check / Fill; Radio Scale; Toggle Switch / Toggle Morph; Select Dropdown; Form Success / Form Error; Form Progress / Step Transition; Validation Reveal; Password Strength; File Upload Progress; Submit Button Loading / Success

**17. Icon & SVG Animations** (13): Icon Fade / Scale / Rotate; Icon Bounce / Pulse / Shake / Spin; Icon Flip / Morph; Icon Draw / SVG Stroke Draw; SVG Path Morph; SVG Fill Reveal; SVG Line Animation; SVG Mask Reveal; SVG Motion Path; SVG Morphing; SVG Wave / Particle / Gradient; SVG Rotation / Loading; Animated Hamburger / Arrow / Checkmark / Close Icon

**18. 3D & Perspective Animations** (14): 3D Rotation / Flip / Tilt; 3D Parallax; 3D Floating / Orbit; 3D Camera Movement / Zoom; 3D Perspective; 3D Card Flip / Cube Rotation / Sphere Rotation; 3D Model Reveal / Rotation; 3D Model Explode / Assembly; 3D Morphing; 3D Wave / Particle Field; 3D Displacement / Liquid; 3D Scroll Story; 3D Product Spin; 3D Depth Reveal

**19. Carousel, Slider & Gallery Animations** (19): Slide Carousel / Fade Carousel; Coverflow Carousel; 3D Cube Carousel; Infinite Carousel; Center Mode Carousel; Stacked Carousel; Parallax Carousel; Vertical Carousel; Zoom Carousel; Split Carousel; Crossfade Slider; Drag Carousel / Elastic Carousel; Magnetic Slider; Image Lightbox; Gallery Zoom; Thumbnail Sync; Before/After Slider; Auto-Play Slider; Marquee Slider

**20. Accordion, Tabs & Content Animations** (14): Accordion Slide / Fade / Height; Accordion Rotate; Accordion Nested; Tabs Fade / Slide; Tabs Underline / Indicator; Tabs Morph; Content Crossfade / Reveal / Stagger; Expand & Collapse; Read More Reveal; Tooltip Fade / Slide; Popover Scale; Modal Fade / Scale / Slide; Modal Blur; Modal Morph

**21. Micro-Interactions & Feedback** (22): Click / Tap Feedback; Ripple Feedback; Success Check; Error Shake; Warning Pulse; Notification Slide / Fade; Toast Animation; Badge Pulse; Counter Animation; Number Roll / Flip; Progress Animation; Heart / Like Animation; Bookmark Animation; Cart Animation / Add to Cart; Remove Item; Copy Success; Share Animation; Tooltip Feedback; Focus Ring; Drag / Drop Feedback; Pull to Refresh; Swipe Feedback

**22. Data, Statistics & Chart Animations** (13): Count Up / Count Down; Rolling Counter / Flip Counter; Circular / Linear / Radial Progress; Bar Chart Grow / Stagger; Line Chart Draw; Area Chart Reveal; Pie / Donut Chart Reveal; Gauge Animation; Graph Morph; Data Transition; Number Morph; Metric Card Reveal; Dashboard Stagger

**23. Footer Animations** (10): Footer Reveal / Slide Up / Fade In; Footer Parallax; Footer Text Reveal; Footer Link Hover / Underline; Footer Social Hover; Footer Logo Reveal; Footer Gradient / Marquee / Wave; Footer Accordion; Back to Top; Back to Top Progress

**24. Advanced Motion & Creative Effects** (22): Liquid Distortion; Displacement Map; Pixel Sorting; Glitch Effect / RGB Split; Chromatic Aberration; Noise Displacement; Wave / Ripple Distortion; Heat Haze; Liquid Metal; Glass Distortion; Morphing Shapes; Particle Explosion / Assembly / Dissolve; Trail Animation; Motion Blur; Speed Lines; Light Sweep / Lens Flare / Light Leak; Holographic Effect; Metallic Shine; Liquid Mask; Grid Distortion; Image Disintegration / Assembly; Morphing / Cinematic Transition

**25. Motion Timing, Easing & Techniques** (22): Linear; Ease In; Ease Out; Ease In Out; Cubic Bezier; Spring Motion; Elastic Easing / Bounce Easing; Back Easing; Anticipation; Overshoot / Settle; Stagger; Scrubbing; Pinning; Looping / Yoyo / Repeat; Delay / Duration; Transform Origin; Perspective; Parallax Depth; Motion Path; Velocity / Inertia / Damping; Smoothing; Choreography

**26. Animation Libraries & Technologies** (18): GSAP; GSAP ScrollTrigger; Motion (formerly Framer Motion); Anime.js; AOS; Lenis; Locomotive Scroll; Three.js; GSAP SplitText; Lottie; Rive; Swiper; Splitting.js; Barba.js; CSS Transitions & Keyframes; SVG SMIL; HTML Canvas; WebGL