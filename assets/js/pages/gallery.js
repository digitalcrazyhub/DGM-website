/**
 * DGM Facility Services — Gallery Page Interactive Module
 * Pure Vanilla JavaScript (zero dependencies).
 *
 * Features:
 * 1. Dynamically renders all 44 gallery images from JavaScript data structures.
 * 2. Accessible fullscreen lightbox viewer with Escape close, Previous/Next controls,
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

export const SERVICE_GALLERY_IMAGES = Object.freeze([
  // {"src":"assets/images/gallery/dgm-gallery-electrical-panel-800w.jpg","fullSrc":"assets/images/gallery/dgm-gallery-electrical-panel-960w.webp","title":"Distribution Board & Circuit Upkeep Context","alt":"Illustrative maintenance view of an interior electrical distribution panel and switches","width":960,"height":720,"category":"electrical-services"},
  // {"src":"assets/images/gallery/dgm-gallery-electrical-residential-800w.jpg","fullSrc":"assets/images/gallery/dgm-gallery-electrical-residential-960w.webp","title":"Residential Lighting & Switchboard Context","alt":"Illustrative residential living room interior with ceiling lights, fan fittings, and neat wall switches","width":960,"height":720,"category":"electrical-services"},
  // {"src":"assets/images/gallery/dgm-gallery-electrical-commercial-800w.jpg","fullSrc":"assets/images/gallery/dgm-gallery-electrical-commercial-960w.webp","title":"Commercial Office Lighting & Power Points","alt":"Illustrative commercial office workspace with recessed ceiling LED lighting and tidy electrical outlets","width":960,"height":720,"category":"electrical-services"},
  // {"src":"assets/images/gallery/dgm-gallery-plumbing-fittings-800w.jpg","fullSrc":"assets/images/gallery/dgm-gallery-plumbing-fittings-960w.webp","title":"Tap, Mixer & Supply Valve Fittings Context","alt":"Illustrative maintenance view of modern chrome plumbing tap and valve fittings","width":960,"height":720,"category":"plumbing-services"},
  // {"src":"assets/images/gallery/dgm-gallery-plumbing-residential-800w.jpg","fullSrc":"assets/images/gallery/dgm-gallery-plumbing-residential-960w.webp","title":"Residential Bathroom & Utility Plumbing","alt":"Illustrative contemporary Indian residential bathroom with clean washbasin, chrome mixer, and tiled walls","width":960,"height":720,"category":"plumbing-services"},
  // {"src":"assets/images/gallery/dgm-gallery-plumbing-commercial-800w.jpg","fullSrc":"assets/images/gallery/dgm-gallery-plumbing-commercial-960w.webp","title":"Commercial Restroom & Pantry Plumbing","alt":"Illustrative commercial office restroom vanity counter with chrome taps and ceramic basins","width":960,"height":720,"category":"plumbing-services"},
  // {"src":"assets/images/gallery/dgm-gallery-ac-unit-800w.jpg","fullSrc":"assets/images/gallery/dgm-gallery-ac-unit-960w.webp","title":"Split AC Filter & Indoor Unit Care Context","alt":"Illustrative maintenance view of a wall-mounted split air conditioner unit inside a clean room","width":960,"height":720,"category":"ac-services"},
  // {"src":"assets/images/gallery/dgm-gallery-ac-residential-800w.jpg","fullSrc":"assets/images/gallery/dgm-gallery-ac-residential-960w.webp","title":"Residential Room Cooling Environment","alt":"Illustrative Chennai apartment living room with a clean white wall-mounted split air conditioner","width":960,"height":720,"category":"ac-services"},
  // {"src":"assets/images/gallery/dgm-gallery-ac-commercial-800w.jpg","fullSrc":"assets/images/gallery/dgm-gallery-ac-commercial-960w.webp","title":"Commercial Office AC Upkeep Context","alt":"Illustrative commercial office room with wall-mounted air conditioning unit and tidy workstations","width":960,"height":720,"category":"ac-services"},
  // {"src":"assets/images/gallery/dgm-gallery-deep-cleaning-kitchen-800w.jpg","fullSrc":"assets/images/gallery/dgm-gallery-deep-cleaning-kitchen-960w.webp","title":"Residential Kitchen & Countertop Cleaning Context","alt":"Illustrative contemporary Chennai apartment kitchen with clean countertops, cabinetry, and floor tiles","width":960,"height":720,"category":"deep-cleaning"},
  // {"src":"assets/images/gallery/dgm-gallery-deep-cleaning-commercial-800w.jpg","fullSrc":"assets/images/gallery/dgm-gallery-deep-cleaning-commercial-960w.webp","title":"Commercial Office Floor & Workspace Cleaning Context","alt":"Illustrative modern commercial office workspace with tidy desks, clean stone floor, and glass partitions","width":960,"height":720,"category":"deep-cleaning"},
  // {"src":"assets/images/gallery/dgm-gallery-pest-control-inspection-800w.jpg","fullSrc":"assets/images/gallery/dgm-gallery-pest-control-inspection-960w.webp","title":"Residential Kitchen & Cabinet Inspection Context","alt":"Illustrative residential kitchen storage and floor perimeter area reviewed for pest control planning","width":960,"height":720,"category":"pest-control-services"},
  // {"src":"assets/images/gallery/dgm-gallery-pest-control-commercial-800w.jpg","fullSrc":"assets/images/gallery/dgm-gallery-pest-control-commercial-960w.webp","title":"Commercial Office Pantry & Storage Area Context","alt":"Illustrative commercial office pantry countertop and tidy cabinets relevant to workplace pest management","width":960,"height":720,"category":"pest-control-services"},
  // {"src":"assets/images/gallery/dgm-gallery-painting-interior-800w.jpg","fullSrc":"assets/images/gallery/dgm-gallery-painting-interior-960w.webp","title":"Interior Wall Surface & Finish Upkeep Context","alt":"Illustrative view of neat interior residential wall painting preparation with floor drop-cloth protection","width":960,"height":720,"category":"painting-services"},
  // {"src":"assets/images/gallery/dgm-gallery-painting-commercial-800w.jpg","fullSrc":"assets/images/gallery/dgm-gallery-painting-commercial-960w.webp","title":"Commercial Office Corridor & Wall Refresh Context","alt":"Illustrative commercial office corridor with freshly painted neutral walls and clean ceiling trim","width":960,"height":720,"category":"painting-services"},
  // {"src":"assets/images/gallery/dgm-gallery-carpentry-door-800w.jpg","fullSrc":"assets/images/gallery/dgm-gallery-carpentry-door-960w.webp","title":"Wooden Door Alignment & Hinge Maintenance Context","alt":"Illustrative maintenance view of a solid wooden interior door hinge and frame alignment","width":960,"height":720,"category":"carpentry-services"},
  // {"src":"assets/images/gallery/dgm-gallery-carpentry-commercial-800w.jpg","fullSrc":"assets/images/gallery/dgm-gallery-carpentry-commercial-960w.webp","title":"Commercial Cabinetry & Office Woodwork Context","alt":"Illustrative commercial office wooden cabinetry and aligned cabin doors in a clean workspace","width":960,"height":720,"category":"carpentry-services"},
  // {"src":"assets/images/gallery/dgm-gallery-structural-wall-800w.jpg","fullSrc":"assets/images/gallery/dgm-gallery-structural-wall-960w.webp","title":"Wall Plaster & Masonry Surface Inspection Context","alt":"Illustrative maintenance view of a neat plastered building wall surface being reviewed for general surface upkeep","width":960,"height":720,"category":"structural-repairs"},
  // {"src":"assets/images/gallery/dgm-gallery-structural-commercial-800w.jpg","fullSrc":"assets/images/gallery/dgm-gallery-structural-commercial-960w.webp","title":"Commercial Corridor Flooring & Surface Care Context","alt":"Illustrative commercial building corridor with intact tiled flooring and smooth plastered walls","width":960,"height":720,"category":"structural-repairs"},
  // {"src":"assets/images/gallery/dgm-gallery-waterproofing-terrace-new-800w.jpg","fullSrc":"assets/images/gallery/dgm-gallery-waterproofing-terrace-new-960w.webp","title":"Terrace Roof & Parapet Waterproofing Context","alt":"Illustrative sunlit Chennai building terrace floor and clean parapet wall surface","width":960,"height":480,"category":"waterproofing-services"},
  // {"src":"assets/images/gallery/dgm-gallery-waterproofing-residential-800w.jpg","fullSrc":"assets/images/gallery/dgm-gallery-waterproofing-residential-960w.webp","title":"Residential Balcony & Wet-Area Protection Context","alt":"Illustrative residential Chennai apartment balcony floor and exterior wall junction","width":960,"height":720,"category":"waterproofing-services"},
  // {"src":"assets/images/gallery/dgm-gallery-residential-exterior-800w.jpg","fullSrc":"assets/images/gallery/dgm-gallery-residential-exterior-960w.webp","title":"Chennai Residential Apartment Complex Exterior","alt":"Illustrative contemporary Chennai residential apartment complex exterior with clean plastered facade and landscaped entrance","width":960,"height":720,"category":"property-context"},
  // {"src":"assets/images/gallery/dgm-gallery-residential-interior-800w.jpg","fullSrc":"assets/images/gallery/dgm-gallery-residential-interior-960w.webp","title":"Chennai Home & Flat Interior Environment","alt":"Illustrative contemporary Chennai apartment living room interior with natural daylight, wooden furniture, and smooth walls","width":960,"height":720,"category":"property-context"},
  // {"src":"assets/images/gallery/dgm-gallery-commercial-exterior-800w.jpg","fullSrc":"assets/images/gallery/dgm-gallery-commercial-exterior-960w.webp","title":"Chennai Commercial Building & Atrium Context","alt":"Illustrative contemporary Chennai commercial building atrium and clean architectural entrance lobby","width":960,"height":720,"category":"property-context"},
  // {"src":"assets/images/gallery/dgm-gallery-commercial-workspace-800w.jpg","fullSrc":"assets/images/gallery/dgm-gallery-commercial-workspace-960w.webp","title":"Chennai Office Floor & Workspace Environment","alt":"Illustrative modern Chennai corporate office floor with organized desks, glass partitions, and ceiling lighting","width":960,"height":720,"category":"property-context"},
]);

export const FACILITY_SERVICE_CATEGORY = 'facility-service';
export const FACILITY_SERVICE_IMAGE_DIR = 'assets/images/facility service/';

export const FACILITY_SERVICE_GALLERY_IMAGES = Object.freeze([
  { filename: 'Balcony Glass Cleaning Work.webp', width: 573, height: 630, category: FACILITY_SERVICE_CATEGORY },
  { filename: 'Club House Theatre Vacuum Cleaning Work.webp', width: 573, height: 630, category: FACILITY_SERVICE_CATEGORY },
  { filename: 'Club House Wallpaper Cleaning Work.webp', width: 573, height: 630, category: FACILITY_SERVICE_CATEGORY },
  { filename: 'Garbage Box Washing Cleaning Work.webp', width: 573, height: 630, category: FACILITY_SERVICE_CATEGORY },
  { filename: 'Garbage Removal Cleaning Work.webp', width: 573, height: 630, category: FACILITY_SERVICE_CATEGORY },
  { filename: 'L1 Restroom Cleaning.webp', width: 573, height: 630, category: FACILITY_SERVICE_CATEGORY },
  { filename: 'Lobby Sky Cleaning in Progress.webp', width: 573, height: 630, category: FACILITY_SERVICE_CATEGORY },
  { filename: 'Mop Cleaning Work.webp', width: 573, height: 630, category: FACILITY_SERVICE_CATEGORY },
  { filename: 'Mop Cleaning Work2.webp', width: 573, height: 630, category: FACILITY_SERVICE_CATEGORY },
  { filename: 'Mop Cleaning Work3.webp', width: 573, height: 630, category: FACILITY_SERVICE_CATEGORY },
  { filename: 'Outer Area Pillar Mopping Cleaning Work.webp', width: 573, height: 630, category: FACILITY_SERVICE_CATEGORY },
  { filename: 'Outer Area Water Body Cleaning.webp', width: 573, height: 630, category: FACILITY_SERVICE_CATEGORY },
  { filename: 'Party Hall Kitchen Wall Cleaning Work.webp', width: 573, height: 630, category: FACILITY_SERVICE_CATEGORY },
  { filename: 'STP and WTP Plant Room Cleaning.webp', width: 573, height: 630, category: FACILITY_SERVICE_CATEGORY },
  { filename: 'Single Disc Auto Scrubbing Cleaning Work.webp', width: 573, height: 630, category: FACILITY_SERVICE_CATEGORY },
  { filename: 'Team meeting.webp', width: 567, height: 616, category: FACILITY_SERVICE_CATEGORY },
  { filename: 'Yoga Desk Mirror Cleaning Work.webp', width: 573, height: 630, category: FACILITY_SERVICE_CATEGORY },
  { filename: 'Yoga Desk Mopping Cleaning Work.webp', width: 573, height: 630, category: FACILITY_SERVICE_CATEGORY },
  { filename: 'site_work18-573x630.webp', width: 573, height: 630, category: FACILITY_SERVICE_CATEGORY },
]);

const TITLE_LOWERCASE_WORDS = new Set(['and', 'in', 'of', 'the', 'to', 'for', 'on', 'at']);
const TITLE_PRESERVE_UPPER = new Set(['STP', 'WTP', 'L1']);

/**
 * Converts a filename into a readable title-cased heading without inventing text.
 * @param {string} filename
 * @returns {string}
 */
