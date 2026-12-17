<?php declare(strict_types=1);

use App\Services\SharedPartialRenderer;

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'backend' . DIRECTORY_SEPARATOR . 'bootstrap' . DIRECTORY_SEPARATOR . 'autoload.php';

/**
 * Builds complete, standalone HTML pages and copies their static dependencies.
 * The generated dist/ directory is safe to serve from Apache or Live Server.
 */
final class DgmStaticSiteBuilder
{
    private readonly string $projectRoot;
    private readonly string $componentsRoot;
    private readonly SharedPartialRenderer $partials;

    public function __construct(string $projectRoot)
    {
        $resolvedRoot = realpath($projectRoot);
        if ($resolvedRoot === false || !is_dir($resolvedRoot)) {
            throw new RuntimeException("Project source directory does not exist: {$projectRoot}");
        }

        $this->projectRoot = $resolvedRoot;
        $this->componentsRoot = $resolvedRoot . DIRECTORY_SEPARATOR . 'components';
        if (!is_dir($this->componentsRoot)) {
            throw new RuntimeException("Components directory does not exist: {$this->componentsRoot}");
        }
        $this->partials = new SharedPartialRenderer($this->componentsRoot);
    }

    /** @return array{builtFiles: list<array{source: string, output: string, kind: string}>, copiedStyles: list<array{source: string, output: string}>} */
    public function build(string $outputDirectory): array
    {
        $outputPath = $this->resolveOutputPath($outputDirectory);
        $this->clearDirectory($outputPath);
        if (!is_dir($outputPath) && !mkdir($outputPath, 0755, true) && !is_dir($outputPath)) {
            throw new RuntimeException("Could not create output directory: {$outputPath}");
        }

        $builtFiles = [];
        foreach ($this->collectPages() as $relativePath) {
            $sourcePath = $this->projectRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
            $rawHtml = file_get_contents($sourcePath);
            if (!is_string($rawHtml)) {
                throw new RuntimeException("Could not read page source: {$relativePath}");
            }

            $compiled = $this->assembleTemplate($rawHtml, $relativePath);
            $compiled = $this->injectBuildBanner($compiled, $relativePath);
            $targetPath = $outputPath . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
            $targetDirectory = dirname($targetPath);
            if (!is_dir($targetDirectory) && !mkdir($targetDirectory, 0755, true) && !is_dir($targetDirectory)) {
                throw new RuntimeException("Could not create output directory: {$targetDirectory}");
            }
            if (file_put_contents($targetPath, $compiled) === false) {
                throw new RuntimeException("Could not write compiled page: {$relativePath}");
            }
            $builtFiles[] = [
                'source' => $relativePath,
                'output' => $this->relativePath($outputPath, $targetPath),
                'kind' => 'page',
            ];
        }

        $copiedStyles = $this->copyAssets($outputPath);
        $this->copyPublicComponents($outputPath);
        $this->copyDirectoryIfPresent('api', $outputPath . DIRECTORY_SEPARATOR . 'api');
        foreach (['.htaccess', 'robots.txt', 'sitemap.xml', 'favicon.ico'] as $name) {
            $source = $this->projectRoot . DIRECTORY_SEPARATOR . $name;
            if (!is_file($source)) {
                continue;
            }
            $destination = $outputPath . DIRECTORY_SEPARATOR . $name;
            if ($name === '.htaccess') {
                $htaccessRaw = file_get_contents($source);
                if (!is_string($htaccessRaw)) {
                    throw new RuntimeException("Could not read deployment file: {$name}");
                }
                $compiledHtaccess = preg_replace('/\R?#\s*@dev-root-start[\s\S]*?#\s*@dev-root-end\R?/m', "\n", $htaccessRaw) ?? $htaccessRaw;
                if (file_put_contents($destination, $compiledHtaccess) === false) {
                    throw new RuntimeException("Could not write deployment file: {$name}");
                }
                continue;
            }
            if (!copy($source, $destination)) {
                throw new RuntimeException("Could not copy deployment file: {$name}");
            }
        }

        return ['builtFiles' => $builtFiles, 'copiedStyles' => $copiedStyles];
    }

