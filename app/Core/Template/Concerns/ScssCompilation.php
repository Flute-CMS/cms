<?php

declare(strict_types = 1);

namespace Flute\Core\Template\Concerns;

use Flute\Core\Cache\DiskStamp;
use Flute\Core\Cache\SWRQueue;
use Flute\Core\Debug\RuntimeMetrics;
use ScssPhp\ScssPhp\Exception\SassException;

trait ScssCompilation
{
    use ScssManifest;

    /**
     * SCSS files registered for this context; every cache key, manifest and master file must read this same list.
     * @return array<int, string>
     */
    private function contextScssAppends(string $scssPath): array
    {
        $split = $this->scssSplitProfile($scssPath);
        // Appends belong once in the context's own sheet; a page's extra sheet carrying them again made each page reload the site's CSS.
        $own = $split === [] ? self::isThemeMaster($scssPath) : $split['appends'] ?? true;

        return $own ? $this->additionalScssFiles[$this->context()] ?? [] : [];
    }

    private static function isThemeMaster(string $scssPath): bool
    {
        return (bool) preg_match('~/Themes/[^/]+/assets/sass/app\.scss$~', str_replace('\\', '/', $scssPath));
    }

    /**
     * Split-part profile for an entry, or an empty array for a normal bundle.
     *
     * @return array{appends: bool, utilities: bool}|array{}
     */
    private function scssSplitProfile(string $scssPath): array
    {
        // An extension's own sheet (ScopedStyles) is loaded next to the master, which already carries the utilities.
        if (\Flute\Core\Template\ScopedStyles::isScoped($scssPath)) {
            return ['appends' => false, 'utilities' => false];
        }

        $normalized = str_replace('\\', '/', $scssPath);

        foreach (self::SCSS_SPLIT_PARTS as $part => $profile) {
            if (str_ends_with($normalized, $part)) {
                return $profile;
            }
        }

        return [];
    }

    /**
     * Shared partials prepended to this entry; utility partials are skipped for split parts that never extend them, or they repeat their CSS.
     *
     * @return array<int, string> BASE_PATH-relative expressions
     */
    private function scssPartialsFor(string $scssPath): array
    {
        if (( $this->scssSplitProfile($scssPath)['utilities'] ?? true ) !== false) {
            return $this->additionalPartials;
        }

        return array_values(array_filter($this->additionalPartials, static function (string $partial): bool {
            $normalized = str_replace('\\', '/', $partial);

            foreach (self::SCSS_UTILITY_PARTIALS as $utility) {
                if (str_ends_with($normalized, $utility)) {
                    return false;
                }
            }

            return true;
        }));
    }

    /**
     * Pre-compiles an SCSS bundle into the live and last-good caches, so the first request reads a hot file. Never throws.
     * @return bool true when a usable cached artifact exists after the call.
     */
    public function warmScssBundle(string $expression, bool $force = false): bool
    {
        try {
            $expression = $this->applyAssetReplacement($expression);
            $scssPath = $this->resolveFilePath($expression);

            return $this->compileScssBundleToCache($expression, $scssPath, $force);
        } catch (\Throwable $e) {
            logs('templates')->warning('SCSS warmup failed for "' . $expression . '": ' . $e->getMessage());

            return false;
        }
    }

