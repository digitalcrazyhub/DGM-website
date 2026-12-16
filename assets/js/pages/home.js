/**
 * DGM Facility Services — Homepage Entry Point
 * Loads and initializes the full-width hero carousel exclusively on homepage views.
 */

import { initCarousel } from '../modules/carousel.js';
import { initPublicEnquiryForm } from './contact.js';

// Each slide keeps independent X/Y focal points for the three responsive ranges.
const HERO_IMAGE_POSITIONS = {
  0: { desktop: '100% 30%', tablet: '82% 20%', mobile: '64% 18%' },
  1: { desktop: '100% 12%', tablet: '82% 20%', mobile: '74% 18%' },
  2: { desktop: '100% 12%', tablet: '82% 20%', mobile: '64% 18%' },
  3: { desktop: '100% 8%', tablet: '82% 20%', mobile: '94% 18%' },
  4: { desktop: '100% 14%', tablet: '82% 20%', mobile: '34% 18%' },
};

const applyHeroImagePositions = () => {
  const carousel = document.querySelector('.c-hero-carousel[data-carousel]');
  if (!carousel) return;

  for (const slide of carousel.querySelectorAll('[data-carousel-slide]')) {
    const positions = HERO_IMAGE_POSITIONS[slide.dataset.carouselSlide];
    const image = slide.querySelector('.c-hero-carousel__img');
    if (!positions || !image) continue;

    image.style.setProperty('--hero-desktop-position', positions.desktop);
    image.style.setProperty('--hero-tablet-position', positions.tablet);
    image.style.setProperty('--hero-mobile-position', positions.mobile);
  }
};

const bootHome = () => {
  applyHeroImagePositions();
  initCarousel();
  initPublicEnquiryForm(document.getElementById('home-enquiry-form'));
};

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', bootHome, { once: true });
} else {
  bootHome();
}
