<?php

declare(strict_types = 1);

namespace Flute\Core\Support;

/**
 * Keeps critical writable directories group-writable and never world-writable. Run as root (CLI/cron), it hands what it
 * creates, and what root owns, to the owner of the folder it lies in, so the web server can still write there; the
 * world bit of an existing folder is dropped only by the web user owning it. Anything it cannot fix,
 * getPermissionProblems() reports. Runs at most once an hour, tracked by a stamp file.
 */
class StoragePermissionFixer
{
    private const STAMP_FILE =
        'storage'
            . DIRECTORY_SEPARATOR
            . 'app'
            . DIRECTORY_SEPARATOR
            . 'cache'
            . DIRECTORY_SEPARATOR
            . '.perms_checked';

    private const CHECK_INTERVAL = 3600;

    public const DIR_MODE = 0o775;

    public const FILE_MODE = 0o664;

    private static ?bool $root = null;

    /**
     * Designed to be called early in bootstrap — must be fast and never throw.
     */
    public static function ensurePermissions(string $basePath): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            return;
        }

        $stampFile = $basePath . self::STAMP_FILE;

        if (is_file($stampFile) && ( time() - (int) @filemtime($stampFile) ) < self::CHECK_INTERVAL) {
            return;
        }

        $dirs = [
            $basePath . 'storage',
            $basePath . 'storage' . DIRECTORY_SEPARATOR . 'logs',
            $basePath . 'storage' . DIRECTORY_SEPARATOR . 'cache',
            $basePath . 'storage' . DIRECTORY_SEPARATOR . 'app',
            $basePath . 'storage' . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'cache',
            $basePath . 'storage' . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'cache_stale',
            $basePath
                . 'storage'
                . DIRECTORY_SEPARATOR
                . 'app'
                . DIRECTORY_SEPARATOR
                . 'cache'
                . DIRECTORY_SEPARATOR
                . 'locks',
            $basePath . 'storage' . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'views',
            $basePath . 'storage' . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'temp',
            $basePath . 'storage' . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'translations',
            $basePath . 'app' . DIRECTORY_SEPARATOR . 'Modules',
            $basePath . 'app' . DIRECTORY_SEPARATOR . 'Themes',
            $basePath . 'config',
        ];

        $handedOver = true;
        foreach ($dirs as $dir) {
            $handedOver = self::repairDir($dir) && $handedOver;
        }

        $cacheDir = $basePath . 'storage' . DIRECTORY_SEPARATOR . 'cache';
        if (is_dir($cacheDir)) {
            $entries = @scandir($cacheDir);
            if ($entries !== false) {
                foreach ($entries as $entry) {
                    if ($entry === '.' || $entry === '..') {
                        continue;
                    }
                    $sub = $cacheDir . DIRECTORY_SEPARATOR . $entry;
                    if (is_dir($sub)) {
                        self::repairDir($sub);
                    }
                }
            }
        }

        self::dropStaleLocks($basePath);

        $appCacheDir = $basePath . 'storage' . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'cache';
        if (is_dir($appCacheDir) && is_readable($appCacheDir)) {
            $entries = @scandir($appCacheDir);
            if ($entries !== false) {
                foreach ($entries as $entry) {
                    if ($entry === '.' || $entry === '..' || $entry === 'locks') {
                        continue;
                    }
                    $file = $appCacheDir . DIRECTORY_SEPARATOR . $entry;
                    if (is_file($file) && !is_writable($file)) {
                        @unlink($file);
                    }
                }
            }
        }

        $appDir = $basePath . 'storage' . DIRECTORY_SEPARATOR . 'app';
        if (is_dir($appDir) && is_readable($appDir)) {
            $entries = @scandir($appDir);
            if ($entries !== false) {
                foreach ($entries as $entry) {
                    if ($entry === '.' || $entry === '..') {
                        continue;
                    }
                    $file = $appDir . DIRECTORY_SEPARATOR . $entry;
                    if (is_file($file) && !is_writable($file)) {
                        @unlink($file);
                    }
                }
            }
        }

        // A folder root created for nobody it could name, or left world-writable, is checked again next time.
        // A link in place of the stamp would point root's chmod and chown at whatever it names.
        if ($handedOver && !is_link($stampFile)) {
            @touch($stampFile);
            @chmod($stampFile, self::FILE_MODE);
            // Owned by root, the stamp could never be renewed by the site, which would then check on every request.
            $owner = self::runsAsRoot() ? self::inheritedOwner($stampFile) : null;
            if ($owner !== null) {
                @lchown($stampFile, $owner[0]);
                @lchgrp($stampFile, $owner[1]);
            }
        }
    }

    /**
     * Force-fixes storage and cache now, recursively including lock files; unlike ensurePermissions() it does not wait for the stamp.
     */
    public static function fixAfterModuleAction(string $basePath): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            return;
        }

        $lockDir =
            $basePath
            . 'storage'
            . DIRECTORY_SEPARATOR
            . 'app'
            . DIRECTORY_SEPARATOR
            . 'cache'
            . DIRECTORY_SEPARATOR
            . 'locks';

        if (is_dir($lockDir)) {
            self::dropStaleLocks($basePath);
            self::repairDir($lockDir);
        }

        $cacheDir = $basePath . 'storage' . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'cache';
        if (is_dir($cacheDir)) {
            self::repairDir($cacheDir);
        }

        $sysCacheDir = $basePath . 'storage' . DIRECTORY_SEPARATOR . 'cache';
        if (is_dir($sysCacheDir)) {
            $entries = @scandir($sysCacheDir);
            if ($entries !== false) {
                foreach ($entries as $entry) {
                    if ($entry === '.' || $entry === '..') {
                        continue;
                    }
                    $sub = $sysCacheDir . DIRECTORY_SEPARATOR . $entry;
                    if (is_dir($sub)) {
                        self::repairDir($sub);
                    }
                }
            }
        }

        $stampFile = $basePath . self::STAMP_FILE;
        @unlink($stampFile);
    }

    /**
     * @return array<string, string> path => problem description
     */
    public static function getPermissionProblems(string $basePath): array
    {
        if (PHP_OS_FAMILY === 'Windows') {
            return [];
        }

        $problems = [];

        $writableDirs = [
            'storage',
            'storage' . DIRECTORY_SEPARATOR . 'logs',
            'storage' . DIRECTORY_SEPARATOR . 'app',
            'storage' . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'cache',
            'storage' . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'cache' . DIRECTORY_SEPARATOR . 'locks',
            'storage' . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'views',
            'storage' . DIRECTORY_SEPARATOR . 'cache',
            'app' . DIRECTORY_SEPARATOR . 'Modules',
            'app' . DIRECTORY_SEPARATOR . 'Themes',
            'config',
        ];

        foreach ($writableDirs as $relDir) {
            $dir = $basePath . $relDir;
            if (!is_dir($dir)) {
                continue;
            }
            if (!is_writable($dir)) {
                $problems[$relDir] = 'not_writable';
            } elseif (( (int) @fileperms($dir) & 0o002 ) !== 0) {
                $problems[$relDir] = 'world_writable';
            }
        }

        $lockDir =
            $basePath
            . 'storage'
            . DIRECTORY_SEPARATOR
            . 'app'
            . DIRECTORY_SEPARATOR
            . 'cache'
            . DIRECTORY_SEPARATOR
            . 'locks';
        if (is_dir($lockDir)) {
            $files = @scandir($lockDir);
            if ($files !== false) {
                foreach ($files as $file) {
                    if ($file === '.' || $file === '..') {
                        continue;
                    }
                    $path = $lockDir . DIRECTORY_SEPARATOR . $file;
                    if (is_file($path) && !is_writable($path)) {
                        $problems['cache/locks/' . $file] = 'lock_not_writable';
                        break;
                    }
                }
            }
        }

        return $problems;
    }

    /** @return bool false when root created the folder and found no site user to give it to */
    private static function repairDir(string $dir): bool
    {
        $created = !is_dir($dir) && @mkdir($dir, self::DIR_MODE, true);
        if ($created) {
            @chmod($dir, self::DIR_MODE);
        }
        if (!is_dir($dir)) {
            return true;
        }

        // A linked folder is someone else's: its owner and mode are not this site's to change.
        if (is_link($dir)) {
            return true;
        }

        if (self::runsAsRoot()) {
            // A new folder takes its parent's owner and group, as the web user already writes there; so does one root
            // owns, which no web user writes to through its owner. Who serves the site is not known here: the world
            // bit of an existing folder is left to tighten(), which runs as that user, and the stamp is not written.
            $owner = $created || @fileowner($dir) === 0 ? self::inheritedOwner($dir) : null;
            if ($owner !== null && ( @fileowner($dir) !== $owner[0] || @filegroup($dir) !== $owner[1] )) {
                @lchown($dir, $owner[0]);
                @lchgrp($dir, $owner[1]);
            }
            $perms = (int) @fileperms($dir) & 0o7777;
            $wanted = ( $perms | 0o070 ) & ( $created && $owner !== null ? ~0o002 : 0o7777 );
            if ($wanted !== $perms) {
                @chmod($dir, $wanted);
            }
            if ($created && $owner === null) {
                error_log(
                    'Flute: '
                    . $dir
                    . ' was created by root inside a root:root folder; give it to the web server user.',
                );

                return false;
            }

            return ( $wanted & 0o002 ) === 0;
        }

        if (!is_writable($dir)) {
            @chmod($dir, self::DIR_MODE);
        }
        if (!$created) {
            self::tighten($dir);
        }

        return true;
    }

    /**
     * A folder an older version left world-writable loses that bit only from inside a web request, whose user is the
     * one the site writes as, and only when that user owns it with u+w: only the owner may chmod, and it keeps writing
     * afterwards. Otherwise it stays as it is and getPermissionProblems() names it.
     */
    private static function tighten(string $dir): void
    {
        if (PHP_SAPI === 'cli' || self::runsAsRoot()) {
            return;
        }

        $uid = function_exists('posix_geteuid') ? posix_geteuid() : self::probedUid();
        if (self::tightenable($dir, $uid)) {
            @chmod($dir, (int) @fileperms($dir) & 0o7777 & ~0o002);
        }
    }

    public static function tightenable(string $dir, ?int $uid): bool
    {
        clearstatcache(true, $dir);
        $perms = (int) @fileperms($dir) & 0o7777;

        return $uid !== null && ( $perms & 0o002 ) !== 0 && ( $perms & 0o200 ) !== 0 && @fileowner($dir) === $uid;
    }

    /** A lock file this process cannot write blocks every lock on its key: it goes, and the next lock makes a new one. */
    private static function dropStaleLocks(string $basePath): void
    {
        $lockDir =
            $basePath
            . 'storage'
            . DIRECTORY_SEPARATOR
            . 'app'
            . DIRECTORY_SEPARATOR
            . 'cache'
            . DIRECTORY_SEPARATOR
            . 'locks';
        $files = is_dir($lockDir) ? @scandir($lockDir) : false;

        foreach ($files === false ? [] : $files as $file) {
            $path = $lockDir . DIRECTORY_SEPARATOR . $file;
            if ($file !== '.' && $file !== '..' && is_file($path) && !is_writable($path)) {
                @unlink($path);
            }
        }
    }

    /**
     * Owner and group of the folder `$dir` was created in; null when that is root:root and so names no web user.
     *
     * @return null|array{int, int}
     */
    public static function inheritedOwner(string $dir): ?array
    {
        $parent = dirname($dir);
        $owner = @fileowner($parent);
        $group = @filegroup($parent);

        return $owner === false || $group === false || $owner === 0 && $group === 0 ? null : [$owner, $group];
    }

    private static function runsAsRoot(): bool
    {
        return self::$root ??= ( function_exists('posix_geteuid') ? posix_geteuid() : self::probedUid() ) === 0;
    }

    /** @internal without posix: a new file belongs to the effective user */
    public static function probedUid(): ?int
    {
        $probe = @tempnam(sys_get_temp_dir(), 'flute-uid');
        if ($probe === false) {
            return null;
        }
        $owner = @fileowner($probe);
        @unlink($probe);

        return $owner === false ? null : $owner;
    }
}