    private function compileScssBundleToCache(string $expression, string $scssPath, bool $force = false): bool
    {
        if (!file_exists($scssPath)) {
            $pathParts = explode('/', $expression);
            if (count($pathParts) >= 4 && $pathParts[0] === 'Themes') {
                $relativePath = implode('/', array_slice($pathParts, 4));
                $fallbackPath = $this->findAssetWithFallback($relativePath, 'sass');
                if ($fallbackPath === null) {
                    return false;
                }
                $scssPath = $fallbackPath;
            } else {
                return false;
            }
        }

        $additionalFiles = $this->contextScssAppends($scssPath);
        $sortedScssFiles = array_map(fn($path): string => $this->assetCacheIdentity($path), $additionalFiles);
        sort($sortedScssFiles);
        $partials = array_map(fn($path): string => $this->assetCacheIdentity($path), $this->scssPartialsFor($scssPath));
        $cacheKey = sha1(
            'scss-v3|' . $this->assetCacheIdentity($scssPath) . implode(',', $sortedScssFiles) . implode(',', $partials)
                . $this->context(),
        );

        $cssFullPath = $this->publicRoot . $this->getCacheDir('css') . "{$cacheKey}.css";
        $cssStaleFullPath = $this->publicRoot . $this->getStaleCacheDir('css') . "{$cacheKey}.css";
        $manifestFullPath = $this->getScssManifestFile($cacheKey);
        $sourceRoots = $this->getScssSourceRoots($scssPath, $additionalFiles);

        $this->ensureDirectoryExists(dirname($cssFullPath));

        $cssMtime = file_exists($cssFullPath) ? filemtime($cssFullPath) : 0;
        $latestSourceMtime = $this->getScssSourceMtime($manifestFullPath, $sourceRoots, $scssPath, $additionalFiles);

        // Same gate as processScssAsset: live editing uses >= since filemtime is second-granular, so a same-second edit is not stranded.
        $liveEdit = is_development() || is_debug();
        $stale = $cssMtime === 0 || ( $liveEdit ? $latestSourceMtime >= $cssMtime : $latestSourceMtime > $cssMtime );

        if ($force || $stale) {
            $this->compileScssToCacheFile($scssPath, $cssFullPath);
            $this->refreshScssManifest($manifestFullPath, $sourceRoots, $scssPath, $additionalFiles);
        }

        if (!file_exists($cssFullPath)) {
            return false;
        }

        $this->seedStaleScssCache($cssFullPath, $cssStaleFullPath);

        return true;
    }

    /**
     * Mirror the live artifact into the last-good cache, which the cold path of processScssAsset serves from.
     */
    private function seedStaleScssCache(string $cssFullPath, string $cssStaleFullPath): void
    {
        $staleMtime = file_exists($cssStaleFullPath) ? filemtime($cssStaleFullPath) : 0;
        $liveMtime = filemtime($cssFullPath) ?: 0;

        if ($staleMtime >= $liveMtime && $staleMtime !== 0) {
            return;
        }

        $this->ensureDirectoryExists(dirname($cssStaleFullPath));
        @copy($cssFullPath, $cssStaleFullPath);
    }

