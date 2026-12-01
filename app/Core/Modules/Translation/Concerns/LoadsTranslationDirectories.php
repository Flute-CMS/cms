<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Translation\Concerns;

use Flute\Core\Modules\Translation\Services\TranslationCache;

/**
 * Directory discovery and bulk registration for translation resources; used only by TranslationService.
 * Staleness detection and cache keys live in TranslationCache.
 */
trait LoadsTranslationDirectories
{
    public function loadTranslationsFromDirectory(string $directory, int $cacheDuration = TranslationCache::TTL): void
    {
        $directory = rtrim(str_replace('\\', '/', $directory), '/');

        if (
            isset($this->loadedDirectories[$directory])
            || !isset($this->preloadedDirFiles[$directory]) && !is_dir($directory)
        ) {
            return;
        }

        // Production trusts the cache (24h TTL, cache:clear): a glob of every lang directory per request was ~34% CPU.
        // Debug still revalidates so edits show up at once.
        if (is_debug() && !isset($this->preloadedDirFiles[$directory])) {
            $cachedDirMtime = $this->cache->directoryMtime($directory);
            $currentDirMtime = $this->fs->getDirectoryMtime($directory);

            if ($cachedDirMtime !== null && $currentDirMtime > $cachedDirMtime) {
                $this->cache->invalidateDirectory($directory);
            }

            if ($currentDirMtime !== $cachedDirMtime) {
                $this->cache->storeDirectoryMtime($directory, $currentDirMtime, $cacheDuration);
            }
        }

        // Known directories come listed in the sources manifest (see sources()):
        // no cache read, glob or path normalization per directory.
        $listed = isset($this->preloadedDirFiles[$directory]);
        $translationFiles = $this->preloadedDirFiles[$directory] ?? $this->cache->directoryFiles(
            $directory,
            fn() => $this->fs->scanTranslationDirFiles($directory),
            $cacheDuration,
        );

        if (empty($translationFiles)) {
            $this->loadedDirectories[$directory] = true;

            return;
        }

        $filesByLocale = [];
        foreach ($translationFiles as $file) {
            $this->domainFileIndex[$file['locale']][$file['domain']] = $file['path'];
            $this->latestDiscoveredFilesByLocale[$file['locale']][$file['path']] = $file['mtime'];
            $filesByLocale[$file['locale']][$file['path']] = $file['mtime'];
        }

        if (!$this->bulkLoad && is_performance() && !$this->cache->trusted()) {
            $this->recompileLocalesOnce($this->cache->localesNeedingRecompile($filesByLocale));
        }

        $currentLocale = app()->getLang();
        $fallbacks = $this->translator->getFallbackLocales();
        $eagerLocales = array_unique(array_filter(array_merge([$currentLocale], $fallbacks)));

        foreach ($translationFiles as $file) {
            if (in_array($file['locale'], $eagerLocales, true)) {
                $this->registerResource($file['path'], $file['locale'], $file['domain'], $listed);
            }
        }

        $this->loadedDirectories[$directory] = true;
        $this->translationDirectories[$directory] = true;
    }

    /**
     * Discover and register translation directories from modules and admin packages early.
     *
     * @mago-ignore analysis:non-existent-property
     */
    protected function registerKnownTranslationDirectories(): void
    {
        $dirs = $this->sources()['dirs'];
        // Validated as a whole by the manifest stamp: no per-directory check below.
        $this->preloadedDirFiles = $dirs;
        $dirs = array_keys($dirs);

        $this->bulkLoad = true;
        foreach ($dirs as $dir) {
            $this->translationDirectories[$dir] = true;
            $this->loadTranslationsFromDirectory($dir, TranslationCache::TTL);
        }
        $this->bulkLoad = false;

        if (is_performance() && !$this->cache->trusted()) {
            $this->recompileLocalesOnce($this->cache->localesNeedingRecompile($this->latestDiscoveredFilesByLocale));
        }

        $this->knownTranslationDirectoriesRegistered = true;
    }

    /**
     * @return array{built: int, stamp: array<string,int>, dirs: array<string,array<int,array<string,mixed>>>, core: array<string,array<int,array<string,mixed>>>}
     *
     * @mago-ignore analysis:non-existent-property,mixed-return-statement,mixed-array-index,mixed-array-access,mixed-assignment,mixed-operand,mixed-argument,invalid-array-element,invalid-iterator
     */
    protected function sources(): array
    {
        return $this->sources ??= $this->cache->sources(function (): array {
            $list = [];
            foreach ($this->discoverKnownTranslationDirectories() as $dir) {
                $dir = $this->fs->normalizeTranslationDirectory($dir);
                if ($dir !== null) {
                    $list[] = $dir;
                }
            }

            $i18n = $this->fs->normalizeTranslationDirectory(path('i18n')) ?? path('i18n');

            // Stamped before the files are listed: a file added meanwhile leaves a stamp older than the disk, so the next request lists again.
            // Added/removed files change their locale directory's mtime; a new module changes a root's,
            // a first `Resources/lang` of an existing module changes one of the directories on the way to it.
            $stamp = [];
            foreach ($this->translationDirectoryPatterns() as $pattern) {
                $prefix = dirname($pattern);
                while (str_contains($prefix, '*')) {
                    foreach ($this->fs->globSafe($prefix, GLOB_ONLYDIR | GLOB_NOSORT) as $path) {
                        $stamp[$path] = (int) ( @filemtime($path) ?: 0 );
                    }
                    $prefix = dirname($prefix);
                }
                $stamp[$prefix] = (int) ( @filemtime($prefix) ?: 0 );
            }
            foreach ([$i18n, ...$list] as $dir) {
                foreach ([$dir, ...$this->fs->globSafe($dir . '/*', GLOB_ONLYDIR)] as $path) {
                    $stamp[$path] = (int) ( @filemtime($path) ?: 0 );
                }
            }

            $dirs = [];
            foreach ($list as $dir) {
                $dirs[$dir] = $this->fs->scanTranslationDirFiles($dir);
            }

            $core = [];
            foreach ($this->fs->scanTranslationDirFiles($i18n) as $file) {
                $core[$file['locale']][] = $file;
            }

            return ['stamp' => $stamp, 'dirs' => $dirs, 'core' => $core];
        });
    }

    /** @return list<string> glob patterns of the lang directories of modules and admin packages */
    private function translationDirectoryPatterns(): array
    {
        return [
            path('app/Modules') . '/*/Resources/lang',
            path('app/Modules') . '/*/Admin/Resources/lang',
            path('app/Modules') . '/*/Admin/Package/Resources/lang',
            path('app/Core/Modules') . '/*/Resources/lang',
            path('app/Core/Modules/Admin/Packages') . '/*/Resources/lang',
        ];
    }

    /**
     * @return array<int,string>
     */
    protected function discoverKnownTranslationDirectories(): array
    {
        $result = [];
        $seen = [];

        $collect = function (array $patterns) use (&$result, &$seen): void {
            foreach ($patterns as $pattern) {
                foreach ($this->fs->globSafe($pattern, GLOB_NOSORT) as $dir) {
                    if (!is_dir($dir)) {
                        continue;
                    }

                    $normalized = rtrim(str_replace('\\', '/', $dir), '/');
                    if (isset($seen[$normalized])) {
                        continue;
                    }

                    $seen[$normalized] = true;
                    $result[] = $normalized;
                }
            }
        };

        $collect($this->translationDirectoryPatterns());

        sort($result);

        return $result;
    }
}
