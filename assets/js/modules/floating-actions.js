/**
 * DGM Facility Services — Floating Contact Actions Module
 * Throttles scroll/resize layout reads via requestAnimationFrame (zero per-frame thrash).
 * On mobile viewports on the Contact page, hides floating actions via IntersectionObserver
 * while the enquiry form is visible or focused so buttons never overlap form controls.
 */

export function initFloatingActions() {
  const backToTop = document.querySelector('[data-back-to-top]');
  if (!(backToTop instanceof HTMLButtonElement) || backToTop.dataset.initialized === 'true') return;

  const actionGroup = backToTop.closest('.c-float-actions');
  if (!(actionGroup instanceof HTMLElement)) return;

  backToTop.dataset.initialized = 'true';
  const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
  const mobileQuery = window.matchMedia('(max-width: 767.98px)');
  const contactFormTarget = document.getElementById('enquiry-form') || document.getElementById('dgm-enquiry-form');

  let rafId = null;
  let formObserver = null;
  let isFormIntersecting = false;
  let isFormFocused = false;

  const isHiddenForMobileForm = () =>
    Boolean(contactFormTarget) && mobileQuery.matches && (isFormIntersecting || isFormFocused);

  const syncFormVisibility = () => {
    const shouldHide = isHiddenForMobileForm();
    actionGroup.classList.toggle('is-hidden-for-form', shouldHide);
    if (shouldHide) {
      actionGroup.setAttribute('aria-hidden', 'true');
      actionGroup.inert = true;
      actionGroup.style.removeProperty('bottom');
    } else {
      actionGroup.removeAttribute('aria-hidden');
      actionGroup.inert = false;
    }
    return shouldHide;
  };

  const updateCollisionAvoidance = () => {
    if (syncFormVisibility()) return;

    actionGroup.style.removeProperty('bottom');
    if (contactFormTarget && mobileQuery.matches) return;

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

  const onBackToTopClick = () => {
    window.scrollTo({
      top: 0,
      behavior: reducedMotion.matches ? 'auto' : 'smooth',
    });
  };

  const onFormFocusIn = () => {
    isFormFocused = true;
    syncFormVisibility();
  };

  const onFormFocusOut = (event) => {
    if (contactFormTarget && event.relatedTarget instanceof Node && contactFormTarget.contains(event.relatedTarget)) {
      return;
    }
    isFormFocused = false;
    syncFormVisibility();
  };

  const onViewportChange = () => {
    if (!mobileQuery.matches) {
      syncFormVisibility();
    }
    scheduleUpdate();
  };

  if (contactFormTarget && typeof window.IntersectionObserver === 'function') {
    formObserver = new window.IntersectionObserver(
      (entries) => {
        const entry = entries[0];
        if (!entry) return;
        isFormIntersecting = entry.isIntersecting;
        syncFormVisibility();
      },
      {
        root: null,
        threshold: 0,
        rootMargin: '0px 0px -8px 0px',
      }
    );
    formObserver.observe(contactFormTarget);
    contactFormTarget.addEventListener('focusin', onFormFocusIn);
    contactFormTarget.addEventListener('focusout', onFormFocusOut);
  }

  backToTop.addEventListener('click', onBackToTopClick);
  window.addEventListener('scroll', scheduleUpdate, { passive: true });
  window.addEventListener('resize', scheduleUpdate, { passive: true });

  if (typeof mobileQuery.addEventListener === 'function') {
    mobileQuery.addEventListener('change', onViewportChange);
  } else if (typeof mobileQuery.addListener === 'function') {
    mobileQuery.addListener(onViewportChange);
  }

  const cleanup = () => {
    if (rafId !== null) {
      window.cancelAnimationFrame(rafId);
      rafId = null;
    }
    if (formObserver) {
      formObserver.disconnect();
      formObserver = null;
    }
    if (contactFormTarget) {
      contactFormTarget.removeEventListener('focusin', onFormFocusIn);
      contactFormTarget.removeEventListener('focusout', onFormFocusOut);
    }
    backToTop.removeEventListener('click', onBackToTopClick);
    window.removeEventListener('scroll', scheduleUpdate);
    window.removeEventListener('resize', scheduleUpdate);
    if (typeof mobileQuery.removeEventListener === 'function') {
      mobileQuery.removeEventListener('change', onViewportChange);
    } else if (typeof mobileQuery.removeListener === 'function') {
      mobileQuery.removeListener(onViewportChange);
    }
    delete backToTop.dataset.initialized;
  };

  window.addEventListener('pagehide', cleanup, { once: true });
  updateAvailability();
  return cleanup;
}