export function formatFacilityImageTitle(filename) {
  const withoutExt = String(filename ?? '').replace(/\.[^.]+$/, '');
  const words = withoutExt
    .replace(/[-_]+/g, ' ')
    .trim()
    .split(/\s+/)
    .filter(Boolean);

  return words
    .map((word, index) => {
      const upper = word.toUpperCase();
      if (TITLE_PRESERVE_UPPER.has(upper)) return upper;
      const lower = word.toLowerCase();
      if (index > 0 && TITLE_LOWERCASE_WORDS.has(lower)) return lower;
      return lower.charAt(0).toUpperCase() + lower.slice(1);
    })
    .join(' ');
}

function createGalleryCard({ src, fullSrc, title, alt, width, height, category, source }) {
  const article = document.createElement('article');
  article.className = 'c-gal-card';
  if (source) {
    article.setAttribute('data-gallery-source', source);
  }

  const button = document.createElement('button');
  button.type = 'button';
  button.className = 'c-gal-card__trigger';
  button.setAttribute('data-lightbox-trigger', '');
  button.setAttribute('data-item-category', category);
  button.setAttribute('data-title', title);
  button.setAttribute('data-full-src', fullSrc || src);
  button.setAttribute('data-alt', alt || title);
  button.setAttribute('aria-label', `Enlarge image: ${title}`);

  const picture = document.createElement('picture');
  const img = document.createElement('img');
  img.className = 'c-gal-card__img';
  img.src = src;
  img.alt = alt || title;
  img.width = width;
  img.height = height;
  img.loading = 'lazy';
  img.decoding = 'async';

  picture.appendChild(img);
  button.appendChild(picture);

  const heading = document.createElement('h3');
  heading.className = 'c-gal-card__title';
  heading.textContent = title;

  article.appendChild(button);
  article.appendChild(heading);
  return article;
}

