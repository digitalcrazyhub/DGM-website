import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { buildProject } from '../helpers/build-project.mjs';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const PROJECT_ROOT = path.resolve(__dirname, '../..');
const ASSETS_DIR = path.join(PROJECT_ROOT, 'assets');
const DIST_DIR = path.join(PROJECT_ROOT, 'dist');

function cssFiles(directory, base = directory) {
  return fs.readdirSync(directory, { withFileTypes: true }).flatMap((entry) => {
    const full = path.join(directory, entry.name);
    if (entry.isDirectory()) return cssFiles(full, base);
    return entry.isFile() && entry.name.endsWith('.css')
      ? [path.relative(base, full).replace(/\\/g, '/')]
      : [];
  }).sort();
}

test('assets/css is the single CSS source and the flat build copies it without fixtures', () => {
  buildProject({ projectRoot: PROJECT_ROOT, outputDir: 'dist' });
  const sourceDir = path.join(ASSETS_DIR, 'css');
  const outputDir = path.join(DIST_DIR, 'assets', 'css');
  const sourceFiles = cssFiles(sourceDir);
  const outputFiles = cssFiles(outputDir);

  assert.ok(sourceFiles.includes('root.css'));
  assert.ok(sourceFiles.includes('global.css'));
  assert.ok(sourceFiles.includes('components.css'));
  assert.equal(sourceFiles.includes('fixture-preview.css'), false);
  assert.deepEqual(outputFiles, sourceFiles);
  for (const file of sourceFiles) {
    assert.equal(
      fs.readFileSync(path.join(outputDir, file), 'utf8'),
      fs.readFileSync(path.join(sourceDir, file), 'utf8'),
      `Build output differs for assets/css/${file}`,
    );
  }
});

test('homepage carousel code stays page-specific and all public pages use the centralized asset paths', () => {
  const mainJs = fs.readFileSync(path.join(ASSETS_DIR, 'js', 'main.js'), 'utf8');
  const homeJs = fs.readFileSync(path.join(ASSETS_DIR, 'js', 'pages', 'home.js'), 'utf8');
  assert.doesNotMatch(mainJs, /carousel/i);
  assert.match(homeJs, /initCarousel/);

  buildProject({ projectRoot: PROJECT_ROOT, outputDir: 'dist' });
  const pageNames = fs.readdirSync(DIST_DIR).filter((name) => name.endsWith('.html')).sort();
  const sourcePages = fs.readdirSync(PROJECT_ROOT).filter((name) => name.endsWith('.html')).sort();
  assert.deepEqual(pageNames, sourcePages);
  for (const page of pageNames) {
    const html = fs.readFileSync(path.join(DIST_DIR, page), 'utf8');
    assert.match(html, /href="assets\/css\/root\.css"/);
    assert.match(html, /href="assets\/css\/global\.css"/);
    assert.match(html, /href="assets\/css\/components\.css"/);
    assert.doesNotMatch(html, /(?:href|src)="\/(?:assets|css|js)\//);
    if (page === 'index.html') assert.match(html, /src="assets\/js\/pages\/home\.js"/);
    else assert.doesNotMatch(html, /assets\/js\/(?:pages\/home|modules\/carousel)\.js/);
  }
});

test('shared components and existing brand assets remain centralized', () => {
  for (const name of ['header.html', 'footer.html', 'global-cta.html', 'inner-banner.html', 'inner-banner-service.html', 'breadcrumb.html', 'head-base.html']) {
    assert.ok(fs.existsSync(path.join(PROJECT_ROOT, 'components', name)));
  }
  assert.ok(fs.existsSync(path.join(ASSETS_DIR, 'images', 'brand', 'DGM Logo.png')));
  for (let index = 1; index <= 5; index += 1) {
    assert.ok(fs.existsSync(path.join(ASSETS_DIR, 'images', 'hero', `herobanner${index}.png`)));
  }
  assert.ok(fs.existsSync(path.join(ASSETS_DIR, 'icons')));
});

test('Apache allows public component fragments while blocking private application source', () => {
  const apacheConfig = fs.readFileSync(path.join(PROJECT_ROOT, '.htaccess'), 'utf8');
  const protectedDirectoryRule = apacheConfig.match(
    /^\s*RewriteRule\s+\^\(\?:([^)]+)\)\(\?:\/\|\$\)\s+-\s+\[F,L,NC\]\s*$/m,
  );

  assert.ok(protectedDirectoryRule, 'Expected a private-directory protection rule.');
  const protectedDirectories = protectedDirectoryRule[1].split('|');
  assert.ok(protectedDirectories.includes('backend'));
  assert.ok(!protectedDirectories.includes('components'));
});
