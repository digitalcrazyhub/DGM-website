/**
 * DGM Facility Services — Global Scroll Reveal & Reduced-Motion Module
 * Authority: skills/03-animation-interaction.md
 * - Adds <html class="js-motion"> only after JS runs (content stays visible without JS)
 * - Observes [data-animate] and [data-reveal] once via IntersectionObserver
 * - Caps stagger delays at 6 items (--stagger-i: 0..5); remaining items show together
 * - Honors prefers-reduced-motion immediately and reacts to live preference changes
 * - Returns a destroy() handle for clean observer/listener teardown
 */

const MAX_STAGGER_ITEMS = 6;

export function initMotion() {
  if (document.documentElement.dataset.dgmMotionInit === 'true') return { destroy: () => {} };

  const nodes = Array.from(document.querySelectorAll('[data-animate], [data-reveal]'));
  if (nodes.length === 0) return { destroy: () => {} };

  document.documentElement.dataset.dgmMotionInit = 'true';
  document.documentElement.classList.add('js-motion');

  // Assign capped stagger indices (0..5) for [data-animate="stagger"] containers
  for (const node of nodes) {
    if (node.getAttribute('data-animate') === 'stagger') {
      const children = Array.from(node.children);
      children.forEach((child, index) => {
        const capped = Math.min(index, MAX_STAGGER_ITEMS - 1);
        child.style.setProperty('--stagger-i', String(capped));
      });
    }
  }

  const reducedMotionQuery = window.matchMedia('(prefers-reduced-motion: reduce)');
  let observer = null;
  let tornDown = false;

  const revealAllImmediately = () => {
    for (const node of nodes) {
      node.classList.add('is-visible');
    }
  };

  const cleanup = () => {
    if (tornDown) return;
    tornDown = true;
    if (observer) {
      observer.disconnect();
      observer = null;
    }
    window.removeEventListener('scroll', onScrollCheck);
    window.removeEventListener('resize', onScrollCheck);
  };

  const revealInOrAboveViewport = () => {
    const triggerY = window.innerHeight + 48;
    let remaining = 0;
    for (const node of nodes) {
      if (node.classList.contains('is-visible')) continue;
      const rect = node.getBoundingClientRect();
      if (rect.top <= triggerY) {
        node.classList.add('is-visible');
        observer?.unobserve(node);
      } else {
        remaining += 1;
      }
    }
    return remaining;
  };

  const onScrollCheck = () => {
    if (revealInOrAboveViewport() === 0) {
      cleanup();
    }
  };

  const onPreferenceChange = (event) => {
    if (event.matches) {
      cleanup();
      revealAllImmediately();
    }
  };

  if (reducedMotionQuery.matches || typeof window.IntersectionObserver !== 'function') {
    revealAllImmediately();
    return { destroy: () => {} };
  }

  observer = new window.IntersectionObserver(
    (entries) => {
      for (const entry of entries) {
        if (entry.isIntersecting || entry.boundingClientRect.top <= window.innerHeight + 48) {
          entry.target.classList.add('is-visible');
          observer?.unobserve(entry.target);
        }
      }
      if (nodes.every((n) => n.classList.contains('is-visible'))) {
        cleanup();
      }
    },
    {
      threshold: 0.01,
      rootMargin: '0px 0px 48px 0px',
    }
  );

  for (const node of nodes) {
    observer.observe(node);
  }

  onScrollCheck();
  if (!tornDown) {
    window.addEventListener('scroll', onScrollCheck, { passive: true });
    window.addEventListener('resize', onScrollCheck, { passive: true });
  }

  if (typeof reducedMotionQuery.addEventListener === 'function') {
    reducedMotionQuery.addEventListener('change', onPreferenceChange);
  }

  return {
    destroy: () => {
      cleanup();
      if (typeof reducedMotionQuery.removeEventListener === 'function') {
        reducedMotionQuery.removeEventListener('change', onPreferenceChange);
      }
      delete document.documentElement.dataset.dgmMotionInit;
    },
  };
}
