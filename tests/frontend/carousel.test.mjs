import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

import { calculateNextIndex, isValidSlide } from '../../assets/js/modules/carousel.js';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const PROJECT_ROOT = path.resolve(__dirname, '../..');
const PUBLIC_DIR = path.join(PROJECT_ROOT, 'dist');
const INDEX_PATH = path.join(PUBLIC_DIR, 'index.html');

test('calculateNextIndex computes forward and backward cyclic indices correctly', () => {
  // Forward loop
  assert.equal(calculateNextIndex(0, 5, 1, true), 1);
  assert.equal(calculateNextIndex(1, 5, 1, true), 2);
  assert.equal(calculateNextIndex(4, 5, 1, true), 0); // Wraps to first

  // Backward loop
  assert.equal(calculateNextIndex(0, 5, -1, true), 4); // Wraps to last
  assert.equal(calculateNextIndex(4, 5, -1, true), 3);
  assert.equal(calculateNextIndex(2, 5, -1, true), 1);

  // Non-looping boundaries
  assert.equal(calculateNextIndex(4, 5, 1, false), 4);
  assert.equal(calculateNextIndex(0, 5, -1, false), 0);

  // Edge cases
  assert.equal(calculateNextIndex(0, 0, 1, true), 0);
  assert.equal(calculateNextIndex(0, 1, 1, true), 0);
});

test('isValidSlide validates slide structure properly', () => {
  assert.equal(isValidSlide({ title: 'Hero', image_path: '/assets/images/hero/herobanner1.webp' }), true);
  assert.equal(isValidSlide({ title: '', image_path: '/assets/images/hero/herobanner1.webp' }), false);
  assert.equal(isValidSlide({ title: 'Hero', image_path: '' }), false);
  assert.equal(isValidSlide(null), false);
  assert.equal(isValidSlide('not-an-object'), false);
});

test('homepage index.html contains fully rendered hero carousel with 5 approved banner slides', () => {
  const html = fs.readFileSync(INDEX_PATH, 'utf8');

  // Carousel container
  assert.match(html, /<div class="c-hero-carousel"[^>]*data-carousel/);
  assert.match(html, /role="region"/);
  assert.match(html, /aria-roledescription="carousel"/);

  // Exact 5 slides
  const slides = html.match(/class="c-hero-carousel__slide\b[^"]*"/g) || [];
  assert.equal(slides.length, 5, `Expected 5 slides, got ${slides.length}`);

  // First slide is active initially for immediate first paint
  assert.match(html, /class="[^"]*c-hero-carousel__slide[^"]*is-active"[^>]*data-carousel-slide="0"/);
  assert.match(html, /data-carousel-slide="0"[^>]*aria-hidden="false"/);

  // Check all 5 mandatory hero banner images are referenced and exist on disk
  for (let i = 1; i <= 5; i++) {
    const bannerPath = `assets/images/hero/herobanner${i}.webp`;
    assert.ok(html.includes(bannerPath), `Missing reference to ${bannerPath}`);
    const diskPath = path.join(PUBLIC_DIR, bannerPath);
    assert.ok(fs.existsSync(diskPath), `Hero banner image missing on disk: ${diskPath}`);
    assert.ok(fs.statSync(diskPath).size > 0, `Hero banner image is empty: ${diskPath}`);
  }

  // Navigation controls
  assert.match(html, /data-carousel-prev/);
  assert.match(html, /data-carousel-next/);

  // 5 pagination dots
  const dots = html.match(/data-carousel-dot="\d+"/g) || [];
  assert.equal(dots.length, 5, `Expected 5 pagination dots, got ${dots.length}`);

  // Exactly 1 H1 on the page (the common hero heading)
  const h1Count = (html.match(/<h1\b/g) || []).length;
  assert.equal(h1Count, 1, `Expected exactly 1 H1 on the page, got ${h1Count}`);

  // Shared common content overlay: single block on the left side
  assert.match(html, /<div class="c-hero-carousel__content"/, 'Must contain shared c-hero-carousel__content overlay');
  assert.match(html, /<h1\b[^>]*id="hero-heading"[^>]*class="[^"]*c-hero-carousel__title"[^>]*>\s*DGM Facility Services\s*<\/h1>/);
  assert.match(html, /<p\b[^>]*class="[^"]*c-hero-carousel__subtitle"[^>]*>\s*One Call\. DGM at Your Door\s*<\/p>/);
  assert.match(html, /<a\b[^>]*href="contact\.html"[^>]*class="[^"]*c-hero-carousel__cta"[^>]*>[\s\S]*?Contact Us[\s\S]*?<\/a>/);

  // Content is stored and rendered ONCE, never duplicated inside individual slides
  const slideMatches = html.match(/<article class="c-hero-carousel__slide[\s\S]*?<\/article>/g) || [];
  assert.equal(slideMatches.length, 5);
  for (const slide of slideMatches) {
    assert.doesNotMatch(slide, /c-hero-carousel__title/, 'Individual slides must not contain duplicated titles');
    assert.doesNotMatch(slide, /c-hero-carousel__cta/, 'Individual slides must not contain duplicated CTA buttons');
  }

  // Full-width edge-to-edge layout & approved 800px desktop height
  const css = fs.readFileSync(path.join(PUBLIC_DIR, 'assets/css/pages/home.css'), 'utf8');
  assert.doesNotMatch(css, /max-width:\s*1200px;/);
  assert.match(css, /\.p-hero--fullscreen[\s\S]*width:\s*100%;[\s\S]*max-width:\s*none;/);
  assert.match(css, /\.c-hero-carousel__viewport[\s\S]*width:\s*100%;[\s\S]*max-width:\s*none;[\s\S]*height:\s*800px;/);
  assert.match(css, /\.c-hero-carousel__scrim/);
  assert.match(css, /\.c-hero-carousel__nav/);
  assert.match(css, /\.c-hero-carousel__dot\.is-active[\s\S]*background-color:\s*var\(--color-gold-400\);/);

  // Navigation arrows sit inside .c-hero-carousel__content-inner below CTA
  assert.match(
    html,
    /<div class="c-hero-carousel__content-inner">[\s\S]*?class="[^"]*c-hero-carousel__cta"[\s\S]*?<div class="c-hero-carousel__nav"[\s\S]*?data-carousel-prev[\s\S]*?data-carousel-next/,
    'Navigation buttons must sit below CTA inside left content container'
  );
});
