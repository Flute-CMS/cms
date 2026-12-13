<?php

declare(strict_types = 1);

namespace Flute\Core\Kernel;

final class PageCacheFiles
{
    private static function directory(): string
    {
        return rtrim((string) config('cache.directory'), '/\\') . '/page-front';
    }

    public static function generation(): string
    {
        $path = self::directory() . '/generation';
        clearstatcache(true, $path);

        return (string) @file_get_contents(cache_epoch_path()) . ':' . (string) @file_get_contents($path);
    }

    public static function clear(): void
    {
        $directory = self::directory();
        if (is_dir($directory) || @mkdir($directory, 0o775, true) || is_dir($directory)) {
            $generation = bin2hex(random_bytes(16));
            $temporary = $directory . '/' . $generation . '.tmp';
            if (@file_put_contents($temporary, $generation) !== false) {
                if (!@rename($temporary, $directory . '/generation')) {
                    @unlink($temporary);
                }
            }
        }

        foreach (glob(self::directory() . '/*.bin') ?: [] as $file) {
            @unlink($file);
        }
    }

    /** @return array<string, mixed>|null */
    public static function read(string $key): ?array
    {
        $raw = @file_get_contents(self::directory() . '/' . $key . '.bin');
        $entry = $raw === false ? null : @unserialize($raw, ['allowed_classes' => false]);

        return is_array($entry) ? $entry : null;
    }

    /** @param array<string, mixed> $entry */
    public static function write(string $key, array $entry): void
    {
        $directory = self::directory();

        if (!is_dir($directory) && !@mkdir($directory, 0o775, true) && !is_dir($directory)) {
            return;
        }

        // Every query string or cookie value mints an address: a copy past its stale window is never served
        // again, so it goes on the next write, and the folder holds only the last minute of stored pages.
        foreach (glob($directory . '/*.bin') ?: [] as $file) {
            if ((int) @filemtime($file) < ( time() - ( 2 * PageCacheStore::TTL ) )) {
                @unlink($file);
            }
        }

        $temporary = $directory . '/' . $key . '.' . bin2hex(random_bytes(4)) . '.tmp';

        if (
            @file_put_contents($temporary, serialize($entry)) === false
            || !@rename($temporary, $directory . '/' . $key . '.bin')
        ) {
            @unlink($temporary);
        }
    }
}
