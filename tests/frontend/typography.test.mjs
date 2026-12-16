import test from 'node:test';
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const PROJECT_ROOT = path.resolve(__dirname, '../..');
const PUBLIC_DIR = path.join(PROJECT_ROOT, 'dist');
const PAGES_SRC_DIR = PROJECT_ROOT;

const ALL_20_PAGES = fs
  .readdirSync(PAGES_SRC_DIR)
  .filter((name) => name.endsWith('.html'))
  .sort();

function walkFiles(dir, results = []) {
  if (!fs.existsSync(dir)) return results;
  for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
    const full = path.join(dir, entry.name);
    if (entry.isDirectory()) {
      walkFiles(full, results);
    } else {
      results.push(full);
    }
  }
  return results;
}

test('all 20 public HTML pages load Nunito (400..900) with preconnect and zero obsolete font links', () => {
  const htmlFiles = ALL_20_PAGES;
  for (const file of htmlFiles) {
    const html = fs.readFileSync(path.join(PUBLIC_DIR, file), 'utf8');
    assert.match(html, /<link rel="preconnect" href="https:\/\/fonts\.googleapis\.com">/, `${file} missing googleapis preconnect`);
    assert.match(html, /<link rel="preconnect" href="https:\/\/fonts\.gstatic\.com" crossorigin>/, `${file} missing gstatic preconnect`);
    assert.match(
      html,
      /https:\/\/fonts\.googleapis\.com\/css2\?family=Nunito:wght@400;500;600;700;800;900&display=swap/,
      `${file} must load Google Fonts Nunito weights 400..900`
    );
    assert.doesNotMatch(
      html,
      /Plus\+Jakarta\+Sans|family=Inter\b|family=Poppins|family=Montserrat/i,
      `${file} must not load obsolete Google Fonts`
    );
  }

});

test('CSS tokens and global styles enforce Nunito consistently without page-level overrides', () => {
  const srcRootCss = fs.readFileSync(path.join(PROJECT_ROOT, 'assets', 'css', 'root.css'), 'utf8');
  const publicRootCss = fs.readFileSync(path.join(PUBLIC_DIR, 'assets', 'css', 'root.css'), 'utf8');
  assert.equal(publicRootCss, srcRootCss);
  assert.match(srcRootCss, /--font-family-base:\s*'Nunito',\s*system-ui,\s*-apple-system,\s*'Segoe UI',\s*Roboto,\s*sans-serif;/);
  assert.match(srcRootCss, /--font-heading:\s*var\(--font-family-base\);/);
  assert.match(srcRootCss, /--font-body:\s*var\(--font-family-base\);/);

  const globalCss = fs.readFileSync(path.join(PUBLIC_DIR, 'assets', 'css', 'global.css'), 'utf8');
  assert.match(globalCss, /html\s*\{[^}]*font-family:\s*var\(--font-body\);/s);
  assert.match(globalCss, /body\s*\{[^}]*font-family:\s*var\(--font-body\);/s);
  assert.match(globalCss, /input,\s*button,\s*textarea,\s*select,\s*optgroup\s*\{[^}]*font:\s*inherit;/s);
  assert.match(globalCss, /table,\s*th,\s*td,\s*caption,\s*legend,\s*dialog\s*\{[^}]*font-family:\s*inherit;/s);

  const allCssFiles = walkFiles(path.join(PUBLIC_DIR, 'assets', 'css')).filter((f) => f.endsWith('.css'));
  for (const cssFile of allCssFiles) {
    if (path.basename(cssFile) === 'root.css') continue;
    const css = fs.readFileSync(cssFile, 'utf8');
    const fontDecls = css.match(/font-family\s*:[^;]+;/g) || [];
    for (const decl of fontDecls) {
      assert.match(
        decl,
        /var\(--font-(?:heading|body|family-base)\)|inherit/,
        `Unexpected hardcoded font-family in ${path.relative(PROJECT_ROOT, cssFile)}: ${decl}`
      );
    }
    assert.doesNotMatch(
      css,
      /Plus Jakarta Sans|\bInter\b|\bPoppins\b|\bMontserrat\b|@font-face/i,
      `Obsolete font reference in ${path.relative(PROJECT_ROOT, cssFile)}`
    );
  }
});

test('PHP CMS preview, email template, and seed data use Nunito via shared head-base and zero unused local font files exist', () => {
  const headBase = fs.readFileSync(path.join(PROJECT_ROOT, 'components', 'head-base.html'), 'utf8');
  const cmsPreviewPhp = fs.readFileSync(path.join(PROJECT_ROOT, 'backend', 'app', 'Services', 'CmsPublishingPreviewService.php'), 'utf8');
  const sharedRendererPhp = fs.readFileSync(path.join(PROJECT_ROOT, 'backend', 'app', 'Services', 'SharedPartialRenderer.php'), 'utf8');
  const seedCmsPhp = fs.readFileSync(path.join(PROJECT_ROOT, 'backend', 'database', 'seeds', 'seed_cms.php'), 'utf8');
  const emailTemplatePhp = fs.readFileSync(path.join(PROJECT_ROOT, 'backend', 'app', 'Services', 'EnquiryEmailTemplate.php'), 'utf8');

  assert.match(headBase, /family=Nunito:wght@400;500;600;700;800;900/);
  assert.match(cmsPreviewPhp, /head-base\.html/);
  assert.match(cmsPreviewPhp, /renderSnapshotPage/);
  assert.match(sharedRendererPhp, /components/);
  const cmsTestOutput = execFileSync('php', [path.join(PROJECT_ROOT, 'backend', 'tests', 'cms-rendering.php')], {
    cwd: PROJECT_ROOT,
    encoding: 'utf8',
    windowsHide: true,
  });
  assert.match(cmsTestOutput, /CMS PHP rendering checks passed: \d+ assertions\./);

  assert.match(seedCmsPhp, /\['font_family_base',\s*"'Nunito',/);
  assert.match(emailTemplatePhp, /font-family:'Nunito',Arial,'Helvetica Neue',Helvetica,sans-serif;/);

  const fontFiles = walkFiles(PUBLIC_DIR).filter((f) => /\.(woff2?|ttf|otf|eot)$/i.test(f));
  assert.equal(fontFiles.length, 0, `Unexpected unused local font files found: ${fontFiles.join(', ')}`);
});
