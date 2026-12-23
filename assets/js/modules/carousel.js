/**
 * DGM Facility Services — Full-Width Hero Carousel Module
 *
 * Requirements:
 * - Full-width edge-to-edge presentation with smooth horizontal slide animation
 * - Simultaneous outgoing + incoming translate3d slide transitions (zero blank frames/flicker)
 * - Supports rapid clicks cleanly by committing in-flight transitions without broken state
 * - Infinite cyclic wrapping in both directions
 * - Clickable prev/next circular buttons and dynamic pagination dots
 * - Configurable autoplay with pause on hover/focus/tab hide and auto-resume
 * - Timer reset upon manual navigation; zero duplicate timers
 * - Touch swipe left/right with horizontal dominance check
 * - Keyboard navigation (ArrowLeft / ArrowRight)
 * - Full WAI-ARIA carousel pattern compliance & prefers-reduced-motion fallback
 */

/**
 * Calculates the next or previous slide index with looping.
 * Pure logic decoupled for deterministic unit testing.
 *
 * @param {number} currentIndex
 * @param {number} totalSlides
 * @param {number} direction 1 for next, -1 for prev
 * @param {boolean} loop
 * @returns {number}
 */
export function calculateNextIndex(currentIndex, totalSlides, direction = 1, loop = true) {
  if (totalSlides <= 0) return 0;
  const next = currentIndex + direction;
  if (next >= totalSlides) {
    return loop ? 0 : totalSlides - 1;
  }
  if (next < 0) {
    return loop ? totalSlides - 1 : 0;
  }
  return next;
}

/**
 * Validates a slide definition object.
 *
 * @param {any} slide
 * @returns {boolean}
 */
export function isValidSlide(slide) {
  if (typeof slide !== 'object' || slide === null) return false;
  const hasImagePath = typeof slide.image_path === 'string' && slide.image_path.trim() !== '';
  if (!hasImagePath) return false;
  if (slide.title !== undefined && (typeof slide.title !== 'string' || slide.title.trim() === '')) {
    return false;
  }
  return true;
}

export class HeroCarousel {
  /**
   * @param {HTMLElement} element
   * @param {object} [options]
   */
  constructor(element, options = {}) {
    if (!element) return;
    this.container = element;
    this.slides = Array.from(element.querySelectorAll('[data-carousel-slide]'));
    this.dots = Array.from(element.querySelectorAll('[data-carousel-dot]'));
    this.prevBtn = element.querySelector('[data-carousel-prev]');
    this.nextBtn = element.querySelector('[data-carousel-next]');

    if (this.slides.length === 0) return;

    this.currentIndex = 0;
    const rawInterval = parseInt(element.dataset.interval || options.interval || '5000', 10);
    this.interval = Number.isFinite(rawInterval) && rawInterval >= 1000 ? rawInterval : 5000;
    const rawDuration = parseInt(element.dataset.transitionDuration || options.transitionDuration || '700', 10);
    this.transitionDuration = Number.isFinite(rawDuration) && rawDuration >= 200 ? rawDuration : 700;
    this.transitionEffect = element.dataset.transitionEffect || options.transitionEffect || 'slide';
    this.autoplayEnabled = element.dataset.autoplay !== 'false' && options.autoplay !== false;

    this.timer = null;
    this.isHovered = false;
    this.isFocused = false;
    this.isTransitioning = false;
    this.transitionTimeout = null;
    this.activeTransitionCleanup = null;

    // Touch tracking
    this.touchStartX = 0;
    this.touchStartY = 0;
    this.touchThreshold = 40;

    // Check prefers-reduced-motion and react to live changes
    this.reducedMotionQuery = window.matchMedia('(prefers-reduced-motion: reduce)');
    this.reducedMotion = this.reducedMotionQuery.matches;
    this.handleReducedMotionChange = (e) => {
      this.reducedMotion = e.matches;
      if (this.reducedMotion) {
        this.pause();
        this.finishActiveTransition();
      } else {
        this.checkAndResume();
      }
    };
    if (typeof this.reducedMotionQuery.addEventListener === 'function') {
      this.reducedMotionQuery.addEventListener('change', this.handleReducedMotionChange);
    }

    this.init();
  }

