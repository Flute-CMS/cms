<?php

declare(strict_types = 1);

namespace Flute\Core\Optimize;

final class CompiledPaths
{
    /** Seconds OPcache refuses to cache a freshly written file; computed once, 0 when it cannot matter. */
    private static ?int $freshWindow = null;

    /** @var array<string, true> files past the window: one page includes a small component view dozens of times */
    private static array $old = [];

    public static function root(): string
    {
        $base = defined('BASE_PATH') ? \BASE_PATH : dirname(__DIR__, 3) . DIRECTORY_SEPARATOR;

        return $base . 'storage' . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'compiled';
    }

    public static function config(): string
    {
        return self::root() . DIRECTORY_SEPARATOR . 'config.php';
    }

    public static function listeners(): string
    {
        return self::root() . DIRECTORY_SEPARATOR . 'listeners.php';
    }

    public static function providers(): string
    {
        return self::root() . DIRECTORY_SEPARATOR . 'providers.php';
    }

    /**
     * Writes a generated PHP file atomically (tmp + rename) and drops its opcache entry for this SAPI only.
     * The drop is load-bearing: OPcache never recompiles a path it already holds a valid entry for, so a
     * rewrite without it keeps executing the previous content until a reload on a validate_timestamps=0
     * host, timestamps or not when the rewrite lands within the same mtime second. A file written from
     * CLI needs an FPM reload in production: other SAPIs keep their own opcache.
     */
    public static function writeAtomic(string $path, string $contents): void
    {
        $directory = dirname($path);
        if (!is_dir($directory) && !@mkdir($directory, 0o775, true) && !is_dir($directory)) {
            throw new \RuntimeException("Failed to create directory {$directory}");
        }

        $temp = $directory . DIRECTORY_SEPARATOR . '.tmp-' . bin2hex(random_bytes(8)) . '.php';
        if (file_put_contents($temp, $contents, LOCK_EX) === false) {
            throw new \RuntimeException("Failed to write compiled artifact to {$path}");
        }

        if (!rename($temp, $path)) {
            @unlink($temp);
            throw new \RuntimeException("Failed to publish compiled artifact to {$path}");
        }

        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($path, true);
        }
    }

    /**
     * Includes a PHP file the engine itself wrote atomically — `writeAtomic`, the Blade compiler's
     * tmp+rename, a dumped translation catalogue. While such a file is younger than
     * `opcache.file_update_protection` OPcache refuses to cache it, and every request re-parses it
     * until the window passes (measured ×2.5 on the request tail of a cold site); for that window the
     * file is compiled into the cache behind a protection lifted around the compile alone, and the
     * include always runs with the protection back on. A file that can appear half-written — any
     * non-atomic writer — must never come through here: the protection is what keeps a mid-write copy
     * out of the cache, and nothing this include executes ever runs inside the lift.
     *
     * @template T
     * @param callable(): T $include
     * @return T
     */
    public static function includeFresh(string $path, callable $include): mixed
    {
        $window = self::freshWindow();

        if ($window === 0) {
            return $include();
        }

        if (isset(self::$old[$path])) {
            return $include();
        }

        $mtime = @filemtime($path);

        if ($mtime === false || ( time() - $mtime ) >= $window) {
            self::$old[$path] = true;

            return $include();
        }

        self::compileYoung($path);

        return $include();
    }

    /**
     * Warms an atomically written PHP file into this process's OPcache without executing it. The
     * translator's catalogue is included by Symfony privately, so the warm compiles the file before
     * that include: the multi-megabyte parse happens once, not on every request of the young-file
     * window. No-op on a file that is already old and without OPcache.
     */
    public static function warmFresh(string $path): void
    {
        $window = self::freshWindow();

        if ($window === 0) {
            return;
        }

        $mtime = @filemtime($path);

        if ($mtime !== false && ( time() - $mtime ) < $window) {
            self::compileYoung($path);
        }
    }

    /**
     * A young file is compiled into OPcache behind a protection lifted around the compile alone — a
     * pure compile runs no view code, so a concurrent non-atomic writer cannot have a mid-write copy
     * cached, and any execution the caller performs happens strictly after the protection is back.
     * The stale-entry risk a rewrite carries is handled where it is created: every writer of these
     * files drops its own SAPI's entry at publication (`writeAtomic`, `CompiledViewFilesystem`), the
     * fingerprint-named artifacts never rewrite a live path, and the translation manifest re-checks
     * the stamps it serves. What a write from another SAPI (the console, cron) leaves behind on a
     * validate_timestamps=0 host is the documented reload case; this read never guesses at it.
     */
    private static function compileYoung(string $path): void
    {
        $restore = ini_get('opcache.file_update_protection');

        if ($restore === false || ini_set('opcache.file_update_protection', '0') === false) {
            return;
        }

        try {
            @opcache_compile_file($path);
        } finally {
            ini_set('opcache.file_update_protection', $restore);
        }
    }

    private static function freshWindow(): int
    {
        return self::$freshWindow ??= self::readFreshWindow();
    }

    private static function readFreshWindow(): int
    {
        $usable =
            function_exists('opcache_compile_file')
            && function_exists('ini_get')
            && function_exists('ini_set')
            && filter_var(ini_get('opcache.enable'), \FILTER_VALIDATE_BOOL)
            && ( PHP_SAPI !== 'cli' || filter_var(ini_get('opcache.enable_cli'), \FILTER_VALIDATE_BOOL) );

        if (!$usable) {
            return 0;
        }

        return max(0, (int) ( ini_get('opcache.file_update_protection') ?: 0 ));
    }
}
