<?php

declare(strict_types = 1);

namespace Flute\Core\Cache;

use FilesystemIterator;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;

/** What `cache:clear` and the admin "Clear cache" button run. */
final class CacheClearer
{
    /**
     * @param null|array{directories: array<string, string>, globs: array<string, string>, fullGlobs: array<string, string>, sweep: list<string>} $paths
     *        {@see CacheArtifacts} when null; a test points it at a scratch folder
     */
    public function __construct(
        private readonly ?array $paths = null,
    ) {
    }

    /**
     * Retires the running workers (the cache epoch) and empties every cache artifact; full also drops proxies and logs.
     *
     * @throws IOException
     */
    public function clear(bool $full = false): void
    {
        SWRQueue::flush();

        if (function_exists('cache_bump_epoch')) {
            cache_bump_epoch();
        }
        if (function_exists('cache_warmup_mark')) {
            cache_warmup_mark();
        }

        $this->removeArtifacts($full);
    }

    /**
     * The on-disk half of {@see clear()}: leaves the cache epoch the workers watch alone.
     *
     * @throws IOException
     */
    public function removeArtifacts(bool $full = false): void
    {
        $paths = $this->paths ?? [
            'directories' => CacheArtifacts::directories(),
            'globs' => CacheArtifacts::globs(),
            'fullGlobs' => CacheArtifacts::fullGlobs(),
            'sweep' => CacheArtifacts::orphanSweepDirs(),
        ];
        $filesystem = new Filesystem();

        // An explicit clear wipes everything: no stale fallback survives it.
        foreach ($paths['directories'] as $dir) {
            $this->emptyDirectory($filesystem, $dir);
        }

        foreach ($full ? $paths['globs'] + $paths['fullGlobs'] : $paths['globs'] as $pattern) {
            $files = glob($pattern);
            if ($files) {
                $filesystem->remove($files);
            }
        }

        // ".!XXXXX" dirs left by an interrupted Filesystem::remove(); 60 s keeps clear of another process's rename.
        foreach ($paths['sweep'] as $dir) {
            OrphanSweeper::sweep($dir, 60);
        }
    }

    private function emptyDirectory(Filesystem $filesystem, string $dir): void
    {
        if (is_dir($dir)) {
            // Emptied, not removed: the folder may be a mount point.
            $filesystem->remove(new FilesystemIterator($dir));
        }

        @mkdir($dir, 0o775, true);
        $this->fixPermissions($dir);
    }

    private function fixPermissions(string $path): void
    {
        if (!function_exists('posix_getuid') || posix_getuid() !== 0) {
            return;
        }

        $user = posix_getpwnam('www-data');
        if ($user) {
            @chown($path, $user['uid']);
            @chgrp($path, $user['gid']);
        }
    }
}
