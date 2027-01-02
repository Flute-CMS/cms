<?php

declare(strict_types = 1);

namespace Flute\Core\Kernel;

use Flute\Core\Cache\SWRQueue;
use Flute\Core\Database\Entities\UserBlock;
use Throwable;

/** Addresses of blocked accounts in a file: what a page sent before the database is there can be checked against. */
final class BlockedAddresses
{
    /** As long as the verdict of the ban middleware is kept. */
    private const REFRESH_SECONDS = 600;

    private const TRUST_SECONDS = 1200;

    /** False also when the list is missing or old: the request then goes on to the full check. */
    public static function admits(?string $ip): bool
    {
        $path = self::path();
        if ((int) @filemtime($path) < ( time() - self::TRUST_SECONDS )) {
            return false;
        }

        $addresses = json_decode((string) @file_get_contents($path), true);

        return is_array($addresses) && !isset($addresses[(string) $ip]);
    }

    public static function refreshLater(): void
    {
        if (!is_installed()) {
            return;
        }

        clearstatcache(true, self::path());
        if ((int) @filemtime(self::path()) < ( time() - self::REFRESH_SECONDS )) {
            SWRQueue::queue('blocked_addresses', self::refresh(...));
        }
    }

    public static function refresh(): void
    {
        try {
            $users = array_column(UserBlock::inForce()->buildQuery()->columns('user_id')->fetchAll(), 'user_id');
            $addresses = $users === []
                ? []
                : db()->select('ip')->from('user_devices')->where('user_id', 'IN', $users)->distinct()->fetchAll();
        } catch (Throwable $e) {
            logs('database')->warning('Listing blocked addresses failed: ' . $e->getMessage());

            return;
        }

        $path = self::path();
        $directory = dirname($path);
        if (!is_dir($directory) && !@mkdir($directory, 0o775, true) && !is_dir($directory)) {
            return;
        }

        $temporary = $path . '.' . bin2hex(random_bytes(4)) . '.tmp';
        $list = json_encode(array_fill_keys(array_column($addresses, 'ip'), 1), JSON_FORCE_OBJECT);
        if (@file_put_contents($temporary, $list) === false || !@rename($temporary, $path)) {
            @unlink($temporary);
        }
    }

    public static function forget(): void
    {
        @unlink(self::path());
    }

    private static function path(): string
    {
        return rtrim((string) config('cache.directory'), '/\\') . '/blocked-addresses.json';
    }
}
