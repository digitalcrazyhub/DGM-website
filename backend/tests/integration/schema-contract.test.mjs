import test from 'node:test';
import assert from 'node:assert/strict';
import { createHash } from 'node:crypto';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const project = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../../..');
const backend = path.join(project, 'backend');

test('Backticked SQL identifiers in retained PHP persistence code exist in migrations 001–014', () => {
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

test('Public CSP and production-only HSTS leave the public API security middleware intact', () => {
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
    assert.match(htaccess, /env=!DGM_PRODUCTION_HTTPS/);
    assert.match(htaccess, /upgrade-insecure-requests" env=DGM_PRODUCTION_HTTPS/);

    assert.match(apiHeaders, /default-src 'none'; frame-ancestors 'none'/);
    assert.match(apiRoutes, /new CsrfMiddleware/);
    assert.match(apiRoutes, /new RateLimitMiddleware/);
    assert.match(apiRoutes, /new EnquiryFeatureGateMiddleware/);
    assert.doesNotMatch(apiRoutes, /\/admin\/|\/media\/serve|AuthMiddleware|RoleMiddleware/i);

    const requestUtil = fs.readFileSync(path.join(backend, 'app/Utils/Request.php'), 'utf8');
    assert.match(requestUtil, /public function queryParameters\(\): array/);

    const registeredPhpRoutes = [...new Set([...apiRoutes.matchAll(/\/api\/v1\/[A-Za-z0-9_./-]+\.php/g)].map((m) => m[0]))];
    assert.deepEqual(registeredPhpRoutes.sort(), [
        '/api/v1/csrf-token.php',
        '/api/v1/enquiries/create.php',
        '/api/v1/services.php',
    ]);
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

    assert.doesNotMatch(htaccess, /src-templates|vite\\\.config\\\.mjs|package\(\?:-lock\)\?\\\.json/i);
    assert.match(htaccess, /RewriteRule \^\(\?:backend\|database\|docs\|scripts\|skills\|tests\)\(\?:\/\|\$\) - \[F,L,NC\]/);
    assert.match(htaccess, /RewriteRule \(\?:\^\|\/\)\\\.\(\?!well-known\(\?:\/\|\$\)\) - \[F,L,NC\]/);
    assert.match(htaccess, /RewriteRule \\\.\(\?:zip\|[^\]\r\n]+\)\(\?:\/\|\$\) - \[F,L,NC\]/);
    assert.match(htaccess, /<FilesMatch "\(\?i\)\\\.\(\?:zip\|[^"\r\n]+\)\$">/);

    const gitignore = fs.readFileSync(path.join(project, '.gitignore'), 'utf8');
    assert.match(gitignore, /^\*\.zip$/m);

    assert.match(htaccess, /<IfModule mod_deflate\.c>/);
    assert.match(htaccess, /Header set Cache-Control "no-cache, must-revalidate"/);
    assert.match(htaccess, /Header set Cache-Control "public, max-age=3600, must-revalidate"/);
    assert.match(htaccess, /Header set Cache-Control "public, max-age=604800"/);
    assert.doesNotMatch(htaccess, /Cache-Control[^\r\n]*immutable/i);
    assert.doesNotMatch(htaccess, /ExpiresByType/i);
});
