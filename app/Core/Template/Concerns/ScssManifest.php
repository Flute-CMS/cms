<?php

declare(strict_types = 1);

namespace Flute\Core\Template\Concerns;

use Flute\Core\Cache\DiskStamp;
use Flute\Core\Optimize\CompiledPaths;

trait ScssManifest
{
    private function getScssManifestFile(string $cacheKey): string
    {
        return storage_path("app/cache/scss-manifest/{$cacheKey}.php");
    }

    private function getScssSourceRoots(string $scssPath, array $additionalFiles): array
    {
        $roots = [$this->assetCacheIdentity($scssPath)];

        foreach ($this->additionalPartials as $partial) {
            $partialPath = path($partial);
            if (file_exists($partialPath)) {
                $roots[] = $this->assetCacheIdentity($partialPath);
            }
        }

        foreach ($additionalFiles as $additionalFile) {
            if (file_exists($additionalFile)) {
                $roots[] = $this->assetCacheIdentity($additionalFile);
            }
        }

        $roots = array_values(array_unique($roots));
        sort($roots);

        return $roots;
    }

    /**
     * The newest source as of the last comparison with the disk.
     *
     * @param array<int, string> $additionalFiles
     */
    private function trustedScssSourceMtime(string $cacheKey, string $scssPath, array $additionalFiles): int
    {
        return DiskStamp::remember('scss.' . $cacheKey, function () use (
            $cacheKey,
            $scssPath,
            $additionalFiles,
        ): array {
            $manifest = $this->getScssManifestFile($cacheKey);
            $roots = $this->getScssSourceRoots($scssPath, $additionalFiles);
            $mtime = $this->getScssSourceMtime($manifest, $roots, $scssPath, $additionalFiles);

            return [$mtime, array_values($this->readScssManifest($manifest, $roots) ?? [$scssPath])];
        });
    }

    private function readScssManifest(string $manifestPath, array $sourceRoots): ?array
    {
        if (!is_file($manifestPath)) {
            return null;
        }

        $manifest = @include $manifestPath;
        if (!is_array($manifest)) {
            return null;
        }

        $roots = $manifest['roots'] ?? null;
        $files = $manifest['files'] ?? null;
        if ($roots !== $sourceRoots || !is_array($files)) {
            return null;
        }

        return array_values(array_filter($files, static fn($file) => is_string($file) && $file !== ''));
    }

    private function writeScssManifest(string $manifestPath, array $sourceRoots, array $sourceFiles): void
    {
        $this->ensureDirectoryExists(dirname($manifestPath));

        try {
            CompiledPaths::writeAtomic(
                $manifestPath,
                '<?php return '
                . var_export([
                    'roots' => $sourceRoots,
                    'files' => array_values(array_unique($sourceFiles)),
                ], true)
                . ';',
            );
        } catch (\Throwable) {
            // @mago-expect lint:no-empty-catch-clause — manifest is an optimisation; recomputed when missing
        }
    }

    private function resolveScssSourceFiles(string $scssPath, array $additionalFiles): array
    {
        $visited = [];
        $files = $this->collectScssDependencies($scssPath, $visited);

        foreach ($this->additionalPartials as $partial) {
            $partialPath = path($partial);
            if (file_exists($partialPath)) {
                $files = array_merge($files, $this->collectScssDependencies($partialPath, $visited));
            }
        }

        foreach ($additionalFiles as $additionalFile) {
            if (file_exists($additionalFile)) {
                $files = array_merge($files, $this->collectScssDependencies($additionalFile, $visited));
            }
        }

        return array_values(array_unique(array_filter($files, static fn($file) => is_string($file) && $file !== '')));
    }

    private function refreshScssManifest(
        string $manifestPath,
        array $sourceRoots,
        string $scssPath,
        array $additionalFiles,
    ): void {
        $this->writeScssManifest(
            $manifestPath,
            $sourceRoots,
            $this->resolveScssSourceFiles($scssPath, $additionalFiles),
        );
    }

