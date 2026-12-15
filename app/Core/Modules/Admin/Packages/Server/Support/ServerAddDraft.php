<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Support;

use Flute\Admin\UI\PageContext;
use Flute\Core\ServerQuery\GameCatalog;

/**
 * The add-server wizard answers, kept server-side so an RCON password never rides in a URL.
 * Keyed by user and a wizard token from the URL, not by the session: the session file is
 * last-writer-wins, so a parallel request could write back a copy from before a step was
 * saved, and two tabs (or two browsers on one session) would share one draft.
 */
final class ServerAddDraft
{
    private const KEY = 'admin.server.add.';

    private const TTL = 7200;

    /** A host the address field accepts: an IP or a domain, nothing else. */
    public const HOST = '/^[A-Za-z0-9.\-]+$/';

    /** Popular-first game tiles; everything else sits behind "Other game". */
    public const POPULAR = ['730', 'minecraft', '10', '240', '252490', '4000', '440', 'gta5'];

    /** The wizard token from the request, or '' when it is missing or malformed. */
    public static function token(PageContext $ctx): string
    {
        $token = (string) $ctx->input('w', '');

        return preg_match('/^[a-f0-9]{16}$/', $token) === 1 ? $token : '';
    }

    public static function start(): string
    {
        return bin2hex(random_bytes(8));
    }

    /** @return array<string, mixed> */
    public static function get(string $wizard): array
    {
        $draft = $wizard !== '' ? cache()->get(self::key($wizard)) : null;

        return is_array($draft) ? $draft : [];
    }

    /** @param array<string, mixed> $values */
    public static function merge(string $wizard, array $values): void
    {
        cache()->set(self::key($wizard), array_merge(self::get($wizard), $values), self::TTL);
    }

    public static function clear(string $wizard): void
    {
        cache()->delete(self::key($wizard));
    }

    /**
     * The probe result is a key of its own: the probe runs without the session lock and must not race the draft.
     *
     * @param array<string, mixed> $status
     */
    public static function putStatus(string $wizard, array $status): void
    {
        cache()->set(self::key($wizard) . '.status', $status, self::TTL);
    }

    /** @return array<string, mixed> */
    public static function status(string $wizard): array
    {
        $status = $wizard !== '' ? cache()->get(self::key($wizard) . '.status') : null;

        return is_array($status) ? $status : [];
    }

    private static function key(string $wizard): string
    {
        return self::KEY . (int) ( user()->getCurrentUser()->id ?? 0 ) . '.' . $wizard;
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
    public static function fallbackName(string $wizard, string $mod, string $ip, string $port): string
    {
        $hostname = trim((string) ( self::status($wizard)['hostname'] ?? '' ));

        return $hostname !== '' ? $hostname : ServerGames::name($mod) . ' · ' . $ip . ':' . $port;
    }
}