    private function processScssAsset(string $expression, string $scssPath): string
    {
        if (!file_exists($scssPath)) {
            $pathParts = explode('/', $expression);
            if (count($pathParts) >= 4 && $pathParts[0] === 'Themes') {
                $relativePath = implode('/', array_slice($pathParts, 4));
                $fallbackPath = $this->findAssetWithFallback($relativePath, 'sass');
                if ($fallbackPath) {
                    $scssPath = $fallbackPath;
                } else {
                    return '';
                }
            } else {
                return '';
            }
        }

        $additionalFiles = $this->contextScssAppends($scssPath);
        $sortedScssFiles = $additionalFiles;
        $sortedScssFiles = array_map(fn($path): string => $this->assetCacheIdentity($path), $sortedScssFiles);
        sort($sortedScssFiles);
        $partials = array_map(fn($path): string => $this->assetCacheIdentity($path), $this->scssPartialsFor($scssPath));
        $cacheKey = sha1(
            'scss-v3|' . $this->assetCacheIdentity($scssPath) . implode(',', $sortedScssFiles) . implode(',', $partials)
                . $this->context(),
        );

        $cssCacheDir = $this->getCacheDir('css');
        $cssPath = $cssCacheDir . "{$cacheKey}.css";
        $cssFullPath = $this->publicRoot . $cssPath;

        $cssStaleCacheDir = $this->getStaleCacheDir('css');
        $cssStalePath = $cssStaleCacheDir . "{$cacheKey}.css";
        $cssStaleFullPath = $this->publicRoot . $cssStalePath;

        $this->ensureDirectoryExists(dirname($cssFullPath));

        $cssMtime = file_exists($cssFullPath) ? filemtime($cssFullPath) : 0;
        $cssStaleMtime = file_exists($cssStaleFullPath) ? filemtime($cssStaleFullPath) : 0;
        $manifestFullPath = $this->getScssManifestFile($cacheKey);
        $latestSourceMtime = $this->trustedScssSourceMtime($cacheKey, $scssPath, $additionalFiles);
        // Live editing (dev or debug) compiles inline: SWR would defer the rebuild and strand edits, including imported partials.
        $liveEdit = is_development() || is_debug();
        // PROD compares strictly; live editing uses >= because filemtime is second-granular and a same-second edit would never rebuild.
        $needsRecompile =
            $cssMtime === 0 || ( $liveEdit ? $latestSourceMtime >= $cssMtime : $latestSourceMtime > $cssMtime );
        $build = function () use (
            $scssPath,
            $additionalFiles,
            $cssFullPath,
            $manifestFullPath,
            $cacheKey,
            $latestSourceMtime,
            $liveEdit,
        ): void {
            if (!$this->compileScssToCacheFile($scssPath, $cssFullPath) && !$liveEdit) {
                self::rememberScssFailure($cacheKey, $latestSourceMtime);
            }
            $sourceRoots = $this->getScssSourceRoots($scssPath, $additionalFiles);
            $this->refreshScssManifest($manifestFullPath, $sourceRoots, $scssPath, $additionalFiles);
            DiskStamp::forget('scss.' . $cacheKey);
        };

        if ($needsRecompile && ( $liveEdit || !self::scssFailedRecently($cacheKey, $latestSourceMtime) )) {
            $lockFile = $cssFullPath . '.lock';

            // LIVE EDIT: compile inline so a reload always shows the edit; deferred SWR rebuilds may not run within the request.
            if ($liveEdit || $cssMtime === 0 && $cssStaleMtime === 0) {
                $built = false;
                $this->withFileLock($lockFile, static function () use ($build, &$built): void {
                    $built = true;
                    $build();
                });

                // Another process held the lock and left nothing behind.
                if (!$built && !file_exists($cssFullPath)) {
                    $build();
                }

                // Serve the freshly-compiled artifact (refresh mtime → correct ?v below).
                $cssMtime = file_exists($cssFullPath) ? filemtime($cssFullPath) : $cssMtime;
            } else {
                SWRQueue::queue('assets.scss.' . $cacheKey, function () use (
                    $lockFile,
                    $cssFullPath,
                    $latestSourceMtime,
                    $build,
                ): void {
                    $this->withFileLock($lockFile, static function () use (
                        $cssFullPath,
                        $latestSourceMtime,
                        $build,
                    ): void {
                        $cssMtime = file_exists($cssFullPath) ? filemtime($cssFullPath) : 0;
                        if ($cssMtime !== 0 && $latestSourceMtime <= $cssMtime) {
                            return;
                        }

                        $build();
                    });
                });
            }
        }

        // The stamps are part of the name: a worker lives through other processes' rebuilds of this file.
        $memo = "{$cacheKey}|{$cssMtime}|{$cssStaleMtime}";

        if (!$needsRecompile && isset($this->compilationCache[$memo])) {
            return $this->compilationCache[$memo];
        }

        $servedPath = $cssPath;
        $servedVersion = $cssMtime;

        if ($cssMtime === 0 && $cssStaleMtime > 0) {
            $servedPath = $cssStalePath;
            $servedVersion = $cssStaleMtime;
        }

        if ($servedVersion === 0) {
            $servedVersion = time();
        }

        $url = url($servedPath) . "?v={$servedVersion}";

        $result = "<link rel=\"preload\" href=\"{$url}\" as=\"style\">" . "\n<link href=\"{$url}\" rel=\"stylesheet\">";

        if (!$needsRecompile) {
            $this->compilationCache[$memo] = $result;
        }

        return $result;
    }

