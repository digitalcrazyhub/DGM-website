/**
 * DGM Facility Services — Global Navigation Module
 * Handles sticky header scroll elevation, accessible desktop 9-service dropdown,
 * and mobile off-canvas navigation drawer with focus trap & keyboard controls.
 */

const FOCUSABLE_SELECTOR = [
  'a[href]',
  'button:not([disabled])',
  'input:not([disabled])',
  'select:not([disabled])',
  'textarea:not([disabled])',
  '[tabindex]:not([tabindex="-1"])',
].join(', ');

/**
 * Sticky header scroll elevation (.is-scrolled)
 */
function initStickyHeader() {
  const header = document.querySelector('[data-header]');
  if (!header || header.dataset.dgmInit === 'true') return;
  header.dataset.dgmInit = 'true';

  const syncScrollState = () => {
    header.classList.toggle('is-scrolled', window.scrollY > 8);
  };

  syncScrollState();
  window.addEventListener('scroll', syncScrollState, { passive: true });
}

/**
 * Desktop 9-Service Corporate 2-Column Dropdown
 */
function initDesktopDropdown() {
  const container = document.querySelector('[data-dropdown]');
  if (!container || container.dataset.dgmInit === 'true') return;
  container.dataset.dgmInit = 'true';

  const trigger = container.querySelector('[data-dropdown-trigger]');
  const menu = container.querySelector('[data-dropdown-menu]');
  if (!trigger || !menu) return;

  let closeTimer = null;
  let hoverOpenedAt = 0;

  const setOpen = (isOpen) => {
    if (closeTimer) {
      window.clearTimeout(closeTimer);
      closeTimer = null;
    }
    trigger.setAttribute('aria-expanded', String(isOpen));
    menu.classList.toggle('is-open', isOpen);
    if (!isOpen) {
      hoverOpenedAt = 0;
    }
  };

  const isExpanded = () => trigger.getAttribute('aria-expanded') === 'true';

  trigger.addEventListener('click', (event) => {
    event.preventDefault();
    // If pointer hover just opened the dropdown immediately before this click, keep it open
    if (isExpanded() && hoverOpenedAt > 0 && Date.now() - hoverOpenedAt < 400) {
      hoverOpenedAt = 0;
      return;
    }
    hoverOpenedAt = 0;
    setOpen(!isExpanded());
  });

  trigger.addEventListener('keydown', (event) => {
    if (event.key === 'ArrowDown') {
      event.preventDefault();
      setOpen(true);
      const firstLink = menu.querySelector('a[href]');
      if (!firstLink) return;

      const focusFirstLink = () => {
        if (isExpanded()) {
          firstLink.focus();
        }
      };

      // Focus immediately if already visible; otherwise wait until CSS visibility transitions.
      if (window.getComputedStyle(firstLink).visibility === 'visible') {
        focusFirstLink();
        return;
      }

      let settled = false;
      const cleanup = () => {
        menu.removeEventListener('transitionend', onTransitionEnd);
      };
      const finish = () => {
        if (settled) return;
        settled = true;
        cleanup();
        focusFirstLink();
      };
      const onTransitionEnd = (te) => {
        if (te.target === menu && te.propertyName === 'visibility') {
          finish();
        }
      };

      menu.addEventListener('transitionend', onTransitionEnd);
      window.requestAnimationFrame(() => {
        window.requestAnimationFrame(() => {
          if (window.getComputedStyle(firstLink).visibility === 'visible') {
            finish();
          }
        });
      });
      window.setTimeout(finish, 300);
    }
  });

  // Gentle desktop hover-intent for pointer devices
  const finePointerQuery = window.matchMedia('(hover: hover) and (pointer: fine)');

  container.addEventListener('mouseenter', () => {
    if (!finePointerQuery.matches) return;
    if (!isExpanded()) {
      hoverOpenedAt = Date.now();
    }
    setOpen(true);
  });

  container.addEventListener('mouseleave', () => {
    if (!finePointerQuery.matches) return;
    closeTimer = window.setTimeout(() => {
      if (!container.contains(document.activeElement)) {
        setOpen(false);
      }
    }, 150);
  });

  // Close when focus leaves dropdown container
  container.addEventListener('focusout', (event) => {
    if (!container.contains(event.relatedTarget)) {
      setOpen(false);
    }
  });

  // Close open dropdown on Escape (including hover-opened) with clean focus restoration
  document.addEventListener('keydown', (event) => {
    if (event.key !== 'Escape' || !isExpanded()) return;
    if (document.body.classList.contains('is-scroll-locked')) return;
    const focusWasInside = container.contains(document.activeElement);
    const focusWasOnBody = document.activeElement === document.body;
    event.preventDefault();
    setOpen(false);
    if (focusWasInside || focusWasOnBody) {
      trigger.focus();
    }
  });

  // Close on outside click
  document.addEventListener('click', (event) => {
    if (isExpanded() && !container.contains(event.target)) {
      setOpen(false);
    }
  });
}