function createFacilityServiceCard(entry) {
  const title = formatFacilityImageTitle(entry.filename);
  const src = encodeURI(`${FACILITY_SERVICE_IMAGE_DIR}${entry.filename}`);
  return createGalleryCard({
    src,
    fullSrc: src,
    title,
    alt: title,
    width: entry.width,
    height: entry.height,
    category: entry.category,
    source: 'facility-service',
  });
}

function renderGalleryGrid() {
  const root = document.querySelector('[data-gallery2-root]');
  if (!root) return;

  const grid = root.querySelector('[data-gallery2-grid]');
  if (!grid || grid.children.length > 0) return;

  const fragment = document.createDocumentFragment();
  for (const item of SERVICE_GALLERY_IMAGES) {
    fragment.appendChild(createGalleryCard(item));
  }
  for (const entry of FACILITY_SERVICE_GALLERY_IMAGES) {
    fragment.appendChild(createFacilityServiceCard(entry));
  }
  grid.appendChild(fragment);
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
 * Initializes the accessible fullscreen lightbox viewer on gallery.html.
 */
export function initGallery() {
  if (typeof document === 'undefined') return;

  const triggerButtons = Array.from(document.querySelectorAll('[data-lightbox-trigger]'));
  const lightbox = document.getElementById('gallery-lightbox');
  const lbImg = document.getElementById('lightbox-image');
  const lbTitle = document.getElementById('lightbox-title');
  const lbCounter = document.getElementById('lightbox-counter');
  const lbClose = lightbox ? lightbox.querySelector('[data-lightbox-close]') : null;
  const lbPrev = lightbox ? lightbox.querySelector('[data-lightbox-prev]') : null;
  const lbNext = lightbox ? lightbox.querySelector('[data-lightbox-next]') : null;

  let activeTriggerList = triggerButtons;
  let currentLightboxIndex = -1;
  let lastFocusedTrigger = null;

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

  let lightboxCloseTimer = null;
  const reducedMotionQuery = typeof window.matchMedia === 'function'
    ? window.matchMedia('(prefers-reduced-motion: reduce)')
    : { matches: false };

  const openLightbox = (triggerEl) => {
    if (!lightbox) return;
    if (lightboxCloseTimer) {
      window.clearTimeout(lightboxCloseTimer);
      lightboxCloseTimer = null;
    }
    activeTriggerList = triggerButtons;
    const index = activeTriggerList.indexOf(triggerEl);
    if (index === -1) return;

    lastFocusedTrigger = triggerEl;
    renderLightboxItem(index);
    lightbox.hidden = false;
    document.body.classList.add('is-scroll-locked');

    if (reducedMotionQuery.matches) {
      lightbox.classList.add('is-open');
    } else {
      window.requestAnimationFrame(() => {
        lightbox.classList.add('is-open');
      });
    }

    if (lbClose) {
      lbClose.focus();
    }
  };

  const closeLightbox = () => {
    if (!lightbox || lightbox.hidden) return;
    lightbox.classList.remove('is-open');
    document.body.classList.remove('is-scroll-locked');
    currentLightboxIndex = -1;

    const finishClose = () => {
      lightboxCloseTimer = null;
      lightbox.hidden = true;
    };

    if (reducedMotionQuery.matches) {
      finishClose();
    } else {
      if (lightboxCloseTimer) window.clearTimeout(lightboxCloseTimer);
      lightboxCloseTimer = window.setTimeout(finishClose, 260);
    }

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
    lightbox.addEventListener('click', (event) => {
      if (event.target === lightbox) {
        closeLightbox();
      }
    });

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
}

function bootGallery() {
  renderGalleryGrid();
  initGallery();
}

if (typeof document !== 'undefined') {
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', bootGallery, { once: true });
  } else {
    bootGallery();
  }
}
