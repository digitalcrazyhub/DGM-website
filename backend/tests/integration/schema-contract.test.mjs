import test from 'node:test';
import assert from 'node:assert/strict';
import { createHash } from 'node:crypto';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const project = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../../..');
const backend = path.join(project, 'backend');

function migrationColumns(filename, table) {
    const sql = fs.readFileSync(path.join(backend, 'database/migrations', filename), 'utf8');
    const definition = sql.match(new RegExp('CREATE TABLE IF NOT EXISTS `'+table+'` \\(([\\s\\S]*?)\\) ENGINE=', 'i'))?.[1];
    assert.ok(definition, `Expected ${table} definition in ${filename}`);
    return [...definition.matchAll(/^\s*`([^`]+)`\s+/gm)].map((match) => match[1]);
}

test('CMS repositories use the actual migration 010–014 column and table names', () => {
    const pages = migrationColumns('011_create_cms_pages.sql', 'cms_pages');
    const sections = migrationColumns('012_create_cms_sections.sql', 'cms_sections');
    const revisions = migrationColumns('014_create_cms_page_revisions.sql', 'cms_page_revisions');
    const media = migrationColumns('010_create_cms_media_library.sql', 'cms_media');
    const settings = migrationColumns('009_create_cms_settings_and_tokens.sql', 'cms_settings');

    assert.deepEqual(pages, ['id', 'title', 'slug', 'template', 'nav_visible', 'nav_order', 'status', 'seo_title', 'seo_description', 'og_image_id', 'created_by', 'updated_by', 'created_at', 'updated_at']);
    assert.deepEqual(sections, ['id', 'page_id', 'component_type', 'display_order', 'is_active', 'background_style', 'content_json', 'created_at', 'updated_at']);
    assert.deepEqual(revisions, ['id', 'page_id', 'snapshot_json', 'published_by', 'published_at']);
    assert.deepEqual(media, ['id', 'filename', 'original_name', 'mime_type', 'file_size', 'width', 'height', 'alt_text', 'folder', 'uploaded_by', 'created_at']);
    assert.deepEqual(settings, ['setting_key', 'setting_value', 'category', 'updated_by', 'updated_at']);

    const pageRepo = fs.readFileSync(path.join(backend, 'app/Repositories/CmsPageRepository.php'), 'utf8');
    const sectionRepo = fs.readFileSync(path.join(backend, 'app/Repositories/CmsSectionRepository.php'), 'utf8');
    const revisionRepo = fs.readFileSync(path.join(backend, 'app/Repositories/CmsRevisionRepository.php'), 'utf8');
    const mediaRepo = fs.readFileSync(path.join(backend, 'app/Repositories/CmsMediaRepository.php'), 'utf8');
    const settingsRepo = fs.readFileSync(path.join(backend, 'app/Repositories/CmsSettingsRepository.php'), 'utf8');

    assert.match(pageRepo, /`cms_pages`/);
    assert.match(pageRepo, /`og_image_id`/);
    assert.doesNotMatch(pageRepo, /`published_at`/);
    assert.doesNotMatch(sectionRepo, /`sort_order`|`section_type`|`is_enabled`|`background_variant`/);
    assert.match(sectionRepo, /`display_order`/);
    assert.match(sectionRepo, /`component_type`/);
    assert.doesNotMatch(revisionRepo, /`revision_number`/);
    assert.match(revisionRepo, /`snapshot_json`/);
    assert.match(revisionRepo, /`published_at`/);
    assert.match(mediaRepo, /`cms_media`/);
    assert.doesNotMatch(mediaRepo, /`media_library`|`media_files`/);
    assert.match(settingsRepo, /`setting_key`/);
    assert.match(settingsRepo, /'page_seo'/);
});

test('Backticked SQL identifiers in PHP persistence code exist in migrations 001–014', () => {
    const migrations = fs.readdirSync(path.join(backend, 'database/migrations')).filter((name) => /^\d{3}_.*\.sql$/.test(name)).sort();
    const schemaTables = new Set();
    const schemaColumns = new Set();
    for (const filename of migrations) {
        const sql = fs.readFileSync(path.join(backend, 'database/migrations', filename), 'utf8');
        for (const match of sql.matchAll(/CREATE TABLE IF NOT EXISTS `([^`]+)`\s*\(([\s\S]*?)\) ENGINE=/gi)) {
            schemaTables.add(match[1]);
            for (const column of match[2].matchAll(/^\s*`([^`]+)`\s+[^,\r\n]+/gm)) {
                schemaColumns.add(column[1]);
            }
        }
    }
    const knownIdentifiers = new Set([...schemaTables, ...schemaColumns]);
    const phpFiles = [];
    for (const folder of ['app', 'database']) {
        const root = path.join(backend, folder);
        const walk = (directory) => {
            for (const entry of fs.readdirSync(directory, { withFileTypes: true })) {
                const target = path.join(directory, entry.name);
                if (entry.isDirectory()) walk(target);
                else if (entry.isFile() && entry.name.endsWith('.php')) phpFiles.push(target);
            }
        };
        walk(root);
    }

    const unknown = [];
    for (const filename of phpFiles) {
        const source = fs.readFileSync(filename, 'utf8')
            .replace(/\/\*[\s\S]*?\*\//g, '')
            .replace(/^\s*\/\/.*$/gm, '')
            .replace(/\bAS\s+`[^`]+`/gi, 'AS alias');
        for (const token of source.matchAll(/`([A-Za-z_][A-Za-z0-9_]*)`/g)) {
            if (!knownIdentifiers.has(token[1])) unknown.push(`${path.relative(backend, filename)}: ${token[1]}`);
        }
    }
    assert.deepEqual(unknown, []);
});

