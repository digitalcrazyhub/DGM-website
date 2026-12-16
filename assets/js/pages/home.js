/**
 * DGM Facility Services — Homepage Entry Point
 * Loads and initializes the full-width hero carousel exclusively on homepage views.
 */

import { initCarousel } from '../modules/carousel.js';

const bootHome = () => {
  initCarousel();
};

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', bootHome, { once: true });
} else {
  bootHome();
}
