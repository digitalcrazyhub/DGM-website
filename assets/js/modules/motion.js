/**
 * DGM Facility Services — Global Scroll Reveal & Reduced-Motion Module
 * Observes below-the-fold [data-reveal] elements once via IntersectionObserver,
 * and honours prefers-reduced-motion: reduce immediately.
 */

export function initMotion() {
  if (document.documentElement.dataset.dgmMotionInit === 'true') return;
  const revealNodes = Array.from(document.querySelectorAll('[data-reveal]'));
  if (revealNodes.length === 0) return;
  document.documentElement.dataset.dgmMotionInit = 'true';

  const reducedMotionQuery = window.matchMedia('(prefers-reduced-motion: reduce)');

  const revealAllImmediately = () => {
    for (const node of revealNodes) {
      node.classList.add('is-visible');
    }
  };

  if (reducedMotionQuery.matches || typeof window.IntersectionObserver !== 'function') {
    revealAllImmediately();
    return;
  }

  const revealNode = (node) => {
    node.classList.add('is-visible');
  };

  const revealInOrAboveViewport = () => {
    const triggerY = window.innerHeight + 48;
    let remaining = 0;
    for (const node of revealNodes) {
      if (node.classList.contains('is-visible')) continue;
      const rect = node.getBoundingClientRect();
      if (rect.top <= triggerY) {
        revealNode(node);
      } else {
        remaining += 1;
      }
    }
    return remaining;
  };

  const observer = new window.IntersectionObserver(
    (entries) => {
      for (const entry of entries) {
        if (entry.isIntersecting || entry.boundingClientRect.top <= window.innerHeight + 48) {
          revealNode(entry.target);
          observer.unobserve(entry.target);
        }
      }
    },
    {
      threshold: 0.01,
      rootMargin: '0px 0px 48px 0px',
    }
  );

  for (const node of revealNodes) {
    observer.observe(node);
  }

  // Reveal elements already in/above viewport on load or after anchor jump / fast scroll
  const onScrollCheck = () => {
    if (revealInOrAboveViewport() === 0) {
      window.removeEventListener('scroll', onScrollCheck);
      window.removeEventListener('resize', onScrollCheck);
      observer.disconnect();
    }
  };

  onScrollCheck();
  window.addEventListener('scroll', onScrollCheck, { passive: true });
  window.addEventListener('resize', onScrollCheck, { passive: true });

  // If the user switches to reduced motion while browsing, reveal everything immediately
  if (typeof reducedMotionQuery.addEventListener === 'function') {
    reducedMotionQuery.addEventListener('change', (event) => {
      if (event.matches) {
        observer.disconnect();
        window.removeEventListener('scroll', onScrollCheck);
        window.removeEventListener('resize', onScrollCheck);
        revealAllImmediately();
      }
    });
  }
}
