<?php

declare(strict_types = 1);

namespace Flute\Core\SystemHealth\Checks;

use Flute\Core\Platform\Update\InstallationGrantCache;
use Flute\Core\SystemHealth\Contracts\HealthProbe;
use Flute\Core\SystemHealth\HealthResult;

final class StorageWritableCheck implements HealthProbe
{
    public function key(): string
    {
        return 'storage.writable';
    }

    public function check(): HealthResult
    {
        $locked = [];
        $foreign = [];
        foreach (self::directories() as $directory) {
            if (!is_writable($directory)) {
                $locked[] = $directory;
            } elseif (function_exists('posix_geteuid') && @fileowner($directory) !== posix_geteuid()) {
                $foreign[] = $directory;
            }
        }

        $paths = $locked === [] ? $foreign : $locked;
        if ($paths === []) {
            return HealthResult::ok('', ['reason' => 'ok']);
        }

        $details = ['paths' => implode(', ', $paths), 'command' => self::chown($paths)];

        return $locked !== []
            ? HealthResult::fail('PHP cannot write to a storage folder', $details + ['reason' => 'locked'])
            : HealthResult::warn('a storage folder belongs to another user', $details + ['reason' => 'foreign']);
    }

    /**
     * A directory not created yet stands for its nearest existing parent: that is where PHP will have to write.
     *
     * @return list<string>
     */
    private static function directories(): array
    {
        $directories = [];
        foreach ([
            storage_path(InstallationGrantCache::DIRECTORY),
            storage_path('logs'),
            public_path('assets/uploads'),
        ] as $path) {
            while (!file_exists($path) && dirname($path) !== $path) {
                $path = dirname($path);
            }
            $directories[$path] = true;
        }

        return array_keys($directories);
    }

    /** @param list<string> $paths */
    private static function chown(array $paths): ?string
    {
        if (!function_exists('posix_geteuid')) {
            return null;
        }
        $user = posix_getpwuid(posix_geteuid())['name'] ?? (string) posix_geteuid();
        $group = posix_getgrgid(posix_getegid())['name'] ?? (string) posix_getegid();

        return 'chown -R ' . $user . ':' . $group . ' ' . implode(' ', array_map(escapeshellarg(...), $paths));
    }
}
