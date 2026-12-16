import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

import { buildProject } from '../helpers/build-project.mjs';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const PROJECT_ROOT = path.resolve(__dirname, '../..');
const DIST_ROOT = path.join(PROJECT_ROOT, 'dist');

function walkHtml(dir, base = dir) {
  const out = [];
  if (!fs.existsSync(dir)) return out;
  for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
    const abs = path.join(dir, entry.name);
    if (entry.isDirectory()) {
      out.push(...walkHtml(abs, base));
    } else if (entry.name.endsWith('.html')) {
      out.push(path.relative(PROJECT_ROOT, abs).replace(/\\/g, '/'));
    }
  }
  return out.sort();
}

test('all admin, account, and auth HTML shells enforce CSP, Nunito, valid module links, and noindex', () => {
  buildProject({ projectRoot: PROJECT_ROOT, outputDir: 'dist' });

  const adminPages = [
    ...walkHtml(path.join(PROJECT_ROOT, 'admin')),
    ...walkHtml(path.join(PROJECT_ROOT, 'account')),
    ...walkHtml(path.join(PROJECT_ROOT, 'auth')),
  ].sort();

  assert.equal(adminPages.length, 20, `Expected 20 admin/account/auth HTML pages, found ${adminPages.length}`);

  for (const rel of adminPages) {
    const html = fs.readFileSync(path.join(DIST_ROOT, rel), 'utf8');
    assert.match(html, /<meta name="robots" content="noindex, nofollow">/, `${rel} missing noindex`);
    assert.doesNotMatch(html, /\sstyle\s*=/i, `${rel} must not contain inline style attributes under strict CSP`);

    const inlineScripts = [...html.matchAll(/<script\b(?![^>]*\bsrc=)[^>]*>/gi)];
    assert.equal(inlineScripts.length, 0, `${rel} must not contain inline <script> tags`);

    if (rel === 'admin/index.html') {
      assert.match(html, /<meta http-equiv="refresh" content="0; url=dashboard\.html">/);
      continue;
    }

    const expectedPrefix = rel.split('/').length - 1 >= 2 ? '../../' : '../';
    assert.match(html, /family=Nunito:wght@400;500;600;700;800;900/, `${rel} must load Nunito font`);
    assert.match(html, new RegExp(`href="${expectedPrefix.replace(/\./g, '\\.')}assets/css/root\\.css"`), `${rel} must load depth-relative root.css`);
    assert.match(html, new RegExp(`href="${expectedPrefix.replace(/\./g, '\\.')}assets/css/global\\.css"`), `${rel} must load depth-relative global.css`);
    assert.match(html, new RegExp(`href="${expectedPrefix.replace(/\./g, '\\.')}assets/css/admin\\.css"`), `${rel} must load depth-relative admin.css`);
    assert.match(html, new RegExp(`href="${expectedPrefix.replace(/\./g, '\\.')}favicon\\.ico"`), `${rel} must load depth-relative favicon.ico`);

    const moduleScripts = [...html.matchAll(/<script\s+type="module"\s+src="([^"]+)"/g)];
    assert.ok(moduleScripts.length >= 1, `${rel} must load an ES module under assets/js/admin/`);
    for (const [, src] of moduleScripts) {
      assert.ok(src.startsWith(`${expectedPrefix}assets/js/admin/`), `${rel} script must use depth-relative ${expectedPrefix}assets/js/admin/: ${src}`);
      const resolvedDistFile = path.resolve(DIST_ROOT, path.dirname(rel), src);
      assert.ok(fs.existsSync(resolvedDistFile), `${rel} points to missing built JS module: ${src}`);
    }
  }
});

test('all admin JS modules use Vanilla ES6+ only, zero localStorage DB bypasses, valid Lucide symbols, and existing internal links', () => {
  buildProject({ projectRoot: PROJECT_ROOT, outputDir: 'dist' });

  const spriteSvg = fs.readFileSync(path.join(PROJECT_ROOT, 'assets', 'icons', 'lucide-sprite.svg'), 'utf8');
  const validSymbols = new Set([...spriteSvg.matchAll(/<symbol\s+id="([^"]+)"/g)].map((m) => m[1]));

  const jsDir = path.join(PROJECT_ROOT, 'assets', 'js', 'admin');
  const jsFiles = fs.readdirSync(jsDir).filter((f) => f.endsWith('.js')).sort();
  assert.equal(jsFiles.length, 18, `Expected 18 admin JS modules, found ${jsFiles.length}: ${jsFiles.join(', ')}`);

  for (const file of jsFiles) {
    const src = fs.readFileSync(path.join(jsDir, file), 'utf8');
    assert.doesNotMatch(
      src,
      /from\s+['"](?:react|vue|svelte|@angular|bootstrap|tailwindcss)['"]/i,
      `${file} must not import external JS frameworks`,
    );
    assert.doesNotMatch(src, /localStorage\.(?:getItem|setItem|removeItem)/, `${file} must not persist CMS/admin state in localStorage`);
    assert.doesNotMatch(src, /\/api\/v1\/admin\/users/i, `${file} must not reference non-existent /admin/users endpoints`);
    assert.doesNotMatch(src, /\bstyle\s*=\s*"/i, `${file} must not emit inline style="..." HTML attributes`);

    for (const [, symbolId] of src.matchAll(/lucide-sprite\.svg#([a-z0-9-]+)/gi)) {
      assert.ok(validSymbols.has(symbolId), `${file} references missing Lucide sprite symbol #${symbolId}`);
    }

    for (const [, href] of src.matchAll(/['"](\/(?:admin|account|auth)\/[a-z0-9/_-]+\.html)/gi)) {
      const targetRel = href.replace(/^\//, '');
      assert.ok(fs.existsSync(path.join(DIST_ROOT, targetRel)), `${file} links to missing page ${href}`);
    }
  }
});
