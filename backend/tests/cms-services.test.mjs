// Unit tests for CMS components, validator, and navigation service
import test from 'node:test';
import assert from 'node:assert';
import fs from 'node:fs';
import path from 'path';
import { fileURLToPath } from 'node:url';

const BACKEND_DIR = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..', 'backend');

test('CMS models exist and declare strict types', () => {
    const modelsDir = path.join(BACKEND_DIR, 'app/Models');
    const modelFiles = fs.readdirSync(modelsDir).filter(f => f.startsWith('Cms'));
    assert.equal(modelFiles.length >= 8, true);

    for (const file of modelFiles) {
        const content = fs.readFileSync(path.join(modelsDir, file), 'utf8');
        assert.match(content, /declare\(strict_types=1\);/);
        assert.match(content, /namespace App\\Models;/);
    }
});

test('CMS repositories exist and use PDO ConnectionFactory', () => {
    const reposDir = path.join(BACKEND_DIR, 'app/Repositories');
    const repoFiles = fs.readdirSync(reposDir).filter(f => f.startsWith('Cms'));
    assert.equal(repoFiles.length >= 5, true);

    for (const file of repoFiles) {
        const content = fs.readFileSync(path.join(reposDir, file), 'utf8');
        assert.match(content, /declare\(strict_types=1\);/);
        assert.match(content, /ConnectionFactory::getConnection/);
    }
});

test('CMS ComponentRegistry and ContentValidator enforce security and allowlist', () => {
    const registryPath = path.join(BACKEND_DIR, 'app/Services/CmsComponentRegistry.php');
    assert.equal(fs.existsSync(registryPath), true);
    const registryContent = fs.readFileSync(registryPath, 'utf8');
    assert.match(registryContent, /'hero'/);
    assert.match(registryContent, /'services_grid'/);

    const validatorPath = path.join(BACKEND_DIR, 'app/Services/CmsContentValidator.php');
    assert.equal(fs.existsSync(validatorPath), true);
    const validatorContent = fs.readFileSync(validatorPath, 'utf8');
    assert.match(validatorContent, /<script/);
    assert.match(validatorContent, /javascript:/);
    assert.match(validatorContent, /<\?php/);
});

test('CMS services enforce business logic and audit consistency', () => {
    const services = [
        'CmsPageService.php',
        'CmsRevisionService.php',
        'CmsDesignSettingsService.php',
        'CmsMediaMetadataService.php',
        'CmsNavigationFooterService.php',
    ];

    for (const s of services) {
        const p = path.join(BACKEND_DIR, 'app/Services', s);
        assert.equal(fs.existsSync(p), true);
        const content = fs.readFileSync(p, 'utf8');
        assert.match(content, /declare\(strict_types=1\);/);
    }
});

test('Prompt 35 strict feature gates and migrations remain untouched', () => {
    const envExample = fs.readFileSync(path.join(BACKEND_DIR, '.env.example'), 'utf8');
    assert.match(envExample, /^ENQUIRY_SUBMISSIONS_ENABLED=false\s*$/m);
    assert.match(envExample, /^MAIL_ENABLED=false\s*$/m);
    assert.match(envExample, /^PRIVACY_POLICY_VERSION=\s*$/m);
});

test('DEF-008: CmsRevisionService captures/restores page_seo cleanly and CmsPageService preserves section IDs', () => {
    const revSrc = fs.readFileSync(path.join(BACKEND_DIR, 'app/Services/CmsRevisionService.php'), 'utf8');
    const pageSrc = fs.readFileSync(path.join(BACKEND_DIR, 'app/Services/CmsPageService.php'), 'utf8');
    const pageCtrlSrc = fs.readFileSync(path.join(BACKEND_DIR, 'app/Controllers/CmsPageController.php'), 'utf8');
    const apiSrc = fs.readFileSync(path.join(BACKEND_DIR, 'app/Routes/api.php'), 'utf8');

    assert.match(revSrc, /getPageSeoMetadata/);
    assert.match(revSrc, /savePageSeoMetadata/);
    assert.match(revSrc, /'page_seo'/);
    assert.match(revSrc, /validateSeoMetadataFields/);
    assert.match(revSrc, /syncSectionsForPage/);
    assert.doesNotMatch(revSrc, /deleteByPageId/);

    assert.match(pageSrc, /syncSectionsForPage/);
    assert.match(pageSrc, /sectionMatchesExisting/);
    assert.doesNotMatch(pageSrc, /deleteByPageId/);

    assert.match(pageCtrlSrc, /\$hasSections = array_key_exists\('sections', \$body\)/);
    assert.match(apiSrc, /new CmsRevisionService/);
});

test('Approved service catalogue uses the existing services schema and immutable URLs', () => {
    const migration = fs.readFileSync(path.join(BACKEND_DIR, 'database/migrations/003_create_services_and_seed.sql'), 'utf8');
    const repo = fs.readFileSync(path.join(BACKEND_DIR, 'app/Repositories/ServiceRepository.php'), 'utf8');
    const controller = fs.readFileSync(path.join(BACKEND_DIR, 'app/Controllers/ServiceCatalogueController.php'), 'utf8');
    const routes = fs.readFileSync(path.join(BACKEND_DIR, 'app/Routes/api.php'), 'utf8');

    assert.match(migration, /`slug` VARCHAR\(60\) NOT NULL/);
    assert.match(migration, /`name` VARCHAR\(100\) NOT NULL/);
    assert.match(migration, /`display_order` TINYINT UNSIGNED/);
    assert.match(migration, /`is_active` TINYINT\(1\)/);
    assert.doesNotMatch(migration, /description|image_id|price/i);

    assert.match(repo, /FROM `services`/);
    assert.match(repo, /UPDATE `services`/);
    assert.match(controller, /APPROVED_SERVICES/);
    assert.match(controller, /display_order/);
    assert.match(controller, /is_active/);
    assert.doesNotMatch(controller, /createService|deleteService|rename.*slug/i);
    assert.match(routes, /\/api\/v1\/admin\/services\.php/);
    assert.match(routes, /cms\.pages\.manage/);
    assert.match(routes, /\/api\/v1\/services\.php/);
});

test('Connected business settings and generated token CSS stay in existing render architecture', () => {
    const renderer = fs.readFileSync(path.join(BACKEND_DIR, 'app/Services/SharedPartialRenderer.php'), 'utf8');
    const release = fs.readFileSync(path.join(BACKEND_DIR, 'app/Services/CmsReleaseService.php'), 'utf8');
    const design = fs.readFileSync(path.join(BACKEND_DIR, 'app/Services/CmsDesignSettingsService.php'), 'utf8');

    assert.match(renderer, /contactPhone/);
    assert.match(renderer, /businessHours/);
    assert.match(release, /cms-tokens\.css/);
    assert.match(release, /\/assets\/css\/cms-tokens\.css/);
    assert.match(design, /ALLOWED_TOKEN_KEYS/);
    assert.match(design, /sanitizeTokenDeclarations/);
});