/**
 * Mobile Off-Canvas Navigation Drawer (Focus Trap, Escape, Backdrop, Auto-Close >= 1024px)
 */
function initMobileDrawer() {
  const openBtn = document.querySelector('[data-mobile-nav-open]');
  const drawer = document.querySelector('[data-mobile-nav]');
  const backdrop = document.querySelector('[data-mobile-nav-backdrop]');
  const closeBtn = document.querySelector('[data-mobile-nav-close]');

  if (!openBtn || !drawer || !backdrop || !closeBtn) return;
  if (drawer.dataset.dgmInit === 'true') return;
  drawer.dataset.dgmInit = 'true';

  let isOpen = false;

  const getFocusableElements = () =>
    Array.from(drawer.querySelectorAll(FOCUSABLE_SELECTOR)).filter(
      (el) => !el.hasAttribute('hidden') && el.offsetParent !== null
    );

  const openDrawer = () => {
    if (isOpen) return;
    isOpen = true;
    drawer.classList.add('is-open');
    drawer.setAttribute('aria-hidden', 'false');
    backdrop.classList.add('is-open');
    openBtn.setAttribute('aria-expanded', 'true');
    document.body.classList.add('is-scroll-locked');

    // Focus close button once transition starts
    window.requestAnimationFrame(() => {
      closeBtn.focus();
    });
  };

  const closeDrawer = ({ restoreFocus = true } = {}) => {
    if (!isOpen) return;
    isOpen = false;
    drawer.classList.remove('is-open');
    drawer.setAttribute('aria-hidden', 'true');
    backdrop.classList.remove('is-open');
    openBtn.setAttribute('aria-expanded', 'false');
    document.body.classList.remove('is-scroll-locked');

    if (restoreFocus) {
      openBtn.focus();
    }
  };

  openBtn.addEventListener('click', openDrawer);
  closeBtn.addEventListener('click', () => closeDrawer({ restoreFocus: true }));
  backdrop.addEventListener('click', () => closeDrawer({ restoreFocus: true }));

  // Keyboard Escape + Tab Focus Trap inside mobile drawer
  document.addEventListener('keydown', (event) => {
    if (!isOpen) return;

    if (event.key === 'Escape') {
      event.preventDefault();
      closeDrawer({ restoreFocus: true });
      return;
    }

    if (event.key === 'Tab') {
      const focusable = getFocusableElements();
      if (focusable.length === 0) return;

      const first = focusable[0];
      const last = focusable[focusable.length - 1];

      if (event.shiftKey && document.activeElement === first) {
        event.preventDefault();
        last.focus();
      } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault();
        first.focus();
      }
    }
  });

  // Expandable 9-Service sub-list inside mobile drawer
  const subToggle = drawer.querySelector('[data-mobile-subtoggle]');
  const subList = drawer.querySelector('[data-mobile-sublist]');
  if (subToggle && subList) {
    subToggle.addEventListener('click', () => {
      const expanded = subToggle.getAttribute('aria-expanded') === 'true';
      subToggle.setAttribute('aria-expanded', String(!expanded));
      subList.hidden = expanded;
    });
  }

  // Automatically close drawer if viewport grows to desktop (>= 1024px)
  const desktopQuery = window.matchMedia('(min-width: 1024px)');
  const handleViewportChange = (event) => {
    if (event.matches && isOpen) {
      closeDrawer({ restoreFocus: false });
    }
  };

  if (typeof desktopQuery.addEventListener === 'function') {
    desktopQuery.addEventListener('change', handleViewportChange);
  }
}

export function initNavigation() {
  initStickyHeader();
  initDesktopDropdown();
  initMobileDrawer();
}
