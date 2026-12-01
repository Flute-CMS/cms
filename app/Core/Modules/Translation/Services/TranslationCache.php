<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Translation\Services;

use Flute\Core\Cache\SWRQueue;
use Flute\Core\Optimize\CompiledPaths;
use Flute\Core\Support\ProjectPath;

/**
 * Single owner of every translation cache artifact: the sources manifest, directory lists, compiled-sources manifest and catalogues.
 * All cache keys live here, so writers and invalidators cannot drift apart.
 * Per-directory md5 keys cannot be enumerated: full invalidation relies on cache_bump_epoch() and the 24h TTL.
 */
final class TranslationCache
{
    public const TTL = 24 * 60 * 60;

    private const ABANDONED_AFTER = 600;

    private const PREFIX_DIR = 'translation.dir.';
    private const PREFIX_COMPILED_SOURCES = 'translation.compiled.sources.';
    private const PREFIX_THEME = 'translation.theme.';

    /**
     * Compiled-sources manifests as read this request, to skip the shutdown write when nothing changed.
     * @var array<string,array<string,int>>
     */
    private array $compiledSourcesSnapshot = [];

    /**
     * Outside debug mode the manifest is compared with the disk once in this many seconds, not on every
     * request: the comparison is a stat of every translation directory and a cache read per language.
     */
    private const TRUST_SECONDS = 30;

    private bool $trusted = false;

    /** @param ?int $trustSeconds null = TRUST_SECONDS outside debug mode, none in it */
    public function __construct(
        private readonly TranslationFilesystem $fs,
        private ?int $trustSeconds = null,
    ) {
    }

    /** The manifest was compared with the disk moments ago: this request takes it, and the catalogues, as they are. */
    public function trusted(): bool
    {
        return $this->trusted;
    }

    private function trustSeconds(): int
    {
        return $this->trustSeconds ??= function_exists('is_debug') && !is_debug() ? self::TRUST_SECONDS : 0;
    }

    /** Where compiled catalogues go; a test run points `TRANSLATIONS_DIRECTORY` at its own folder. */
    public static function catalogueDirectory(): string
    {
        return ProjectPath::resolve(getenv('TRANSLATIONS_DIRECTORY') ?: 'storage/app/translations', path());
    }

    /**
     * Every known translation file in one opcache-served PHP array, rebuilt on a stamped mtime change, the TTL or cache:clear.
     * Edits inside an existing file need no rebuild: the Symfony catalogue checks its own resources in debug.
     *
     * @param callable(): array{stamp: array<string,int>, dirs: array<string,array<int,array<string,mixed>>>, core: array<string,array<int,array<string,mixed>>>} $build
     * @return array{built: int, stamp: array<string,int>, dirs: array<string,array<int,array<string,mixed>>>, core: array<string,array<int,array<string,mixed>>>}
     *
     * @mago-ignore analysis:mixed-operand,mixed-argument,invalid-return-statement
     */
    public function sources(callable $build): array
    {
        $file = $this->sourcesFile();
        $sources = is_file($file) ? CompiledPaths::includeFresh($file, static fn() => include $file) : null;

        if (
            is_array($sources)
            && is_int($sources['built'] ?? null)
            && is_array($sources['stamp'] ?? null)
            && is_array($sources['dirs'] ?? null)
            && is_array($sources['core'] ?? null)
            && $sources['built'] > ( time() - self::TTL )
            && $this->matchesDisk($file, $sources['stamp'])
        ) {
            return $sources;
        }

        $previous = is_array($sources) ? self::fingerprint($sources) : null;
        $sources = ['built' => time()] + $build();

        if ($previous !== self::fingerprint($sources)) {
            $this->dropAbandonedCatalogues();
        }

        try {
            CompiledPaths::writeAtomic($file, '<?php return ' . var_export($sources, true) . ';' . PHP_EOL);
        } catch (\RuntimeException $e) {
            logs()->warning('Translation sources manifest not written: ' . $e->getMessage());
        }

        return $sources;
    }

    /**
     * Which files a compiled catalogue was made from; part of its file name.
     *
     * @param array{dirs?: array<string,array<int,array<string,mixed>>>, core?: array<string,array<int,array<string,mixed>>>} $sources
     */
    public static function fingerprint(array $sources): string
    {
        $files = [];
        foreach ([...array_values($sources['dirs'] ?? []), ...array_values($sources['core'] ?? [])] as $list) {
            foreach ($list as $file) {
                $files[(string) $file['path']] = (int) $file['mtime'];
            }
        }
        ksort($files);

        return md5(serialize($files));
    }

