<?php

declare(strict_types = 1);

namespace Flute\Core\Cache;

/**
 * Remembers for a few seconds that Redis or Memcached did not answer.
 *
 * Without it, each request of a site with a dead cache server pays a connect attempt before falling back to files.
 * The mark is a file, the one storage that is there when the cache server is not.
 */
final class BackendDown
{
    private const SECONDS = 15;

    /** @param string $directory a writable directory of the site: the cache's own, or the sessions' */
    public static function recently(string $backend, string $directory): bool
    {
        return $directory !== '' && (int) @filemtime(self::stamp($backend, $directory)) > ( time() - self::SECONDS );
    }

    public static function mark(string $backend, string $directory): void
    {
        if ($directory !== '' && is_dir($directory)) {
            @touch(self::stamp($backend, $directory));
        }
    }

    private static function stamp(string $backend, string $directory): string
    {
        return rtrim($directory, '/\\') . '/.down-' . preg_replace('/\W+/', '', $backend);
    }
}