  init() {
    const activeIndex = this.slides.findIndex((s) => s.classList.contains('is-active'));
    this.currentIndex = activeIndex >= 0 ? activeIndex : 0;

    this.slides.forEach((slide, idx) => {
      slide.style.transition = '';
      slide.style.clipPath = '';
      if (idx === this.currentIndex) {
        slide.classList.add('is-active');
        slide.setAttribute('aria-hidden', 'false');
        slide.removeAttribute('hidden');
        slide.style.zIndex = '1';
        slide.style.opacity = '1';
        slide.style.visibility = 'visible';
        slide.style.transform = 'translate3d(0, 0, 0)';
      } else {
        slide.classList.remove('is-active');
        slide.setAttribute('aria-hidden', 'true');
        slide.setAttribute('hidden', '');
        slide.style.zIndex = '0';
        slide.style.opacity = '0';
        slide.style.visibility = 'hidden';
        slide.style.transform = 'translate3d(0, 0, 0)';
      }
    });

    this.updateDots();

    if (this.prevBtn) {
      this.handlePrevClick = (e) => {
        e.preventDefault();
        e.stopPropagation();
        this.prev();
        this.resetAutoplay();
      };
      this.prevBtn.addEventListener('click', this.handlePrevClick);
    }

    if (this.nextBtn) {
      this.handleNextClick = (e) => {
        e.preventDefault();
        e.stopPropagation();
        this.next();
        this.resetAutoplay();
      };
      this.nextBtn.addEventListener('click', this.handleNextClick);
    }

    this.dotClickHandlers = [];
    this.dots.forEach((dot, index) => {
      const handler = (e) => {
        e.preventDefault();
        e.stopPropagation();
        if (index === this.currentIndex) return;
        const direction = index > this.currentIndex ? 1 : -1;
        this.goTo(index, direction);
        this.resetAutoplay();
      };
      dot.addEventListener('click', handler);
      this.dotClickHandlers.push({ dot, handler });
    });

    this.handleMouseEnter = () => {
      this.isHovered = true;
      this.pause();
    };
    this.handleMouseLeave = () => {
      this.isHovered = false;
      this.checkAndResume();
    };
    this.container.addEventListener('mouseenter', this.handleMouseEnter);
    this.container.addEventListener('mouseleave', this.handleMouseLeave);

    this.handleFocusIn = () => {
      this.isFocused = true;
      this.pause();
    };
    this.handleFocusOut = (e) => {
      if (!this.container.contains(e.relatedTarget)) {
        this.isFocused = false;
        this.checkAndResume();
      }
    };
    this.container.addEventListener('focusin', this.handleFocusIn);
    this.container.addEventListener('focusout', this.handleFocusOut);

    this.handleVisibilityChange = () => {
      if (document.visibilityState === 'hidden') {
        this.pause();
      } else {
        this.checkAndResume();
      }
    };
    document.addEventListener('visibilitychange', this.handleVisibilityChange);

    this.handleKeyDown = (e) => {
      if (e.key === 'ArrowLeft') {
        e.preventDefault();
        this.prev();
        this.resetAutoplay();
      } else if (e.key === 'ArrowRight') {
        e.preventDefault();
        this.next();
        this.resetAutoplay();
      }
    };
    this.container.addEventListener('keydown', this.handleKeyDown);

    this.handleTouchStart = (e) => {
      if (!e.touches || e.touches.length === 0) return;
      this.touchStartX = e.touches[0].clientX;
      this.touchStartY = e.touches[0].clientY;
      this.pause();
    };

    this.handleTouchEnd = (e) => {
      if (!e.changedTouches || e.changedTouches.length === 0) return;
      const deltaX = e.changedTouches[0].clientX - this.touchStartX;
      const deltaY = e.changedTouches[0].clientY - this.touchStartY;

      if (Math.abs(deltaX) >= this.touchThreshold && Math.abs(deltaX) > Math.abs(deltaY)) {
        if (deltaX < 0) {
          this.next();
        } else {
          this.prev();
        }
        this.resetAutoplay();
      } else {
        this.checkAndResume();
      }
    };

    this.container.addEventListener('touchstart', this.handleTouchStart, { passive: true });
    this.container.addEventListener('touchend', this.handleTouchEnd, { passive: true });

    if (this.autoplayEnabled && !this.reducedMotion) {
      this.start();
    }
  }

  /**
   * Immediately finalizes any active transition so rapid clicks never get stuck or flicker.
   */
  finishActiveTransition() {
    if (typeof this.activeTransitionCleanup === 'function') {
      this.activeTransitionCleanup();
    }
  }

