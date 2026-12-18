/**
 * DGM Facility Services — Gallery Page Interactive Module
 * Pure Vanilla JavaScript (zero dependencies).
 *
 * Features:
 * 1. Accessible category filtering across All + exact 9 approved service categories.
 * 2. Progressive enhancement: all sections and images remain 100% visible without JS.
 * 3. Accessible fullscreen lightbox viewer with Escape close, Previous/Next controls,
 *    keyboard ArrowLeft/ArrowRight navigation, Tab focus containment, scroll locking,
 *    descriptive captions, and focus restoration to the triggering gallery item.
 */

export const APPROVED_GALLERY_CATEGORIES = Object.freeze([
  { slug: 'electrical-services', label: 'Electrical Services' },
  { slug: 'plumbing-services', label: 'Plumbing Services' },
  { slug: 'ac-services', label: 'AC Services' },
  { slug: 'deep-cleaning', label: 'Deep Cleaning' },
  { slug: 'pest-control-services', label: 'Pest Control Services' },
  { slug: 'painting-services', label: 'Painting Services' },
  { slug: 'carpentry-services', label: 'Carpentry Services' },
  { slug: 'structural-repairs', label: 'Structural Repairs' },
  { slug: 'waterproofing-services', label: 'Waterproofing Services' },
]);

const VALID_SLUGS = new Set(['all', ...APPROVED_GALLERY_CATEGORIES.map((c) => c.slug)]);

function initializeUnifiedGalleryLayout() {
  const root = document.querySelector('[data-gallery2-root]');
  if (!root) return;

  const grid = root.querySelector('[data-gallery2-grid]');
  const cards = Array.from(document.querySelectorAll('.c-gal-card'));

  for (const card of cards) {
    grid.appendChild(card);
  }

  document.querySelectorAll('.p-gal-nav').forEach((element) => element.remove());
  document.querySelectorAll('[data-gallery-section]').forEach((element) => element.remove());
  document.querySelectorAll('#gallery-property-contexts').forEach((element) => element.remove());

  const filters = Array.from(root.querySelectorAll('[data-gallery2-filter]'));

  const applyFilter = (slug) => {
    for (const filter of filters) {
      const active = filter.getAttribute('data-gallery2-filter') === slug;
      filter.classList.toggle('is-active', active);
      filter.setAttribute('aria-pressed', String(active));
    }

    for (const card of cards) {
      const trigger = card.querySelector('[data-lightbox-trigger]');
      const category = trigger ? trigger.getAttribute('data-item-category') : '';
      card.hidden = slug !== 'all' && category !== slug;
    }

    const allFilterCount = root.querySelector('[data-gallery2-filter="all"] .gallery2-filter-count');
    if (allFilterCount) allFilterCount.textContent = String(cards.length);
  };

  for (const filter of filters) {
    filter.addEventListener('click', () => {
      applyFilter(filter.getAttribute('data-gallery2-filter'));
    });
  }

  const counts = new Map();
  for (const card of cards) {
    const trigger = card.querySelector('[data-lightbox-trigger]');
    const category = trigger ? trigger.getAttribute('data-item-category') : '';
    if (category) counts.set(category, (counts.get(category) || 0) + 1);
  }

  for (const filter of filters) {
    const slug = filter.getAttribute('data-gallery2-filter');
    if (slug !== 'all') {
      const count = filter.querySelector('.gallery2-filter-count');
      if (count) count.textContent = String(counts.get(slug) || 0);
    }
  }

  applyFilter('all');
}

/**
 * Normalizes a requested category slug against the strict 9-service allowlist + 'all'.
 * @param {string | null | undefined} requestedSlug
 * @returns {string}
 */
export function resolveCategoryFilter(requestedSlug) {
  if (typeof requestedSlug !== 'string') return 'all';
  const normalized = requestedSlug.trim().toLowerCase();
  return VALID_SLUGS.has(normalized) ? normalized : 'all';
}

/**
 * Computes the wrapped lightbox index for Previous (-1) or Next (+1) navigation.
 * @param {number} currentIndex
 * @param {number} delta
 * @param {number} totalCount
 * @returns {number}
 */
