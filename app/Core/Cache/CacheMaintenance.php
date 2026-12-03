<?php

declare(strict_types = 1);

namespace Flute\Core\Cache;

use Flute\Core\Services\FileLockService;
use Flute\Core\Template\Template;
use Flute\Core\Template\TemplateCompiler;
use Throwable;

final class CacheMaintenance
{
    private const MARKER_FILE = 'app/cache_prune_last';

    private const LOCK_FILE = 'app/cache_prune.lock';

    private const INTERVAL_SECONDS = 86400;

    private const RETRY_DELAY_SECONDS = 600;

    private const LOCK_MAX_AGE_SECONDS = 3600;

    public static function markDue(): void
    {
        @unlink(self::storagePath(self::MARKER_FILE));
    }

    public static function stamp(): void
    {
        @file_put_contents(self::storagePath(self::MARKER_FILE), (string) time(), LOCK_EX);
    }

    public static function isDue(): bool
    {
        $last = (int) @file_get_contents(self::storagePath(self::MARKER_FILE));

        return ( time() - $last ) >= self::INTERVAL_SECONDS;
    }

    /**
     * @return array{deleted_files:int,deleted_dirs:int,freed_bytes:int,completed:bool}|null
     */
    public static function runIfDue(int $budgetMs = 400): ?array
    {
        if (!self::isDue()) {
            return null;
        }

        $handle = FileLockService::acquireLock(self::storagePath(self::LOCK_FILE));
        if ($handle === false) {
            return null;
        }

        try {
            $stats = self::run($budgetMs);
        } finally {
            FileLockService::releaseLock($handle);
        }

        $stamp = $stats['completed'] ? time() : time() - self::INTERVAL_SECONDS + self::RETRY_DELAY_SECONDS;
        @file_put_contents(self::storagePath(self::MARKER_FILE), (string) $stamp, LOCK_EX);

        return $stats;
    }

    /**
     * @return array{deleted_files:int,deleted_dirs:int,freed_bytes:int,completed:bool}
     */
    public static function run(int $budgetMs = 30000): array
    {
        $deadline = microtime(true) + ( max(100, $budgetMs) / 1000 );
        $stats = ['deleted_files' => 0, 'deleted_dirs' => 0, 'freed_bytes' => 0, 'completed' => true];

        try {
            if (function_exists('cache_sweep_old_epochs')) {
                cache_sweep_old_epochs(self::currentEpoch());
            }

            foreach (CacheArtifacts::orphanSweepDirs() as $dir) {
                $stats['deleted_dirs'] += OrphanSweeper::sweep($dir, self::LOCK_MAX_AGE_SECONDS);
            }

            // Where the driver writes: CACHE_DIRECTORY moves it out of storage/app.
            $cache = function_exists('config') ? config('cache') : null;
            $dir = is_array($cache) && is_string($cache['directory'] ?? null)
                ? $cache['directory']
                : self::storagePath('app/cache');
            $stale = is_array($cache) && is_string($cache['stale_directory'] ?? null)
                ? $cache['stale_directory']
                : $dir . '_stale';

            foreach ([$dir, $stale] as $each) {
                self::pruneExpiredCacheFiles($each, $deadline, $stats);
            }

            self::pruneLockFiles(FileLockService::directory(), $stats);
            self::pruneStaleAssets($deadline, $stats);
            self::prunePreviewViews($deadline, $stats);
        } catch (Throwable $e) {
            if (function_exists('logs')) {
                logs()->warning('Cache maintenance failed: ' . $e->getMessage());
            }
        }

        if (microtime(true) >= $deadline) {
            $stats['completed'] = false;
        }

        DiskGuard::reset();

        return $stats;
    }

    /**
     * @return array<string, array{bytes:int, files:int, capped:bool}>
     */
    public static function directoryStats(int $maxFiles = 100000): array
    {
        $targets = CacheArtifacts::directories();
        $targets['blade-views'] = Template::compiledDirectory();
        $targets['logs'] = self::storagePath('logs');

        $out = [];
        foreach ($targets as $label => $dir) {
            $bytes = 0;
            $files = 0;
            $capped = false;

            if (is_dir($dir)) {
                foreach (self::iterateFiles($dir) as $file) {
                    $bytes += (int) $file->getSize();
                    $files++;

                    if ($files >= $maxFiles) {
                        $capped = true;

                        break;
                    }
                }
            }

            $out[$label] = ['bytes' => $bytes, 'files' => $files, 'capped' => $capped];
        }

        return $out;
    }