    /**
     * The file set changed, so the catalogues of the previous set are never read again. The newest
     * stay for a while: a process that started before the change is still reading them.
     */
    private function dropAbandonedCatalogues(): void
    {
        foreach ($this->fs->globSafe(self::catalogueDirectory() . '/catalogue.*.php*') as $file) {
            if ((int) @filemtime($file) < ( time() - self::ABANDONED_AFTER )) {
                @unlink($file);
            }
        }
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function directoryFiles(string $directory, callable $scan, int $ttl): array
    {
        return (array) cache()->callback($this->directoryKey($directory), $scan, $ttl);
    }

    public function invalidateDirectory(string $directory): void
    {
        cache()->deleteImmediately($this->directoryKey($directory));
    }

    public function directoryMtime(string $directory): ?int
    {
        $value = cache()->get($this->directoryKey($directory) . '.dirmtime');

        return $value === null ? null : (int) $value;
    }

    public function storeDirectoryMtime(string $directory, int $mtime, int $ttl): void
    {
        cache()->set($this->directoryKey($directory) . '.dirmtime', $mtime, $ttl);
    }

    /**
     * @return array<string,int> path => mtime
     */
    public function compiledSources(string $locale): array
    {
        if (!array_key_exists($locale, $this->compiledSourcesSnapshot)) {
            $this->compiledSourcesSnapshot[$locale] = (array) cache()->get(self::PREFIX_COMPILED_SOURCES . $locale, []);
        }

        return $this->compiledSourcesSnapshot[$locale];
    }

    /**
     * Locales whose compiled catalogue is stale: a source file is new, or newer than the compiled-sources manifest.
     *
     * @param array<string,array<string,int>> $filesByLocale locale => [path => mtime]
     * @return array<int,string>
     */
    public function localesNeedingRecompile(array $filesByLocale): array
    {
        $stale = [];

        foreach ($filesByLocale as $locale => $pathsWithMtime) {
            $previous = $this->compiledSources($locale);

            foreach ($pathsWithMtime as $path => $mtime) {
                if (!array_key_exists($path, $previous) || $previous[$path] < $mtime) {
                    $stale[] = $locale;

                    break;
                }
            }
        }

        return $stale;
    }

    /**
     * Persist the compiled-sources manifest, skipping the write when nothing changed (one write per locale per request otherwise).
     *
     * @param array<string,array<string,int>> $filesByLocale locale => [path => mtime]
     */
    public function persistDiscoveredSources(array $filesByLocale): void
    {
        foreach ($filesByLocale as $locale => $paths) {
            $existing = $this->compiledSources($locale);
            $updated = array_replace($existing, $paths);

            if ($updated == $existing) {
                continue;
            }

            $this->compiledSourcesSnapshot[$locale] = $updated;
            cache()->set(self::PREFIX_COMPILED_SOURCES . $locale, $updated, self::TTL);
        }
    }

    public function flushCompiledCatalogue(string $locale): void
    {
        $dir = self::catalogueDirectory();

        foreach (['.php', '.php.meta'] as $suffix) {
            foreach ($this->fs->globSafe($dir . '/catalogue.' . $locale . '.*' . $suffix) as $file) {
                @unlink($file);
            }
        }
    }

    /**
     * Full invalidation for module install, update, remove and explicit cache clears; also bump the cache epoch (md5 keys).
     *
     * @param iterable<int,string> $locales
     */
    public function flushAll(iterable $locales): void
    {
        foreach ($this->fs->globSafe(self::catalogueDirectory() . '/catalogue.*.php*') as $file) {
            @unlink($file);
        }

        @unlink($this->sourcesFile());

        foreach ($locales as $locale) {
            cache()->deleteImmediately(self::PREFIX_COMPILED_SOURCES . $locale);
            unset($this->compiledSourcesSnapshot[$locale]);
        }
    }

    /**
     * A marker next to the manifest holds the moment it was last compared with the disk: within the trust
     * window it is taken as it is. The manifest itself keeps its mtime: opcache compiles a touched file again
     * and the old copy stays in its memory as waste until it fills up and restarts.
     *
     * @param array<string,int> $stamp
     */
    private function matchesDisk(string $file, array $stamp): bool
    {
        $trust = $this->trustSeconds();

        if ($trust > 0 && (int) @filemtime($file . '.checked') > ( time() - $trust )) {
            return $this->trusted = true;
        }

        // Compared after the response: a stat of every lang directory is a tenth of a second where open_basedir
        // switches the path cache off, and a quiet site would pay it on every visit.
        if ($trust > 0 && PHP_SAPI !== 'cli' && is_file($file . '.checked')) {
            SWRQueue::queue('translation.sources', function () use ($file, $stamp): void {
                $this->stampFresh($stamp) ? @touch($file . '.checked') : @unlink($file . '.checked');
            });

            return $this->trusted = true;
        }

        if (!$this->stampFresh($stamp)) {
            return false;
        }

        if ($trust > 0) {
            @touch($file . '.checked');
        }

        return true;
    }

    /** @param array<string,int> $stamp */
    private function stampFresh(array $stamp): bool
    {
        foreach ($stamp as $path => $mtime) {
            if (( @filemtime($path) ?: 0 ) !== $mtime) {
                return false;
            }
        }

        return true;
    }

    /**
     * A theme's merged texts, keyed by its files and their mtimes: an edit is read at once, nothing to invalidate.
     *
     * @param list<string> $files
     * @param callable(list<string>): array<string, string> $read
     * @return array<array-key, mixed>
     */
    public function themeTexts(array $files, callable $read): array
    {
        if ($files === []) {
            return [];
        }

        $stamp = [];
        foreach ($files as $file) {
            $stamp[$file] = (int) ( @filemtime($file) ?: 0 );
        }

        return (array) cache()->callback(
            self::PREFIX_THEME . md5(serialize($stamp)),
            static fn() => $read($files),
            self::TTL,
        );
    }

    private function sourcesFile(): string
    {
        return self::catalogueDirectory() . '/sources.php';
    }

    private function directoryKey(string $directory): string
    {
        return self::PREFIX_DIR . md5($directory);
    }
}