export function getNextLightboxIndex(currentIndex, delta, totalCount) {
  if (!Number.isInteger(totalCount) || totalCount <= 0) return -1;
  const safeCurrent = Number.isInteger(currentIndex) ? currentIndex : 0;
  return ((safeCurrent + delta) % totalCount + totalCount) % totalCount;
}

/**
 * Initializes accessible category filtering and lightbox interaction on gallery.html.
 */
export function initGallery() {
  if (typeof document === 'undefined') return;

  const filterButtons = Array.from(document.querySelectorAll('[data-gallery-filter]'));
  const resetButton = document.querySelector('[data-gallery-reset]');
  const statusEl = document.querySelector('[data-gallery-status]');
  const gallerySections = Array.from(document.querySelectorAll('[data-gallery-section]'));
  const galleryGroups = Array.from(document.querySelectorAll('[data-gallery-group]'));
  const triggerButtons = Array.from(document.querySelectorAll('[data-lightbox-trigger]'));

  const lightbox = document.getElementById('gallery-lightbox');
  const lbImg = document.getElementById('lightbox-image');
  const lbTitle = document.getElementById('lightbox-title');
  const lbCounter = document.getElementById('lightbox-counter');
  const lbClose = lightbox ? lightbox.querySelector('[data-lightbox-close]') : null;
  const lbPrev = lightbox ? lightbox.querySelector('[data-lightbox-prev]') : null;
  const lbNext = lightbox ? lightbox.querySelector('[data-lightbox-next]') : null;

  let activeCategory = 'all';
  let activeTriggerList = triggerButtons;
  let currentLightboxIndex = -1;
  let lastFocusedTrigger = null;

  const getCategoryLabel = (slug) => {
    const match = APPROVED_GALLERY_CATEGORIES.find((c) => c.slug === slug);
    return match ? match.label : 'All 9 Approved Service Categories';
  };

  const getVisibleTriggers = () =>
    triggerButtons.filter((btn) => {
      const hiddenParent = btn.closest('[hidden]');
      return !hiddenParent;
    });

  const applyFilter = (requestedSlug) => {
    activeCategory = resolveCategoryFilter(requestedSlug);

    for (const btn of filterButtons) {
      const slug = btn.getAttribute('data-gallery-filter');
      const isSelected = slug === activeCategory;
      btn.setAttribute('aria-pressed', String(isSelected));
      btn.classList.toggle('is-active', isSelected);
    }

    // Update individual subsections (paired sections 7, 8, 9)
    for (const group of galleryGroups) {
      const groupSlug = group.getAttribute('data-gallery-group');
      const shouldShow = activeCategory === 'all' || groupSlug === activeCategory;
      group.hidden = !shouldShow;
    }

    // Update top-level gallery sections (standalone 4, 5, 6 and paired wrappers 7, 8, 9)
    for (const section of gallerySections) {
      const catsAttr = section.getAttribute('data-gallery-section') || '';
      const sectionCats = catsAttr.split(',').map((s) => s.trim()).filter(Boolean);
      const shouldShow = activeCategory === 'all' || sectionCats.includes(activeCategory);
      section.hidden = !shouldShow;

      // Ensure revealed cards stay immediately visible when un-hidden after filter reset
      if (shouldShow) {
        const reveals = section.querySelectorAll('[data-reveal]');
        for (const el of reveals) {
          el.classList.add('is-visible');
        }
      }
    }

    if (resetButton) {
      resetButton.hidden = activeCategory === 'all';
    }

    // Count matching service visuals (excluding Section 10 sector contexts for accurate service tally)
    const visibleServiceTriggers = triggerButtons.filter((btn) => {
      const itemCat = btn.getAttribute('data-item-category');
      if (itemCat === 'property-context') return false;
      return !btn.closest('[hidden]');
    });

    if (statusEl) {
      if (activeCategory === 'all') {
        statusEl.innerHTML = `Showing <strong>all 9 approved service categories</strong> (${visibleServiceTriggers.length} illustrative service visuals).`;
      } else {
        const label = getCategoryLabel(activeCategory);
        statusEl.innerHTML = `Filtered to <strong>${label}</strong> (${visibleServiceTriggers.length} illustrative service visual${visibleServiceTriggers.length === 1 ? '' : 's'}).`;
      }
    }

    activeTriggerList = getVisibleTriggers();
  };

  // Wire filter controls
  for (const btn of filterButtons) {
    btn.addEventListener('click', () => {
      const slug = btn.getAttribute('data-gallery-filter');
      applyFilter(slug);
    });
  }

  if (resetButton) {
    resetButton.addEventListener('click', () => {
      applyFilter('all');
      const allBtn = filterButtons.find((b) => b.getAttribute('data-gallery-filter') === 'all');
      if (allBtn) allBtn.focus();
    });
  }

  // Lightbox rendering & focus management
  const renderLightboxItem = (index) => {
    if (!lightbox || !lbImg || index < 0 || index >= activeTriggerList.length) return;
    const trigger = activeTriggerList[index];
    currentLightboxIndex = index;

    const fullSrc = trigger.getAttribute('data-full-src') || '';
    const alt = trigger.getAttribute('data-alt') || '';
    const title = trigger.getAttribute('data-title') || '';

    lbImg.src = fullSrc;
    lbImg.alt = alt;
    if (lbTitle) lbTitle.textContent = title;
    if (lbCounter) lbCounter.textContent = `${index + 1} / ${activeTriggerList.length}`;
  };

  const openLightbox = (triggerEl) => {
    if (!lightbox) return;
    activeTriggerList = getVisibleTriggers();
    const index = activeTriggerList.indexOf(triggerEl);
    if (index === -1) return;

    lastFocusedTrigger = triggerEl;
    renderLightboxItem(index);
    lightbox.hidden = false;
    document.body.classList.add('is-scroll-locked');

    if (lbClose) {
      lbClose.focus();
    }
  };

  const closeLightbox = () => {
    if (!lightbox || lightbox.hidden) return;
    lightbox.hidden = true;
    document.body.classList.remove('is-scroll-locked');
    currentLightboxIndex = -1;

    if (lastFocusedTrigger && typeof lastFocusedTrigger.focus === 'function') {
      lastFocusedTrigger.focus();
      lastFocusedTrigger = null;
    }
  };

  const stepLightbox = (delta) => {
    if (!lightbox || lightbox.hidden || activeTriggerList.length === 0) return;
    const nextIndex = getNextLightboxIndex(currentLightboxIndex, delta, activeTriggerList.length);
    renderLightboxItem(nextIndex);
  };

  for (const trigger of triggerButtons) {
    trigger.addEventListener('click', () => openLightbox(trigger));
  }

  if (lbClose) {
    lbClose.addEventListener('click', closeLightbox);
  }
  if (lbPrev) {
    lbPrev.addEventListener('click', () => stepLightbox(-1));
  }
  if (lbNext) {
    lbNext.addEventListener('click', () => stepLightbox(1));
  }

  if (lightbox) {
    // Backdrop click closes modal
    lightbox.addEventListener('click', (event) => {
      if (event.target === lightbox) {
        closeLightbox();
      }
    });

    // Keyboard navigation & focus trap while lightbox is open
    document.addEventListener('keydown', (event) => {
      if (lightbox.hidden) return;

      if (event.key === 'Escape') {
        event.preventDefault();
        closeLightbox();
        return;
      }

      if (event.key === 'ArrowRight') {
        event.preventDefault();
        stepLightbox(1);
        return;
      }

      if (event.key === 'ArrowLeft') {
        event.preventDefault();
        stepLightbox(-1);
        return;
      }

      if (event.key === 'Tab') {
        const focusables = [lbClose, lbPrev, lbNext].filter(Boolean);
        if (focusables.length === 0) return;
        const first = focusables[0];
        const last = focusables[focusables.length - 1];

        if (event.shiftKey && document.activeElement === first) {
          event.preventDefault();
          last.focus();
        } else if (!event.shiftKey && document.activeElement === last) {
          event.preventDefault();
          first.focus();
        }
      }
    });
  }

  // Initialize default status text
  applyFilter('all');
}

function bootGallery() {
  initializeUnifiedGalleryLayout();
  initGallery();
}

if (typeof document !== 'undefined') {
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', bootGallery, { once: true });
  } else {
    bootGallery();
  }
}