    /**
     * Newest mtime across a bundle's sources, from the cached manifest when valid, otherwise rebuilt.
     *
     * Manifests hold absolute paths: one written under another layout reads as mtime 0 (fresh) and strands edits, so it counts as stale.
     *
     * @param array<int, string> $sourceRoots
     * @param array<int, string> $additionalFiles
     */
    private function getScssSourceMtime(
        string $manifestPath,
        array $sourceRoots,
        string $scssPath,
        array $additionalFiles,
    ): int {
        $sourceFiles = $this->readScssManifest($manifestPath, $sourceRoots);

        if ($sourceFiles === null) {
            $sourceFiles = $this->resolveScssSourceFiles($scssPath, $additionalFiles);
            $this->writeScssManifest($manifestPath, $sourceRoots, $sourceFiles);

            return $this->getFilesMaxMtime($sourceFiles);
        }

        $mtime = $this->getFilesMaxMtime($sourceFiles);

        if ($mtime === 0) {
            $sourceFiles = $this->resolveScssSourceFiles($scssPath, $additionalFiles);
            $this->writeScssManifest($manifestPath, $sourceRoots, $sourceFiles);
            $mtime = $this->getFilesMaxMtime($sourceFiles);
        }

        return $mtime;
    }

    private function getFilesMaxMtime(array $files): int
    {
        $maxMtime = 0;

        foreach ($files as $file) {
            if (!is_string($file)) {
                continue;
            }

            $mtime = @filemtime($file) ?: 0;
            if ($mtime > $maxMtime) {
                $maxMtime = $mtime;
            }
        }

        return $maxMtime;
    }

    private function collectScssDependencies(string $scssPath, array &$visited): array
    {
        $real = realpath($scssPath) ?: $scssPath;
        $real = str_replace('\\', '/', $real);

        if (isset($visited[$real])) {
            return [];
        }

        $visited[$real] = true;
        $dependencies = [$real];

        $content = @file_get_contents($real);
        if ($content === false) {
            return $dependencies;
        }

        if (preg_match_all('/@(import|use|forward)\s+([^;]+);/i', $content, $matches)) {
            foreach ($matches[2] as $rawImports) {
                foreach (explode(',', $rawImports) as $importExpr) {
                    $importExpr = str_replace('\\', '/', trim($importExpr));
                    $importExpr = trim($importExpr, '\'"');

                    if ($importExpr === '') {
                        continue;
                    }

                    if (
                        str_starts_with($importExpr, 'http')
                        || str_contains($importExpr, 'url(')
                        || str_ends_with($importExpr, '.css')
                    ) {
                        continue;
                    }

                    $candidates = $this->resolveScssImportCandidates($importExpr, dirname($real));

                    $found = false;
                    foreach ($candidates as $candidate) {
                        // is_file, not file_exists: a bare directory such as layouts/header would match and abort the recursion.
                        if (is_file($candidate)) {
                            $dependencies = array_merge($dependencies, $this->collectScssDependencies(
                                $candidate,
                                $visited,
                            ));
                            $found = true;

                            break;
                        }
                    }

                    if (!$found && is_development()) {
                        logs('templates')->warning(
                            "SCSS import '{$importExpr}' not found. Tried: " . json_encode($candidates),
                        );
                    }
                }
            }
        }

        return $dependencies;
    }

    private function resolveScssImportCandidates(string $importExpr, string $baseDir): array
    {
        $clean = str_replace(['"', '\''], '', $importExpr);
        $clean = str_replace('\\', '/', $clean);

        $dirs = preg_match('#^(/|[A-Za-z]:/)#', $clean) === 1
            ? ['']
            : [
                rtrim(str_replace('\\', '/', $baseDir), '/'),
                rtrim(str_replace('\\', '/', BASE_PATH . 'app'), '/'),
            ];

        $candidates = [];

        foreach ($dirs as $dir) {
            $path = $dir === '' ? $clean : $dir . '/' . $clean;

            foreach ([$path, "{$path}.scss", "{$path}.sass"] as $candidate) {
                $candidates[] = str_replace('\\', '/', $candidate);
            }

            $parts = explode('/', $clean);
            $file = array_pop($parts);
            $prefix = implode('/', $parts);
            $partialBase = $dir === ''
                ? "{$prefix}/_{$file}"
                : ( $prefix === '' ? "{$dir}/_{$file}" : "{$dir}/{$prefix}/_{$file}" );

            foreach ([$partialBase, "{$partialBase}.scss", "{$partialBase}.sass"] as $candidate) {
                $candidates[] = str_replace('\\', '/', $candidate);
            }
        }

        return array_values(array_unique($candidates));
    }
}
