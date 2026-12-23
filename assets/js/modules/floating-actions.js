/**
 * DGM Facility Services — Floating Contact Actions Module
 * Throttles scroll/resize layout reads via requestAnimationFrame (zero per-frame thrash).
 */

export function initFloatingActions() {
  const backToTop = document.querySelector('[data-back-to-top]');
  if (!(backToTop instanceof HTMLButtonElement) || backToTop.dataset.initialized === 'true') return;

  const actionGroup = backToTop.closest('.c-float-actions');
  if (!(actionGroup instanceof HTMLElement)) return;

  backToTop.dataset.initialized = 'true';
  const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
  let rafId = null;

  const updateCollisionAvoidance = () => {
    actionGroup.style.removeProperty('bottom');
    const actionRect = actionGroup.getBoundingClientRect();
    const bottomInset = Number.parseFloat(window.getComputedStyle(actionGroup).bottom) || 16;
    const formControls = Array.from(document.querySelectorAll(
      'form input, form select, form textarea, form button, form a'
    ));
    let top = actionRect.top;

    for (let attempt = 0; attempt < formControls.length; attempt += 1) {
      const conflicts = formControls
        .map((control) => control.getBoundingClientRect())
        .filter((rect) => rect.width > 0
          && rect.height > 0
          && rect.left < actionRect.right
          && rect.right > actionRect.left
          && rect.top < top + actionRect.height
          && rect.bottom > top);
      if (conflicts.length === 0) break;

      const above = Math.min(...conflicts.map((rect) => rect.top))
        - actionRect.height - bottomInset;
      const below = Math.max(...conflicts.map((rect) => rect.bottom)) + bottomInset;
      if (above >= bottomInset && above < top) {
        top = above;
      } else if (below > top && below + actionRect.height <= window.innerHeight - bottomInset) {
        top = below;
      } else {
        break;
      }
    }

    if (top !== actionRect.top) {
      actionGroup.style.bottom = `${window.innerHeight - top - actionRect.height}px`;
    }
  };

  const updateAvailability = () => {
    backToTop.disabled = window.scrollY <= 0;
    updateCollisionAvoidance();
  };

  const scheduleUpdate = () => {
    if (rafId !== null) return;
    rafId = window.requestAnimationFrame(() => {
      rafId = null;
      updateAvailability();
    });
  };

  backToTop.addEventListener('click', () => {
    window.scrollTo({
      top: 0,
      behavior: reducedMotion.matches ? 'auto' : 'smooth',
    });
  });
  window.addEventListener('scroll', scheduleUpdate, { passive: true });
  window.addEventListener('resize', scheduleUpdate, { passive: true });
  updateAvailability();
}