    /** A sheet that did not build is not built again for every visitor: until its sources change or a minute passes. */
    private static function scssFailedRecently(string $cacheKey, int $sourceMtime): bool
    {
        try {
            return cache()->get('scss.failed.' . $cacheKey) === $sourceMtime;
        } catch (\Throwable) {
            return false;
        }
    }

    private static function rememberScssFailure(string $cacheKey, int $sourceMtime): void
    {
        try {
            cache()->set('scss.failed.' . $cacheKey, $sourceMtime, 60);
        } catch (\Throwable) {
            // @mago-expect lint:no-empty-catch-clause — without a cache the next request simply tries again.
        }
    }

    /** @return bool whether a stylesheet was written */
    private function compileScssToCacheFile(string $scssPath, string $cssFullPath): bool
    {
        self::roomToCompile();
        $additionalFiles = $this->contextScssAppends($scssPath);

        $importPaths = [dirname($scssPath)];
        foreach ($this->additionalPartials as $partial) {
            $partialPath = path($partial);
            if (file_exists($partialPath)) {
                $importPaths[] = dirname($partialPath);
            }
        }
        foreach ($additionalFiles as $additionalFile) {
            if (file_exists($additionalFile)) {
                $importPaths[] = dirname($additionalFile);
            }
        }
        $importPaths[] = rtrim(str_replace('\\', '/', BASE_PATH . 'app'), '/');

        $importPaths = array_map(static fn($p) => str_replace('\\', '/', $p), $importPaths);
        $importPaths = [
            ...( $this->importPaths[$this->context()] ?? [] ),
            ...array_filter(array_unique($importPaths), 'is_dir'),
        ];

        $partialsContent = $this->loadSharedPartials($scssPath);

        $masterScss = $partialsContent . "\n";
        $masterScss .= '@import "' . str_replace('\\', '/', $scssPath) . '";' . "\n";

        foreach ($additionalFiles as $additionalFile) {
            if (file_exists($additionalFile)) {
                $masterScss .= '@import "' . str_replace('\\', '/', $additionalFile) . '";' . "\n";
            }
        }

        $css = $this->compileScss($masterScss, $importPaths);

        if ($css === '') {
            return false;
        }

        $this->saveAsset($cssFullPath, $css);

        return true;
    }

    /**
     * A full theme or admin bundle peaks past the 128 MB many hosts default to (parser, formatter, autoprefix
     * and minify hold the whole sheet several times over); the compile runs rarely, so it may take more.
     */
    private static function roomToCompile(): void
    {
        $limit = RuntimeMetrics::memoryLimitBytes();

        if ($limit !== -1 && $limit < ( 512 * 1024 * 1024 )) {
            @ini_set('memory_limit', '512M');
        }
    }

    /**
     * @param array<int, string> $importPaths
     */
    private function compileScss(string $scssContent, array $importPaths): string
    {
        $start = microtime(true);

        try {
            $css = $this->scssCompiler->compile($scssContent, $importPaths, $this->minifyAssets);

            self::$assetsCompileTime += microtime(true) - $start;

            return $css;
        } catch (SassException $e) {
            $message = sprintf('SCSS compilation error: %s', $e);

            // Surfaced by the DEV live-reload error overlay (TemplateAssets::getLastScssError).
            $this->lastScssError = $e->getMessage();

            if ($this->debugMode) {
                throw new \RuntimeException($message, 0, $e);
            }
            logs()->error($message);

            return '';
        }
    }

    private function loadSharedPartials(string $scssPath): string
    {
        $partialsContent = '';

        foreach ($this->scssPartialsFor($scssPath) as $partialPath) {
            $partialPath = path($partialPath);

            if (file_exists($partialPath)) {
                $content = file_get_contents($partialPath);
                if ($content !== false) {
                    $partialsContent .= $content . "\n";
                } else {
                    logs()->warning("Unable to read SCSS partial: {$partialPath}");
                }
            } else {
                logs()->warning("SCSS partial not found: {$partialPath}");
            }
        }

        return $partialsContent;
    }
}
