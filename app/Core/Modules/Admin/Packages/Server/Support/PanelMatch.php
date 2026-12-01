<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Support;

use Flute\Core\Database\Entities\Server;

/**
 * Match order: identifier, then ip:port, then port alone on a bind/LAN or DNS-resolved address. Matches are suggestions.
 */
final class PanelMatch
{
    /**
     * @param list<array<string, mixed>> $panelServers rows from PanelProvider::listServers()
     * @param iterable<Server> $servers site servers to match against
     * @return array<string, Server> panel external_id => site server
     */
    public static function match(array $panelServers, ?int $connectionId, iterable $servers): array
    {
        $linked = [];
        $byAddr = [];
        $byPort = [];
        foreach ($servers as $server) {
            if ($connectionId !== null && (int) ( $server->panel_connection_id ?? 0 ) === $connectionId) {
                $linked[(string) $server->panel_identifier] = $server;
            }
            $byAddr[mb_strtolower($server->ip) . ':' . $server->port] ??= $server;
            $byPort[(int) $server->port][] = $server;
        }

        $out = [];
        $used = [];
        $take = static function (string $ext, ?Server $server) use (&$out, &$used): bool {
            if ($server === null || isset($used[$server->id])) {
                return false;
            }
            $out[$ext] = $server;
            $used[$server->id] = true;

            return true;
        };

        // Exact evidence first, so a port-only guess never steals a sure match.
        foreach ($panelServers as $row) {
            $ext = (string) ( $row['external_id'] ?? '' );
            $identifier = (string) ( $row['identifier'] ?? '' );
            if ($identifier !== '' && $take($ext, $linked[$identifier] ?? null)) {
                continue;
            }
            $take(
                $ext,
                $byAddr[mb_strtolower((string) ( $row['ip'] ?? '' )) . ':' . (int) ( $row['port'] ?? 0 )] ?? null,
            );
        }

        foreach ($panelServers as $row) {
            $ext = (string) ( $row['external_id'] ?? '' );
            if (isset($out[$ext])) {
                continue;
            }
            $ip = (string) ( $row['ip'] ?? '' );
            $candidates = array_values(array_filter(
                $byPort[(int) ( $row['port'] ?? 0 )] ?? [],
                static fn(Server $s): bool => !isset($used[$s->id]),
            ));
            if (count($candidates) === 1 && ( !self::isPublic($ip) || self::resolves($candidates[0]->ip, $ip) )) {
                $take($ext, $candidates[0]);
            }
        }

        return $out;
    }

    /**
     * Port-only match: listed apart in the review, unticked.
     * @param array<string, mixed> $row
     */
    public static function isGuess(array $row, Server $server, ?int $connectionId): bool
    {
        $sameLink =
            $connectionId !== null
            && (int) ( $server->panel_connection_id ?? 0 ) === $connectionId
            && (string) $server->panel_identifier === (string) ( $row['identifier'] ?? '' );
        $sameAddr =
            mb_strtolower($server->ip) . ':' . $server->port
            === mb_strtolower((string) ( $row['ip'] ?? '' )) . ':' . (int) ( $row['port'] ?? 0 );

        return !$sameLink && !$sameAddr;
    }

    private static function isPublic(string $ip): bool
    {
        return (
            filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false
            || filter_var($ip, FILTER_VALIDATE_IP) === false // a hostname alias: compare by DNS instead
        );
    }

    /** The site's address is a hostname pointing at the panel's IP. */
    private static function resolves(string $host, string $ip): bool
    {
        if (filter_var($host, FILTER_VALIDATE_IP) !== false || filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return false;
        }

        return in_array($ip, gethostbynamel($host) ?: [], true);
    }
}
