<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Profile;

final class ProfileTestRuntime
{
    public static array $config = [];

    private static ?ProfileArrayCache $cache = null;

    public static function reset(): void
    {
        self::$config = [];
        self::$cache = new ProfileArrayCache();
    }

    public static function config(?string $key, mixed $default): mixed
    {
        if ($key === null) {
            return self::$config;
        }

        return self::$config[$key] ?? $default;
    }

    public static function cache(): ProfileArrayCache
    {
        return self::$cache ??= new ProfileArrayCache();
    }
}
