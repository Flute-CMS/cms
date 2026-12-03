<?php

declare(strict_types = 1);

namespace Flute\Core\Update\Package;

/** What a core release replaces on a site; everything else belongs to the site. */
final class OwnedPaths
{
    /** Swapped whole by rename. */
    public const DIRS = ['app/Core', 'app/Helpers', 'bootstrap', 'vendor', 'i18n', 'packages', 'app/Themes/standard'];

    /** Replaced file by file; files the site wrote there stay. */
    public const TREES = ['public/assets'];

    public const FILES = [
        'index.php',
        'public/index.php',
        'public/sw.js',
        'public/meta.json',
        'public/maintenance.html',
        'public/maintenance-check.php',
        'public/vendor-install.php',
        'public/update.php',
        'flute',
        'composer.json',
        'composer.lock',
    ];

    /** Engine data that lives under storage. */
    public const DATA = ['storage/app/icons/sprites'];

    public const SEED_IF_ABSENT = ['public/.htaccess', 'public/favicon.ico'];

    /** Site data no release may own, contain or replace; only DATA entries may sit inside storage. */
    public const KEPT = [
        'config',
        'config-dev',
        'storage',
        'storage/app/update',
        'storage/logs',
        'app/Modules',
        'public/assets/uploads',
        '.env',
    ];

    /** Shared by the engine and the site: a release may own a child, never the whole. */
    public const SHARED = ['app/Themes'];

    public const KINDS = ['dirs', 'trees', 'files', 'data', 'seed_if_absent'];

    /** @param array<string, list<string>>|null $owned manifest `owned`; the lists above when null */
    public static function isOwned(string $path, ?array $owned = null): bool
    {
        $owned ??= [
            'dirs' => self::DIRS,
            'trees' => self::TREES,
            'files' => self::FILES,
            'data' => self::DATA,
            'seed_if_absent' => self::SEED_IF_ABSENT,
        ];

        if (!self::isSafe($path) || self::isKept($path, inData: false) && !self::within($path, $owned['data'] ?? [])) {
            return false;
        }

        return (
            in_array($path, [...( $owned['files'] ?? [] ), ...( $owned['seed_if_absent'] ?? [] )], true)
            || self::within($path, [
                ...( $owned['dirs'] ?? [] ),
                ...( $owned['trees'] ?? [] ),
                ...( $owned['data'] ?? [] ),
            ])
        );
    }

    /** May a release declare this path as owned of the given kind? */
    public static function mayOwn(string $kind, string $path): bool
    {
        if (!in_array($kind, self::KINDS, true) || !self::isSafe($path)) {
            return false;
        }

        foreach ([...self::KEPT, ...self::SHARED] as $root) {
            $contains = str_starts_with($root . '/', $path . '/');
            if ($contains && $kind !== 'trees' || $path === $root) {
                return false;
            }
        }

        return !self::isKept($path, inData: $kind === 'data');
    }

    public static function isSafe(string $path): bool
    {
        if (
            $path === ''
            || str_contains($path, "\0")
            || str_contains($path, '\\')
            || preg_match('#^[A-Za-z]:#', $path)
        ) {
            return false;
        }

        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                return false;
            }
        }

        return true;
    }

    private static function isKept(string $path, bool $inData): bool
    {
        foreach (self::KEPT as $kept) {
            if ($path === $kept || str_starts_with($path, $kept . '/') && !( $inData && $kept === 'storage' )) {
                return true;
            }
        }

        return false;
    }

    /** @param list<string> $roots */
    private static function within(string $path, array $roots): bool
    {
        foreach ($roots as $root) {
            if (str_starts_with($path, $root . '/')) {
                return true;
            }
        }

        return false;
    }
}
