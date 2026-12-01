<?php

declare(strict_types = 1);

namespace Flute\Core\Delivery;

use Flute\Core\App;

// JSON files, not the cache: read before the app boots and by the installer, before cache and database exist.
final class DeliveryState
{
    public const TTL = 21600;

    // The first page after an install often outlasts the probe's timeout.
    public const RETRY = 600;

    public static ?string $directory = null;

    /** @var array<string, array<array-key, mixed>|null> */
    private static array $memo = [];

    /**
     * @return null|array<string, mixed>
     */
    public static function facts(): ?array
    {
        $facts = self::read('delivery');

        return $facts !== null
        && ( $facts['version'] ?? null ) === App::VERSION
        && ( $facts['server'] ?? self::server() ) === self::server()
            ? $facts
            : null;
    }

    /** @param bool $fresh read the file again, not this request's memo (another process may have just checked) */
    public static function isStale(bool $fresh = false): bool
    {
        if ($fresh) {
            unset(self::$memo['delivery']);
        }
        $facts = self::facts();

        $ttl = isset($facts['error']) ? self::RETRY : self::TTL;

        return $facts === null || (int) ( $facts['checked_at'] ?? 0 ) < ( time() - $ttl );
    }

    /** @param array<string, mixed> $facts */
    public static function saveFacts(array $facts): void
    {
        $stamp = ['version' => App::VERSION, 'server' => self::server(), 'checked_at' => time()];
        self::write('delivery', $stamp + $facts);
    }

    private static function server(): string
    {
        return PHP_SAPI . ' ' . (string) ( $_SERVER['SERVER_SOFTWARE'] ?? '' );
    }

    /**
     * null: another process holds it, or the folder takes no files.
     *
     * @return null|resource
     */
    public static function lock()
    {
        $handle = @fopen(self::path('delivery.lock'), 'c');
        if ($handle === false) {
            return null;
        }
        if (!flock($handle, LOCK_EX | LOCK_NB)) {
            fclose($handle);

            return null;
        }

        return $handle;
    }

    public static function forget(): void
    {
        @unlink(self::path('delivery'));
        self::$memo = [];
    }

    /** @return list<string> */
    public static function hints(): array
    {
        $hints = self::read('early-hints');

        return is_array($hints) ? array_values(array_filter($hints, 'is_string')) : [];
    }

    /** @param list<string> $hints */
    public static function saveHints(array $hints): void
    {
        if ($hints !== self::hints()) {
            self::write('early-hints', $hints);
        }
    }

    /** @return null|array<array-key, mixed> */
    private static function read(string $name): ?array
    {
        if (array_key_exists($name, self::$memo)) {
            return self::$memo[$name];
        }

        $raw = @file_get_contents(self::path($name));
        $data = $raw === false ? null : json_decode($raw, true);

        return self::$memo[$name] = is_array($data) ? $data : null;
    }

    /** @param array<array-key, mixed> $data */
    private static function write(string $name, array $data): void
    {
        $path = self::path($name);
        $tmp = $path . '.' . bin2hex(random_bytes(4));

        if (@file_put_contents($tmp, json_encode($data, JSON_UNESCAPED_SLASHES)) !== false && @rename($tmp, $path)) {
            self::$memo[$name] = $data;

            return;
        }

        @unlink($tmp);
    }

    private static function path(string $name): string
    {
        return rtrim(self::$directory ?? BASE_PATH . 'storage/app', '/') . '/' . $name . '.json';
    }
}
