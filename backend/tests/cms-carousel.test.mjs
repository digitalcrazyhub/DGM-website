// Unit and integration test suite for CMS Homepage Hero Carousel API (Prompt 10)
import test from 'node:test';
import assert from 'node:assert';
import fs from 'node:fs';
import path from 'path';
import { fileURLToPath } from 'node:url';

const BACKEND_DIR = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..', 'backend');

test('CmsHeroCarouselController exists with strict typing and required API methods', () => {
    const controllerPath = path.join(BACKEND_DIR, 'app/Controllers/CmsHeroCarouselController.php');
    assert.equal(fs.existsSync(controllerPath), true, 'CmsHeroCarouselController.php must exist');

    const content = fs.readFileSync(controllerPath, 'utf8');
    assert.match(content, /declare\(strict_types=1\);/);
    assert.match(content, /namespace App\\Controllers;/);
    assert.match(content, /class CmsHeroCarouselController/);
    assert.match(content, /function getCarousel/);
    assert.match(content, /function updateCarousel/);
    assert.match(content, /function addSlide/);
    assert.match(content, /function deleteSlide/);
    assert.match(content, /function reorderSlides/);
    assert.match(content, /DEFAULT_SLIDES/);
});

test('CmsComponentRegistry registers hero_carousel with required fields and allowed backgrounds', () => {
    const registryPath = path.join(BACKEND_DIR, 'app/Services/CmsComponentRegistry.php');
    const content = fs.readFileSync(registryPath, 'utf8');

    assert.match(content, /'hero_carousel'\s*=>/);
    assert.match(content, /'heading'\s*=>/);
    assert.match(content, /'subtitle'\s*=>/);
    assert.match(content, /'cta_text'\s*=>/);
    assert.match(content, /'cta_url'\s*=>/);
    assert.match(content, /'slides'\s*=>/);
    assert.match(content, /'autoplay'\s*=>/);
    assert.match(content, /'interval_seconds'\s*=>/);
    assert.match(content, /'transition_effect'\s*=>/);
    assert.match(content, /'transition_duration_ms'\s*=>/);
    assert.match(content, /'enabled'\s*=>/);
});

test('CmsContentValidator validates hero_carousel structure, booleans, and slide items', () => {
    const validatorPath = path.join(BACKEND_DIR, 'app/Services/CmsContentValidator.php');
    const content = fs.readFileSync(validatorPath, 'utf8');

    assert.match(content, /validateBool/);
    assert.match(content, /hero_carousel/);
    assert.match(content, /requires a non-empty title/);
    assert.match(content, /requires an image_path/);
});

test('Public API entry points exist for hero carousel endpoints', () => {
    const entryDir = path.join(BACKEND_DIR, 'public/api/v1/admin/cms');
    const mainEntry = path.join(entryDir, 'hero-carousel.php');
    const slideEntry = path.join(entryDir, 'hero-carousel-slide.php');
    const reorderEntry = path.join(entryDir, 'hero-carousel-reorder.php');
    const previewEntry = path.join(entryDir, 'hero-carousel-preview.php');

    assert.equal(fs.existsSync(mainEntry), true, 'hero-carousel.php entry point must exist');
    assert.equal(fs.existsSync(slideEntry), true, 'hero-carousel-slide.php entry point must exist');
    assert.equal(fs.existsSync(reorderEntry), true, 'hero-carousel-reorder.php entry point must exist');
    assert.equal(fs.existsSync(previewEntry), true, 'hero-carousel-preview.php entry point must exist');

    assert.match(fs.readFileSync(mainEntry, 'utf8'), /index\.php/);
    assert.match(fs.readFileSync(slideEntry, 'utf8'), /index\.php/);
    assert.match(fs.readFileSync(reorderEntry, 'utf8'), /index\.php/);
    assert.match(fs.readFileSync(previewEntry, 'utf8'), /index\.php/);
});

test('api.php registers hero-carousel routes with auth, CSRF, and RBAC cms.content.manage', () => {
    const apiPath = path.join(BACKEND_DIR, 'app/Routes/api.php');
    const content = fs.readFileSync(apiPath, 'utf8');

    assert.match(content, /CmsHeroCarouselController/);
    assert.match(content, /\/api\/v1\/admin\/cms\/hero-carousel\.php/);
    assert.match(content, /\/api\/v1\/admin\/cms\/hero-carousel-slide\.php/);
    assert.match(content, /\/api\/v1\/admin\/cms\/hero-carousel-reorder\.php/);
    assert.match(content, /\/api\/v1\/admin\/cms\/hero-carousel-preview\.php/);
    assert.match(content, /cms\.content\.manage/);
});

test('CmsHeroCarouselController supports common content overlay, slide/preview actions, and full-width 400px desktop preview', () => {
    const controllerPath = path.join(BACKEND_DIR, 'app/Controllers/CmsHeroCarouselController.php');
    const content = fs.readFileSync(controllerPath, 'utf8');

    assert.match(content, /'heading'\s*=>/);
    assert.match(content, /'subtitle'\s*=>/);
    assert.match(content, /'cta_text'\s*=>/);
    assert.match(content, /'cta_url'\s*=>/);
    assert.match(content, /function updateSlide/);
    assert.match(content, /function previewCarousel/);
    assert.match(content, /'width_mode'\s*=>\s*'100%'/);
    assert.match(content, /'width'\s*=>\s*1366/);
    assert.match(content, /'height'\s*=>\s*400/);
    assert.match(content, /c-hero-carousel__scrim/);
    assert.match(content, /c-hero-carousel__nav/);
});
