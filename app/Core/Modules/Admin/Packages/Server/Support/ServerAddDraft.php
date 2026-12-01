<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Support;

use Flute\Core\ServerQuery\GameCatalog;

/**
 * The add-server wizard answers, kept in the session so an RCON password never rides in a URL.
 * ponytail: one draft per session — two wizards in two tabs share it; key it
 * by a URL token if that ever matters.
 */
final class ServerAddDraft
{
    private const KEY = 'admin.server.add';

    /** A host the address field accepts: an IP or a domain, nothing else. */
    public const HOST = '/^[A-Za-z0-9.\-]+$/';

    /** Popular-first game tiles; everything else sits behind "Other game". */
    public const POPULAR = ['730', 'minecraft', '10', '240', '252490', '4000', '440', 'gta5'];

    /** @return array<string, mixed> */
    public static function get(): array
    {
        $draft = session()->get(self::KEY, []);

        return is_array($draft) ? $draft : [];
    }

    /** @param array<string, mixed> $values */
    public static function merge(array $values): void
    {
        session()->set(self::KEY, array_merge(self::get(), $values));
    }

    public static function clear(): void
    {
        session()->remove(self::KEY);
    }

    /**
     * Probe result kept in the cache, not the session: the probe runs without the session lock so a dead address does not block the admin.
     *
     * @param array<string, mixed> $status
     */
    public static function putStatus(array $status): void
    {
        cache()->set(self::statusKey(), $status, 1800);
    }

    /** @return array<string, mixed> */
    public static function status(): array
    {
        $status = cache()->get(self::statusKey());

        return is_array($status) ? $status : [];
    }

    private static function statusKey(): string
    {
        return 'admin.server.add.status.' . (int) ( user()->getCurrentUser()->id ?? 0 );
    }

    public static function defaultPort(string $mod): int
    {
        return GameCatalog::defaultPort($mod);
    }

    /**
     * Parses plain, connect-prefixed or steam:// addresses; a non-numeric tail stays in the host for validation to reject.
     *
     * @return array{0: string, 1: string}
     */
    public static function parseAddress(string $raw, int $defaultPort): array
    {
        $value = trim((string) preg_replace('~^(steam://connect/|connect\s+)~i', '', trim($raw)));
        $value = rtrim((string) preg_replace('~/.*$~', '', $value), ';');

        if (preg_match('/^([^\s:]+)(?:\s*:\s*|\s+)(\d{1,5})$/', $value, $m)) {
            return [$m[1], $m[2]];
        }

        return [$value, (string) $defaultPort];
    }

    /** The name a server gets when the owner leaves it empty: the query's hostname, else game + address. */
    public static function fallbackName(string $mod, string $ip, string $port): string
    {
        $hostname = trim((string) ( self::status()['hostname'] ?? '' ));

        return $hostname !== '' ? $hostname : ServerGames::name($mod) . ' · ' . $ip . ':' . $port;
    }
}