    /**
     * @param array{deleted_files:int,deleted_dirs:int,freed_bytes:int,completed:bool} $stats
     */
    private static function pruneExpiredCacheFiles(string $dir, float $deadline, array &$stats): void
    {
        if (!is_dir($dir)) {
            return;
        }

        $now = time();

        foreach (self::iterateFiles($dir) as $file) {
            if (microtime(true) >= $deadline) {
                $stats['completed'] = false;

                return;
            }

            $path = $file->getPathname();

            if (
                str_ends_with($path, '.lock')
                || str_contains($path, DIRECTORY_SEPARATOR . 'locks' . DIRECTORY_SEPARATOR)
            ) {
                continue;
            }

            $h = @fopen($path, 'r');
            if ($h === false) {
                continue;
            }

            $expiresAt = (int) fgets($h);
            fclose($h);

            if ($expiresAt > 0 && $now >= $expiresAt) {
                $size = (int) $file->getSize();
                if (@unlink($path)) {
                    $stats['deleted_files']++;
                    $stats['freed_bytes'] += $size;
                }
            }
        }
    }

    /**
     * @param array{deleted_files:int,deleted_dirs:int,freed_bytes:int,completed:bool} $stats
     */
    private static function pruneLockFiles(string $lockDir, array &$stats): void
    {
        if (!is_dir($lockDir)) {
            return;
        }

        $threshold = time() - self::LOCK_MAX_AGE_SECONDS;

        foreach (glob($lockDir . '/*.lock') ?: [] as $file) {
            $mtime = @filemtime($file);

            if ($mtime !== false && $mtime < $threshold && @unlink($file)) {
                $stats['deleted_files']++;
            }
        }
    }

    /**
     * @param array{deleted_files:int,deleted_dirs:int,freed_bytes:int,completed:bool} $stats
     */
    private static function pruneStaleAssets(float $deadline, array &$stats): void
    {
        $days = 7;
        if (function_exists('config')) {
            $days = max(1, (int) config('cache.stale_asset_days', 7));
        }

        $threshold = time() - ( $days * 86400 );

        foreach (['css', 'js', 'img'] as $type) {
            if (!self::pruneOlderThan(
                self::publicPath('assets/' . $type . '/cache_stale'),
                $threshold,
                $deadline,
                $stats,
            )) {
                return;
            }
        }
    }

    /**
     * Views compiled for a draft theme's preview are compiled again on demand; nothing else removes them.
     *
     * @param array{deleted_files:int,deleted_dirs:int,freed_bytes:int,completed:bool} $stats
     */
    private static function prunePreviewViews(float $deadline, array &$stats): void
    {
        $dir = Template::compiledDirectory() . '/' . TemplateCompiler::PREVIEWS;
        self::pruneOlderThan($dir, time() - self::INTERVAL_SECONDS, $deadline, $stats);
    }

    /**
     * @param array{deleted_files:int,deleted_dirs:int,freed_bytes:int,completed:bool} $stats
     *
     * @return bool false when the deadline ran out
     */
    private static function pruneOlderThan(string $dir, int $threshold, float $deadline, array &$stats): bool
    {
        if (!is_dir($dir)) {
            return true;
        }

        foreach (self::iterateFiles($dir) as $file) {
            if (microtime(true) >= $deadline) {
                $stats['completed'] = false;

                return false;
            }

            $mtime = $file->getMTime();
            if ($mtime !== false && $mtime < $threshold) {
                $size = (int) $file->getSize();
                if (@unlink($file->getPathname())) {
                    $stats['deleted_files']++;
                    $stats['freed_bytes'] += $size;
                }
            }
        }

        return true;
    }

    /**
     * @return \Generator<\SplFileInfo>
     */
    private static function iterateFiles(string $dir): \Generator
    {
        try {
            $inner = new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS);
            $iterator = new \RecursiveIteratorIterator($inner, \RecursiveIteratorIterator::LEAVES_ONLY);
            $iterator->rewind();

            while ($iterator->valid()) {
                $file = $iterator->current();

                if ($file instanceof \SplFileInfo && $file->isFile()) {
                    yield $file;
                }

                $iterator->next();
            }
        } catch (Throwable) {
            return;
        }
    }

    private static function currentEpoch(): int
    {
        $content = @file_get_contents(cache_epoch_path());

        return is_string($content) && $content !== '' ? (int) trim($content) : 0;
    }

    private static function storagePath(string $relative): string
    {
        if (function_exists('storage_path')) {
            return storage_path($relative);
        }

        return ( defined('BASE_PATH') ? BASE_PATH : '' ) . 'storage/' . $relative;
    }

    private static function publicPath(string $relative): string
    {
        if (function_exists('public_path')) {
            return public_path($relative);
        }

        return ( defined('BASE_PATH') ? BASE_PATH : '' ) . 'public/' . $relative;
    }
}