  /**
   * Navigates to a specific slide index with smooth horizontal slide animation.
   *
   * @param {number} targetIndex
   * @param {number} [direction=1] 1 for forward, -1 for backward
   */
  goTo(targetIndex, direction = 1) {
    if (this.isTransitioning) {
      this.finishActiveTransition();
    }
    if (targetIndex < 0 || targetIndex >= this.slides.length) return;
    if (targetIndex === this.currentIndex) return;

    const outgoingIndex = this.currentIndex;
    const incomingIndex = targetIndex;
    const outgoingSlide = this.slides[outgoingIndex];
    const incomingSlide = this.slides[incomingIndex];

    this.currentIndex = incomingIndex;
    this.updateDots();

    if (this.reducedMotion) {
      outgoingSlide.classList.remove('is-active');
      outgoingSlide.setAttribute('aria-hidden', 'true');
      outgoingSlide.setAttribute('hidden', '');
      outgoingSlide.style.zIndex = '0';
      outgoingSlide.style.opacity = '0';
      outgoingSlide.style.visibility = 'hidden';
      outgoingSlide.style.transform = 'translate3d(0, 0, 0)';

      incomingSlide.classList.add('is-active');
      incomingSlide.setAttribute('aria-hidden', 'false');
      incomingSlide.removeAttribute('hidden');
      incomingSlide.style.zIndex = '1';
      incomingSlide.style.opacity = '1';
      incomingSlide.style.visibility = 'visible';
      incomingSlide.style.transform = 'translate3d(0, 0, 0)';
      return;
    }

    this.isTransitioning = true;
    const easing = 'cubic-bezier(0.22, 1, 0.36, 1)';
    const useWipe = this.transitionEffect === 'wipe';
    const useFade = this.transitionEffect === 'fade';

    // Prepare outgoing slide at z-index 1
    outgoingSlide.removeAttribute('hidden');
    outgoingSlide.style.zIndex = '1';
    outgoingSlide.style.opacity = '1';
    outgoingSlide.style.visibility = 'visible';
    outgoingSlide.style.transition = 'none';
    outgoingSlide.style.transform = 'translate3d(0, 0, 0)';
    outgoingSlide.style.clipPath = '';

    // Prepare incoming slide at z-index 2
    incomingSlide.removeAttribute('hidden');
    incomingSlide.setAttribute('aria-hidden', 'false');
    incomingSlide.style.zIndex = '2';
    incomingSlide.style.visibility = 'visible';
    incomingSlide.style.transition = 'none';
    incomingSlide.style.clipPath = '';

    if (useWipe) {
      incomingSlide.style.opacity = '1';
      incomingSlide.style.transform = 'translate3d(0, 0, 0)';
      incomingSlide.style.clipPath = direction > 0 ? 'inset(0 0 0 100%)' : 'inset(0 100% 0 0)';
    } else if (useFade) {
      incomingSlide.style.opacity = '0';
      incomingSlide.style.transform = 'translate3d(0, 0, 0)';
    } else {
      // Smooth horizontal slide: incoming enters from +/-100% while outgoing glides to -/+100%
      incomingSlide.style.opacity = '1';
      incomingSlide.style.transform = direction > 0 ? 'translate3d(100%, 0, 0)' : 'translate3d(-100%, 0, 0)';
    }

    // Force reflow to commit start coordinates cleanly
    void incomingSlide.offsetWidth;

    if (useWipe) {
      incomingSlide.style.transition = `clip-path ${this.transitionDuration}ms ${easing}`;
      incomingSlide.style.clipPath = 'inset(0 0 0 0)';
    } else if (useFade) {
      incomingSlide.style.transition = `opacity ${this.transitionDuration}ms ease`;
      incomingSlide.style.opacity = '1';
    } else {
      outgoingSlide.style.transition = `transform ${this.transitionDuration}ms ${easing}`;
      incomingSlide.style.transition = `transform ${this.transitionDuration}ms ${easing}`;
      outgoingSlide.style.transform = direction > 0 ? 'translate3d(-100%, 0, 0)' : 'translate3d(100%, 0, 0)';
      incomingSlide.style.transform = 'translate3d(0, 0, 0)';
    }

    const onTransitionEnd = (e) => {
      if (e.target === incomingSlide) {
        cleanup();
      }
    };

    const cleanup = () => {
      if (this.transitionTimeout) {
        clearTimeout(this.transitionTimeout);
        this.transitionTimeout = null;
      }
      incomingSlide.removeEventListener('transitionend', onTransitionEnd);
      this.activeTransitionCleanup = null;

      outgoingSlide.classList.remove('is-active');
      outgoingSlide.setAttribute('aria-hidden', 'true');
      outgoingSlide.setAttribute('hidden', '');
      outgoingSlide.style.zIndex = '0';
      outgoingSlide.style.opacity = '0';
      outgoingSlide.style.visibility = 'hidden';
      outgoingSlide.style.transition = '';
      outgoingSlide.style.transform = 'translate3d(0, 0, 0)';
      outgoingSlide.style.clipPath = '';

      incomingSlide.classList.add('is-active');
      incomingSlide.setAttribute('aria-hidden', 'false');
      incomingSlide.removeAttribute('hidden');
      incomingSlide.style.zIndex = '1';
      incomingSlide.style.opacity = '1';
      incomingSlide.style.visibility = 'visible';
      incomingSlide.style.transition = '';
      incomingSlide.style.transform = 'translate3d(0, 0, 0)';
      incomingSlide.style.clipPath = '';

      this.isTransitioning = false;
    };

    this.activeTransitionCleanup = cleanup;
    incomingSlide.addEventListener('transitionend', onTransitionEnd);
    this.transitionTimeout = setTimeout(cleanup, this.transitionDuration + 60);
  }

