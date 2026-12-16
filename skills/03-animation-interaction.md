# Skill 03 — Animation & Interaction

**Applies to:** Hero carousel, mobile navigation drawer, accordions, modals, form feedback, and scroll/reveal effects.

---

## 1. Purpose

Use motion to clarify state and hierarchy, not to decorate. Interactions must remain fast, accessible, and usable on low-end mobile devices.

---

## 2. Principles

- Motion is optional; content must work without it.
- Prefer CSS transitions for simple state changes.
- Use JavaScript only for behavior that CSS cannot express.
- Animate `transform` and `opacity`; avoid layout-triggering properties.
- Use the existing motion tokens for default UI feedback: `--dur-fast: 150ms`, `--dur-base: 220ms`, `--dur-slow: 340ms`.
- The hero carousel uses a 700ms slide transition configured in `index.html`; treat that as a specific exception, not the default for UI feedback.
- Never hijack scrolling.
- Never autoplay motion that cannot be paused.

---

## 3. Hero Carousel

Current homepage structure: five slides. The first slide is eager/high priority; the rest are lazy-loaded.

Required behavior:

- Previous/next controls with accessible names
- Slide indicators with current state
- Keyboard operation
- Pause on hover and focus
- No motion when `prefers-reduced-motion` is set
- Correct `aria-hidden`/`hidden` state for inactive slides
- No layout shift when slides change
- Do not rely on animation to reveal essential content

---

## 4. Mobile Navigation Drawer

- Trigger has `aria-expanded` and `aria-controls`.
- Focus moves into the drawer and returns to the trigger on close.
- Escape closes the drawer.
- Background scroll is locked only while open.
- Drawer is not focusable when closed.
- Works without animation.

---

## 5. Modals and Feedback

- Use a focus trap.
- Close on Escape and explicit close control.
- Return focus to the invoking element.
- Do not auto-dismiss important messages.
- Loading states must not imply success.
- Error messages must be readable by assistive technology.

---

## 6. Reduced Motion

Respect `prefers-reduced-motion: reduce`:

- Disable carousel autoplay and large transforms.
- Keep instant state changes.
- Preserve all functionality.

---

## 7. Performance

- Do not animate large images or backdrop filters.
- Avoid scroll listeners that run layout reads on every frame.
- Use `requestAnimationFrame` for visual updates where needed.
- Test on a throttled mobile profile.
- Keep JavaScript modules small and page-specific.

---

## 8. Testing Checklist

- Keyboard-only operation
- Screen-reader labels and state
- Reduced-motion mode
- No console errors
- No layout shift
- Carousel pause/resume
- Drawer focus return
- Modal focus trap
- Touch targets
- Works with JavaScript disabled where content is essential
