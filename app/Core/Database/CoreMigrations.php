<?php

declare(strict_types = 1);

namespace Flute\Core\Database;

/**
 * Core migrations ship in an owned directory swapped by an update; `storage/migrations` holds the site's own.
 * The migrations table records a file name and its timestamp only, so a core file name never changes.
 */
final class CoreMigrations
{
    public const DIR = 'app/Core/Database/Migrations';

    public const SITE_DIR = 'storage/migrations';

    /**
     * The core and site directories are always read together: the history is one, and a generated class must not
     * collide with a core one. Null for any other (module) directory.
     */
    public static function companionOf(string $directory): ?string
    {
        $directory = rtrim(str_replace('\\', '/', $directory), '/');
        foreach ([[self::DIR, self::SITE_DIR], [self::SITE_DIR, self::DIR]] as [$own, $other]) {
            if ($directory === $own || str_ends_with($directory, '/' . $own)) {
                return substr($directory, 0, -strlen($own)) . $other;
            }
        }

        return null;
    }

    /**
     * Copies of core migrations left in the site directory by older releases would be read twice.
     *
     * @param list<string> $coreBasenames
     * @return list<string> deleted names
     */
    public static function forgetSiteCopies(string $basePath, array $coreBasenames): array
    {
        $siteDir = rtrim($basePath, '/\\') . '/' . self::SITE_DIR;
        $deleted = [];

        foreach ($coreBasenames as $name) {
            $file = $siteDir . '/' . basename($name);
            if (is_file($file) && @unlink($file)) {
                $deleted[] = basename($name);
            }
        }

        return $deleted;
    }
}
