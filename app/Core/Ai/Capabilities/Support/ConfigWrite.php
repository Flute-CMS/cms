<?php

declare(strict_types = 1);

namespace Flute\Core\Ai\Capabilities\Support;

use Flute\Core\Ai\Capabilities\Change;

/**
 * Config writes made through the regular config service, returned as the file change undo needs.
 *
 * The service picks the file, so every candidate is snapshotted and whichever actually changed is reported.
 */
final class ConfigWrite
{
    public static function set(string $key, mixed $value, string $label): ?Change
    {
        $name = explode('.', $key, 2)[0];

        return self::file(
            $name,
            static function () use ($key, $value, $name): void {
                config()->set($key, $value);
                config()->saveOne($name);
            },
            $label,
        );
    }

    /** Runs any write that lands in config `$name` (a settings persister, several keys) and reports it. */
    public static function file(string $name, callable $write, string $label): ?Change
    {
        $redirected = config()->writeDirectory();
        $paths = $redirected !== null
            ? [$redirected . DIRECTORY_SEPARATOR . $name . '.php']
            : [path('config/' . $name . '.php'), path('config-dev/' . $name . '.php')];
        $before = [];

        foreach ($paths as $path) {
            $before[$path] = self::read($path);
        }

        $write();

        foreach ($before as $path => $previous) {
            $after = self::read($path);

            if ($after !== $previous) {
                return Change::file($path, $previous, $after, $label);
            }
        }

        return null;
    }

    private static function read(string $path): ?string
    {
        return is_file($path) ? (string) file_get_contents($path) : null;
    }
}