test('CMS seed targets exactly the 20 shipped HTML pages and preserves existing CMS edits', () => {
    const seed = fs.readFileSync(path.join(backend, 'database/seeds/seed_cms.php'), 'utf8');
    const seededSlugs = [...seed.matchAll(/,\s*'([a-z0-9-]+)',\s*'(?:default|service|legal|error|debug)'\s*,\s*[01],\s*\d+\s*\]/g)].map((match) => match[1]);
    const htmlSlugs = fs.readdirSync(project).filter((name) => name.endsWith('.html')).map((name) => name === 'index.html' ? 'index' : name.slice(0, -5)).sort();

    assert.equal(seededSlugs.length, 20);
    assert.deepEqual([...seededSlugs].sort(), htmlSlugs);
    assert.doesNotMatch(seed, /foundation-preview/);
    assert.match(seed, /\$pdo->beginTransaction\(\)/);
    assert.match(seed, /\$pdo->commit\(\)/);
    assert.match(seed, /ON DUPLICATE KEY UPDATE `slug` = VALUES\(`slug`\)/);
    assert.doesNotMatch(seed, /`published_at`|`revision_number`|`sort_order`/);
});

test('Public CSP and production-only HSTS leave the API security middleware intact', () => {
    const htaccess = fs.readFileSync(path.join(project, '.htaccess'), 'utf8');
    const apiHeaders = fs.readFileSync(path.join(backend, 'app/Middleware/SecurityHeadersMiddleware.php'), 'utf8');
    const apiRoutes = fs.readFileSync(path.join(backend, 'app/Routes/api.php'), 'utf8');

    assert.ok(htaccess.includes('<FilesMatch "\\.html$">'));
    assert.match(htaccess, /Content-Security-Policy/);
    const csp = htaccess.match(/Content-Security-Policy "([^"\r\n]+)"/)?.[1] ?? '';
    assert.match(csp, /script-src 'self'/);
    assert.doesNotMatch(csp, /unsafe-inline|unsafe-eval/);
    const jsonLdPattern = /<script\b(?=[^>]*\btype\s*=\s*["']application\/ld\+json["'])[^>]*>([\s\S]*?)<\/script\s*>/gi;
    const expectedJsonLdHashes = new Set();
    for (const htmlRoot of [project, path.join(project, 'dist')]) {
        for (const filename of fs.readdirSync(htmlRoot).filter((name) => name.endsWith('.html'))) {
            const html = fs.readFileSync(path.join(htmlRoot, filename), 'utf8');
            for (const match of html.matchAll(jsonLdPattern)) {
                const hash = createHash('sha256').update(match[1], 'utf8').digest('base64');
                expectedJsonLdHashes.add(hash);
                assert.ok(csp.includes(`'sha256-${hash}'`), `CSP is missing JSON-LD hash for ${path.relative(project, path.join(htmlRoot, filename))}`);
            }
        }
    }
    const declaredCspHashes = [...new Set([...csp.matchAll(/'sha256-([^']+)'/g)].map((m) => m[1]))];
    assert.deepEqual(
        declaredCspHashes.filter((hash) => !expectedJsonLdHashes.has(hash)),
        [],
        'All CSP script-src hashes in .htaccess must match active HTML scripts (zero stale hashes)'
    );
    assert.match(htaccess, /SetEnvIfExpr.*DGM_PRODUCTION_HTTPS/);
    assert.match(htaccess, /Strict-Transport-Security "max-age=31536000" env=DGM_PRODUCTION_HTTPS/);
    assert.doesNotMatch(htaccess, /Strict-Transport-Security[^\r\n]*includeSubDomains/i);
    assert.match(apiHeaders, /default-src 'none'; frame-ancestors 'none'/);
    assert.match(apiRoutes, /new AuthMiddleware/);
    assert.match(apiRoutes, /new CsrfMiddleware/);
    assert.match(apiRoutes, /new RoleMiddleware/);

    assert.match(htaccess, /env=!DGM_PRODUCTION_HTTPS/);
    assert.match(htaccess, /upgrade-insecure-requests" env=DGM_PRODUCTION_HTTPS/);

    const seoController = fs.readFileSync(path.join(backend, 'app/Controllers/CmsSeoController.php'), 'utf8');
    const requestUtil = fs.readFileSync(path.join(backend, 'app/Utils/Request.php'), 'utf8');
    const seedCms = fs.readFileSync(path.join(backend, 'database/seeds/seed_cms.php'), 'utf8');
    assert.doesNotMatch(seoController, /adminUser\(/);
    assert.match(requestUtil, /public function queryParameters\(\): array/);
    assert.doesNotMatch(seedCms, /Managed by Certified Professionals/i);

    for (const relHtml of ['admin/dashboard.html', 'auth/login.html', 'account/profile.html', 'account/settings.html']) {
        const adminHtml = fs.readFileSync(path.join(project, relHtml), 'utf8');
        assert.match(adminHtml, /family=Nunito:wght@400;500;600;700;800;900/, `${relHtml} must load Nunito Google Fonts`);
    }

    const registeredPhpRoutes = [...new Set([...apiRoutes.matchAll(/\/api\/v1\/[A-Za-z0-9_./-]+\.php/g)].map((m) => m[0]))];
    assert.ok(registeredPhpRoutes.length >= 61);
    const expectedFrontController = path.resolve(backend, 'public/api/index.php');
    for (const routePath of registeredPhpRoutes) {
        const stubFile = path.join(backend, 'public', routePath);
        assert.equal(fs.existsSync(stubFile), true, `Missing API compatibility stub for ${routePath}`);
        const stubSrc = fs.readFileSync(stubFile, 'utf8');
        const depthMatch = stubSrc.match(/dirname\(__DIR__(?:,\s*(\d+))?\)\s*\.\s*DIRECTORY_SEPARATOR\s*\.\s*'index\.php'/);
        assert.ok(depthMatch, `Invalid require target in ${routePath}`);
        const levels = depthMatch[1] ? Number(depthMatch[1]) : 1;
        let currentDir = path.dirname(stubFile);
        for (let i = 0; i < levels; i++) currentDir = path.dirname(currentDir);
        assert.equal(path.resolve(currentDir, 'index.php'), expectedFrontController, `Wrong dirname depth in ${routePath}`);
    }
});

test('DEF-011: .htaccess and project hygiene protect root archives, prune obsolete rules, and scope caching safely', () => {
    const htaccess = fs.readFileSync(path.join(project, '.htaccess'), 'utf8');

    // Obsolete pre-flat-root names pruned while current internal roots remain blocked
    assert.doesNotMatch(htaccess, /src-templates|vite\\\.config\\\.mjs|package\(\?:-lock\)\?\\\.json/i);
    assert.match(htaccess, /RewriteRule \^\(\?:backend\|components\|docs\|scripts\|skills\|tests\)\(\?:\/\|\$\) - \[F,L,NC\]/);

    // Root ZIP / archive / dump denial enforced case-insensitively and existing rollback archives stay intact
    assert.match(htaccess, /RewriteRule \\\.\(\?:zip\|[^\]\r\n]+\)\(\?:\/\|\$\) - \[F,L,NC\]/);
    assert.match(htaccess, /<FilesMatch "\(\?i\)\\\.\(\?:zip\|[^"\r\n]+\)\$">/);
    assert.equal(fs.existsSync(path.join(project, 'DGM-flat-root-rollback-20261214.zip')), true);
    assert.equal(fs.existsSync(path.join(project, 'DGM-stack-removal-rollback-20261214.zip')), true);

    // Safe compression and non-immutable caching without breaking HTML/API freshness
    assert.match(htaccess, /<IfModule mod_deflate\.c>/);
    assert.match(htaccess, /Header set Cache-Control "no-cache, must-revalidate"/);
    assert.match(htaccess, /Header set Cache-Control "public, max-age=3600, must-revalidate"/);
    assert.match(htaccess, /Header set Cache-Control "public, max-age=604800"/);
    assert.doesNotMatch(htaccess, /Cache-Control[^\r\n]*immutable/i);
    assert.doesNotMatch(htaccess, /ExpiresByType/i);
});
