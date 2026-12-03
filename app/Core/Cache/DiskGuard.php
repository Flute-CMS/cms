<?php

declare(strict_types = 1);

namespace Flute\Core\Cache;

final class DiskGuard
{
    private static ?bool $low = null;

    private static bool $reported = false;

    public static function isLow(string $dir = '', int $minFreeMb = 500): bool
    {
        if (self::$low !== null) {
            return self::$low;
        }

        $probe = $dir !== '' && is_dir($dir)
            ? $dir
            : ( defined('BASE_PATH') ? BASE_PATH . 'storage' : sys_get_temp_dir() );

        $free = @disk_free_space($probe);
        if ($free === false) {
            return self::$low = false;
        }

        self::$low = $free < ( max(64, $minFreeMb) * 1024 * 1024 );

        if (self::$low && !self::$reported) {
            self::$reported = true;

            if (function_exists('logs')) {
                logs()->warning(sprintf(
                    'Low disk space: %.1f MB free at %s — stale cache writes disabled, maintenance scheduled',
                    $free / 1048576,
                    $probe,
                ));
            }

            CacheMaintenance::markDue();
        }

        return self::$low;
    }

    public static function freeBytes(string $dir = ''): ?int
    {
        $probe = $dir !== '' && is_dir($dir)
            ? $dir
            : ( defined('BASE_PATH') ? BASE_PATH . 'storage' : sys_get_temp_dir() );

        $free = @disk_free_space($probe);

        return $free === false ? null : (int) $free;
    }

    public static function reset(): void
    {
        self::$low = null;
        self::$reported = false;
    }
}