    /** @return list<string> */
    private function collectPages(): array
    {
        $pages = [];
        foreach (new DirectoryIterator($this->projectRoot) as $entry) {
            if ($entry->isFile() && strtolower($entry->getExtension()) === 'html') {
                $pages[] = $entry->getFilename();
            }
        }

        foreach (['admin', 'account', 'auth'] as $directory) {
            $absolute = $this->projectRoot . DIRECTORY_SEPARATOR . $directory;
            if (!is_dir($absolute)) {
                continue;
            }
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($absolute, FilesystemIterator::SKIP_DOTS)
            );
            foreach ($iterator as $entry) {
                if ($entry->isFile() && strtolower($entry->getExtension()) === 'html') {
                    $pages[] = $directory . '/' . str_replace(
                        DIRECTORY_SEPARATOR,
                        '/',
                        substr($entry->getPathname(), strlen($absolute) + 1)
                    );
                }
            }
        }

        sort($pages, SORT_STRING);
        return $pages;
    }

    private function assembleTemplate(string $html, string $sourceLabel): string
    {
        $activePage = '';
        if (preg_match('/<!--\s*@page\s+([^>]*)-->/i', $html, $pageMatch) === 1) {
            $pageAttributes = self::parseAttributes($pageMatch[1]);
            $activePage = trim((string) ($pageAttributes['activePage'] ?? ''));
        }
        $html = preg_replace('/<!--\s*@page\s+[^>]*-->\s*/i', '', $html) ?? $html;
        $html = $this->expandIncludes($html, $activePage, $sourceLabel, 0);

        if (preg_match('/<!--\s*@(page|include|if|endif)\b|\{\{\s*[A-Za-z_][A-Za-z0-9_-]*\s*\}\}/i', $html) === 1) {
            throw new RuntimeException("Unexpanded template directive or placeholder remains in {$sourceLabel}.");
        }

        return $html;
    }

    private function expandIncludes(string $html, string $activePage, string $sourceLabel, int $depth): string
    {
        if ($depth > 5) {
            throw new RuntimeException("Maximum component include depth exceeded in {$sourceLabel}.");
        }

        $expanded = preg_replace_callback(
            '/<!--\s*@include\s+([^\s>]+)(?:\s+([\s\S]*?))?\s*-->/i',
            function (array $matches) use ($activePage, $sourceLabel, $depth): string {
                $relative = trim((string) $matches[1]);
                $safeRelative = preg_replace('#^/?components/#', '', $relative);
                if ($safeRelative === null || $safeRelative === '' || str_contains($safeRelative, '..') || str_contains($safeRelative, '\\')) {
                    throw new RuntimeException("Disallowed component path '{$relative}' in {$sourceLabel}.");
                }

                $component = realpath($this->componentsRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $safeRelative));
                $componentRoot = realpath($this->componentsRoot);
                if ($component === false || $componentRoot === false || !str_starts_with($component, $componentRoot . DIRECTORY_SEPARATOR) || !is_file($component)) {
                    throw new RuntimeException("Missing or disallowed component '{$relative}' referenced from {$sourceLabel}.");
                }

                $attributes = self::parseAttributes((string) ($matches[2] ?? ''));
                $partialName = basename($component);
                if ($partialName === 'header.html') {
                    $rendered = $this->partials->renderHeader($activePage);
                } else {
                    $rendered = $this->partials->renderPartial($partialName, $attributes);
                }

                return $this->expandIncludes($rendered, $activePage, $relative, $depth + 1);
            },
            $html
        );

        if ($expanded === null) {
            throw new RuntimeException("Could not expand components in {$sourceLabel}.");
        }
        return $expanded;
    }

    /** @return array<string, string> */
    private static function parseAttributes(string $raw): array
    {
        preg_match_all('/([A-Za-z_][A-Za-z0-9_-]*)="([^"]*)"/', $raw, $matches, PREG_SET_ORDER);
        $attributes = [];
        foreach ($matches as $match) {
            $attributes[$match[1]] = $match[2];
        }
        return $attributes;
    }

    private function injectBuildBanner(string $html, string $source): string
    {
        $banner = "<!-- Generated from {$source} by scripts/build.php. Edit sources in the project root and components/. -->";
        if (preg_match('/^\s*<!doctype html>/i', $html) === 1) {
            return preg_replace('/(<!doctype html>\r?\n?)/i', '$1' . $banner . "\n", $html, 1) ?? $html;
        }
        return $banner . "\n" . $html;
    }

    /** @return list<array{source: string, output: string}> */
    private function copyAssets(string $outputPath): array
    {
        $copiedStyles = [];
        foreach (['css', 'js', 'fonts', 'icons', 'images'] as $directory) {
            $source = $this->projectRoot . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . $directory;
            if (!is_dir($source)) {
                continue;
            }
            $target = $outputPath . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . $directory;
            $this->copyDirectory($source, $target);
            if ($directory === 'css') {
                $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS));
                foreach ($iterator as $file) {
                    if (!$file->isFile() || strtolower($file->getExtension()) !== 'css') {
                        continue;
                    }
                    $relative = str_replace(DIRECTORY_SEPARATOR, '/', substr($file->getPathname(), strlen($this->projectRoot) + 1));
                    $copiedStyles[] = ['source' => $relative, 'output' => 'assets/' . substr($relative, strlen('assets/'))];
                }
            }
        }
        return $copiedStyles;
    }

    private function copyDirectoryIfPresent(string $relative, string $target): void
    {
        $source = $this->projectRoot . DIRECTORY_SEPARATOR . $relative;
        if (is_dir($source)) {
            $this->copyDirectory($source, $target);
        }
    }

    private function copyPublicComponents(string $outputPath): void
    {
        $sourceDirectory = $this->componentsRoot;
        $targetDirectory = $outputPath . DIRECTORY_SEPARATOR . 'components';
        if (!is_dir($targetDirectory) && !mkdir($targetDirectory, 0755, true) && !is_dir($targetDirectory)) {
            throw new RuntimeException("Could not create public component directory: {$targetDirectory}");
        }

        foreach (['header.html', 'footer.html', 'floating-actions.html'] as $name) {
            $source = $sourceDirectory . DIRECTORY_SEPARATOR . $name;
            $target = $targetDirectory . DIRECTORY_SEPARATOR . $name;
            if (!is_file($source)) {
                throw new RuntimeException("Required public component is missing: {$source}");
            }
            if (!copy($source, $target)) {
                throw new RuntimeException("Could not publish shared component from {$source} to {$target}.");
            }
        }
    }

    private function copyDirectory(string $source, string $target): void
    {
        if (!is_dir($target) && !mkdir($target, 0755, true) && !is_dir($target)) {
            throw new RuntimeException("Could not create asset directory: {$target}");
        }
        foreach (new DirectoryIterator($source) as $entry) {
            if ($entry->isDot()) {
                continue;
            }
            $from = $entry->getPathname();
            $to = $target . DIRECTORY_SEPARATOR . $entry->getFilename();
            if ($entry->isLink()) {
                throw new RuntimeException("Refusing to copy symbolic link from {$from}.");
            }
            if ($entry->isDir()) {
                $this->copyDirectory($from, $to);
            } elseif ($entry->isFile() && !copy($from, $to)) {
                throw new RuntimeException("Could not copy asset: {$from}");
            }
        }
    }

    private function resolveOutputPath(string $outputDirectory): string
    {
        $candidate = str_starts_with($outputDirectory, DIRECTORY_SEPARATOR) || preg_match('/^[A-Za-z]:[\\\\\/]/', $outputDirectory) === 1
            ? $outputDirectory
            : $this->projectRoot . DIRECTORY_SEPARATOR . $outputDirectory;
        $parent = dirname($candidate);
        if (!is_dir($parent) && !mkdir($parent, 0755, true) && !is_dir($parent)) {
            throw new RuntimeException("Could not create output parent directory: {$parent}");
        }
        $resolvedParent = realpath($parent);
        if ($resolvedParent === false) {
            throw new RuntimeException("Could not resolve output parent directory: {$parent}");
        }
        $resolved = $resolvedParent . DIRECTORY_SEPARATOR . basename($candidate);
        if (!str_starts_with($resolved, $this->projectRoot . DIRECTORY_SEPARATOR)) {
            throw new RuntimeException('The build output must stay inside the project source directory.');
        }
        if ($resolved === $this->projectRoot || str_starts_with($resolved . DIRECTORY_SEPARATOR, $this->projectRoot . DIRECTORY_SEPARATOR . 'backend' . DIRECTORY_SEPARATOR)) {
            throw new RuntimeException('The build output cannot replace the project root or be written inside backend/.');
        }
        foreach (['assets', 'components', 'admin', 'account', 'auth', 'api', 'scripts', 'tests', 'docs', 'skills'] as $protected) {
            if ($resolved === $this->projectRoot . DIRECTORY_SEPARATOR . $protected || str_starts_with($resolved, $this->projectRoot . DIRECTORY_SEPARATOR . $protected . DIRECTORY_SEPARATOR)) {
                throw new RuntimeException("The build output cannot be written inside {$protected}/.");
            }
        }
        return $resolved;
    }

    private function clearDirectory(string $directory): void
    {
        if (!file_exists($directory)) {
            return;
        }
        if (is_link($directory) || !is_dir($directory)) {
            throw new RuntimeException("Build output must be a regular directory: {$directory}");
        }
        foreach (new DirectoryIterator($directory) as $entry) {
            if ($entry->isDot()) {
                continue;
            }
            $path = $entry->getPathname();
            if ($entry->isLink()) {
                throw new RuntimeException("Refusing to remove symbolic link in build output: {$path}");
            }
            if ($entry->isDir()) {
                $this->clearDirectory($path);
                if (!rmdir($path)) {
                    throw new RuntimeException("Could not remove old output directory: {$path}");
                }
            } elseif (!unlink($path)) {
                throw new RuntimeException("Could not remove old output file: {$path}");
            }
        }
    }

    private function relativePath(string $base, string $path): string
    {
        return str_replace(DIRECTORY_SEPARATOR, '/', substr($path, strlen($base) + 1));
    }
}

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$projectRoot = dirname(__DIR__);
$outputDirectory = 'dist';
$jsonOutput = false;
foreach (array_slice($argv, 1) as $argument) {
    if (str_starts_with($argument, '--root=')) {
        $projectRoot = substr($argument, strlen('--root='));
    } elseif (str_starts_with($argument, '--output=')) {
        $outputDirectory = substr($argument, strlen('--output='));
    } elseif ($argument === '--json') {
        $jsonOutput = true;
    } else {
        fwrite(STDERR, "Unknown build option: {$argument}\n");
        exit(2);
    }
}

try {
    $result = (new DgmStaticSiteBuilder($projectRoot))->build($outputDirectory);
    if ($jsonOutput) {
        fwrite(STDOUT, json_encode($result, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    } else {
        printf(
            "[DGM PHP Build] Compiled %d standalone HTML page(s) and copied %d stylesheet(s) into %s.\n",
            count($result['builtFiles']),
            count($result['copiedStyles']),
            $outputDirectory
        );
    }
} catch (Throwable $error) {
    fwrite(STDERR, '[DGM PHP Build] ' . $error->getMessage() . "\n");
    exit(1);
}