  next() {
    const nextIndex = calculateNextIndex(this.currentIndex, this.slides.length, 1, true);
    this.goTo(nextIndex, 1);
  }

  prev() {
    const prevIndex = calculateNextIndex(this.currentIndex, this.slides.length, -1, true);
    this.goTo(prevIndex, -1);
  }

  start() {
    this.pause();
    if (this.autoplayEnabled && !this.reducedMotion && this.slides.length > 1) {
      this.timer = window.setInterval(() => {
        if (!this.isTransitioning && !this.isHovered && !this.isFocused && document.visibilityState === 'visible') {
          this.next();
        }
      }, this.interval);
    }
  }

  pause() {
    if (this.timer) {
      clearInterval(this.timer);
      this.timer = null;
    }
  }

  resetAutoplay() {
    this.pause();
    if (!this.isHovered && !this.isFocused && document.visibilityState === 'visible') {
      this.start();
    }
  }

  checkAndResume() {
    if (!this.isHovered && !this.isFocused && document.visibilityState === 'visible') {
      this.start();
    }
  }

  updateDots() {
    this.dots.forEach((dot, idx) => {
      const isActive = idx === this.currentIndex;
      dot.classList.toggle('is-active', isActive);
      dot.setAttribute('aria-selected', isActive ? 'true' : 'false');
      dot.setAttribute('tabindex', isActive ? '0' : '-1');
    });
  }

  destroy() {
    this.pause();
    this.finishActiveTransition();

    if (this.nextBtn && this.handleNextClick) {
      this.nextBtn.removeEventListener('click', this.handleNextClick);
    }
    if (this.prevBtn && this.handlePrevClick) {
      this.prevBtn.removeEventListener('click', this.handlePrevClick);
    }
    if (this.dotClickHandlers) {
      this.dotClickHandlers.forEach(({ dot, handler }) => {
        dot.removeEventListener('click', handler);
      });
    }

    this.container.removeEventListener('mouseenter', this.handleMouseEnter);
    this.container.removeEventListener('mouseleave', this.handleMouseLeave);
    this.container.removeEventListener('focusin', this.handleFocusIn);
    this.container.removeEventListener('focusout', this.handleFocusOut);
    document.removeEventListener('visibilitychange', this.handleVisibilityChange);
    this.container.removeEventListener('keydown', this.handleKeyDown);
    this.container.removeEventListener('touchstart', this.handleTouchStart);
    this.container.removeEventListener('touchend', this.handleTouchEnd);
    if (this.reducedMotionQuery && this.handleReducedMotionChange && typeof this.reducedMotionQuery.removeEventListener === 'function') {
      this.reducedMotionQuery.removeEventListener('change', this.handleReducedMotionChange);
    }
    delete this.container.dataset.dgmCarouselInit;
  }
}

/**
 * Initializes all hero carousels found on the page.
 * @returns {HeroCarousel[]}
 */
export function initCarousel() {
  const elements = document.querySelectorAll('[data-carousel]');
  const instances = [];
  elements.forEach((el) => {
    if (el.dataset.dgmCarouselInit === 'true') return;
    el.dataset.dgmCarouselInit = 'true';
    instances.push(new HeroCarousel(el));
  });
  return instances;
}
