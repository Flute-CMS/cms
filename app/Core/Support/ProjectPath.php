<?php

declare(strict_types = 1);

namespace Flute\Core\Support;

final class ProjectPath
{
    /**
     * A directory or file named in the environment (`CACHE_DIRECTORY`…): an absolute one as given,
     * a relative one under the project root. Joining an absolute one onto the root grew a copy of
     * its whole path inside the repository.
     */
    public static function resolve(string $path, ?string $base = null): string
    {
        $path = str_replace('\\', '/', $path);
        if (str_starts_with($path, '/') || preg_match('~^[A-Za-z]:/~', $path) === 1) {
            return rtrim($path, '/');
        }
        $base ??= defined('BASE_PATH') ? (string) \BASE_PATH : dirname(__DIR__, 3);

        return rtrim(str_replace('\\', '/', $base), '/') . '/' . trim($path, '/');
    }
}
