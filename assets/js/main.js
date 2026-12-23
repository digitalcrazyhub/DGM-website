/**
 * DGM Facility Services — Global Frontend Entry Point
 * Adds progressive enhancement class and initializes shared navigation, motion,
 * accordions, and accessible in-page CTA/anchor navigation across all pages.
 *
 * Note: Page-specific scripts (e.g., /js/pages/home.js, contact.js, gallery.js)
 * are loaded only on the pages that require them.
 */

import { initNavigation } from './modules/navigation.js';
import { initMotion } from './modules/motion.js';
import { initAccordions } from './modules/accordion.js';
import { initFloatingActions } from './modules/floating-actions.js';
import { loadGlobalComponents } from './modules/components.js';

document.documentElement.classList.add('js-enhanced');

/**
 * Handles same-page hash CTA / skip-link navigation with accessible focus restoration
 * and reduced-motion-safe smooth scrolling.
 */
function initAnchorFocus() {
  if (document.documentElement.dataset.dgmAnchorInit === 'true') return;
  document.documentElement.dataset.dgmAnchorInit = 'true';

  const reducedMotionQuery = window.matchMedia('(prefers-reduced-motion: reduce)');

  document.addEventListener('click', (event) => {
    const link = event.target instanceof Element ? event.target.closest('a[href^="#"]') : null;
    if (!link) return;

    const hash = link.getAttribute('href');
    if (!hash || hash === '#') return;

    const targetId = hash.slice(1);
    const target = document.getElementById(targetId);
    if (!target) return;

    event.preventDefault();
    target.scrollIntoView({
      behavior: reducedMotionQuery.matches ? 'auto' : 'smooth',
      block: 'start',
    });

    if (!target.hasAttribute('tabindex')) {
      target.setAttribute('tabindex', '-1');
    }
    target.focus({ preventScroll: true });

    if (window.location.hash !== hash && typeof window.history?.pushState === 'function') {
      window.history.pushState(null, '', hash);
    }
  });
}

const SITE_BASE = new URL('../../', import.meta.url).pathname.replace(/\/+$/, '');
const API_ROOT = `${SITE_BASE}/api/v1`;

function isStaticLiveServer() {
  const { hostname, port } = window.location;
  return (hostname === '127.0.0.1' || hostname === 'localhost') && port === '5500';
}

async function initPublicServiceCatalogue() {
  const cards = Array.from(document.querySelectorAll('[data-service-slug]'));
  if (cards.length === 0) return;

  if (isStaticLiveServer()) {
    console.info(
      'Static Live Server preview detected (port 5500 does not execute PHP). Using static HTML service cards; open http://localhost/dgm/ via XAMPP Apache to test /api/v1/services.php.'
    );
    return;
  }

  try {
    const response = await fetch(`${API_ROOT}/services.php`, {
      credentials: 'same-origin',
      headers: { Accept: 'application/json' },
    });
    if (!response.ok) {
      console.warn(
        `Service catalogue API unavailable (HTTP ${response.status} at ${API_ROOT}/services.php); keeping static service cards.`
      );
      return;
    }

    const contentType = response.headers.get('content-type') || '';
    if (!contentType.toLowerCase().includes('application/json')) {
      console.warn(
        `Service catalogue API returned non-JSON content-type ("${contentType || 'unknown'}"); keeping static service cards.`
      );
      return;
    }

    const body = await response.json();
    if (body.success !== true || !Array.isArray(body.data?.services)) {
      console.warn('Service catalogue API returned an unexpected payload; keeping static service cards.');
      return;
    }

    const catalogue = new Map(
      body.data.services.map((service) => [String(service.slug), service])
    );

    for (const card of cards) {
      const slug = String(card.getAttribute('data-service-slug') || '');
      const service = catalogue.get(slug);
      if (service && service.is_active === false) {
        card.hidden = true;
        continue;
      }
      card.hidden = false;
    }

    for (const card of cards) {
      const slug = String(card.getAttribute('data-service-slug') || '');
      const service = catalogue.get(slug);
      if (service) card.dataset.catalogueOrder = String(service.display_order);
    }

    const groups = new Map();
    for (const card of cards) {
      const parent = card.parentElement;
      if (!parent) continue;
      if (!groups.has(parent)) groups.set(parent, []);
      groups.get(parent).push(card);
    }
    for (const [parent, group] of groups) {
      const ordered = group
        .filter((card) => !card.hidden)
        .sort((a, b) => Number(a.dataset.catalogueOrder || 0) - Number(b.dataset.catalogueOrder || 0));
      for (const card of ordered) parent.append(card);
    }
  } catch (error) {
    // Static service cards remain visible if the catalogue API is unavailable.
    console.warn('Service catalogue API request failed; keeping static service cards.', error);
  }
}

const boot = async () => {
  try {
    const components = await loadGlobalComponents();
    if (components.header) initNavigation();
    if (components.floatingActions) initFloatingActions();
  } catch (error) {
    console.error('Shared site components could not be initialized.', error);
  }
  initMotion();
  initAccordions();
  initAnchorFocus();
  initPublicServiceCatalogue();
};

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', boot, { once: true });
} else {
  boot();
}
