import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

function isBuilt(root) {
  const outputRoot = path.join(root, 'dist');
  if (!fs.existsSync(outputRoot)) return false;
  const walk = (directory) => fs.readdirSync(directory, { withFileTypes: true }).flatMap((entry) => {
    const absolute = path.join(directory, entry.name);
    return entry.isDirectory() ? walk(absolute) : [absolute];
  });
  const files = walk(outputRoot);
  const pages = files.filter((file) => file.toLowerCase().endsWith('.html'));
  const styles = files.filter((file) => file.toLowerCase().endsWith('.css'));
  const index = path.join(outputRoot, 'index.html');
  if (!(pages.length === 40
    && styles.length === 21
    && fs.existsSync(path.join(outputRoot, 'api', 'index.php'))
    && fs.readFileSync(index, 'utf8').includes('scripts/build.php'))) return false;

  const sourceFiles = [];
  const collect = (directory) => {
    if (!fs.existsSync(directory)) return;
    for (const entry of fs.readdirSync(directory, { withFileTypes: true })) {
      const absolute = path.join(directory, entry.name);
      if (entry.isDirectory()) collect(absolute);
      else if (entry.isFile()) sourceFiles.push(absolute);
    }
  };
  for (const name of fs.readdirSync(root)) {
    const absolute = path.join(root, name);
    if (name.toLowerCase().endsWith('.html') && fs.statSync(absolute).isFile()) sourceFiles.push(absolute);
  }
  for (const directory of ['components', 'assets', 'admin', 'account', 'auth', 'api', 'backend/app/Services']) {
    collect(path.join(root, directory));
  }
  for (const file of ['scripts/build.php', '.htaccess', 'robots.txt', 'sitemap.xml', 'favicon.ico']) {
    const absolute = path.join(root, file);
    if (fs.existsSync(absolute)) sourceFiles.push(absolute);
  }
  const builtAt = fs.statSync(index).mtimeMs;
  return sourceFiles.every((file) => fs.statSync(file).mtimeMs <= builtAt);
}

function summarizeBuild(root, outputDir) {
  const outputRoot = path.resolve(root, outputDir);
  const walk = (directory, relative = '') => fs.readdirSync(directory, { withFileTypes: true }).flatMap((entry) => {
    const rel = path.join(relative, entry.name);
    const absolute = path.join(directory, entry.name);
    return entry.isDirectory() ? walk(absolute, rel) : [rel];
  });
  const files = walk(outputRoot);
  return {
    builtFiles: files.filter((file) => file.toLowerCase().endsWith('.html')).map((file) => ({
      source: file.replace(/\\/g, '/'),
      output: file.replace(/\\/g, '/'),
      kind: 'page',
    })),
    copiedStyles: files.filter((file) => file.toLowerCase().endsWith('.css')).map((file) => ({
      source: file.replace(/\\/g, '/'),
      output: file.replace(/\\/g, '/'),
    })),
  };
}

function runPhpBuild(buildScript, root, outputDir) {
  const output = execFileSync(
    'php',
    [buildScript, `--root=${root}`, `--output=${outputDir}`, '--json'],
    { cwd: root, encoding: 'utf8', windowsHide: true },
  );
  return JSON.parse(output);
}

/** Run the supported PHP CLI build; reuse a verified dist tree across test workers. */
export function buildProject({ projectRoot = path.resolve('..'), outputDir = 'dist' } = {}) {
  const resolvedRoot = path.resolve(projectRoot);
  const buildScript = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../../scripts/build.php');
  const target = path.resolve(resolvedRoot, outputDir);
  const defaultDist = path.resolve(resolvedRoot, 'dist');
  if (target !== defaultDist) return runPhpBuild(buildScript, resolvedRoot, outputDir);
  if (isBuilt(resolvedRoot)) return summarizeBuild(resolvedRoot, 'dist');

  const lockDirectory = path.join(resolvedRoot, 'tests', 'frontend', 'tmp');
  fs.mkdirSync(lockDirectory, { recursive: true });
  const lockPath = path.join(lockDirectory, 'php-build.lock');
  const wait = new Int32Array(new SharedArrayBuffer(4));
  const deadline = Date.now() + 60000;
  let lockFd;
  while (!lockFd) {
    if (isBuilt(resolvedRoot)) return summarizeBuild(resolvedRoot, 'dist');
    try {
      lockFd = fs.openSync(lockPath, 'wx');
    } catch (error) {
      if (error.code !== 'EEXIST' || Date.now() >= deadline) throw error;
      Atomics.wait(wait, 0, 0, 50);
    }
  }
  try {
    if (!isBuilt(resolvedRoot)) runPhpBuild(buildScript, resolvedRoot, 'dist');
  } finally {
    fs.closeSync(lockFd);
    fs.rmSync(lockPath, { force: true });
  }
  return summarizeBuild(resolvedRoot, 'dist');
}
