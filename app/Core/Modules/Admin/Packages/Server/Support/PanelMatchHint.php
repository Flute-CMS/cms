<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Support;

use Flute\Admin\Packages\Server\Services\PanelProviderRegistry;
use Flute\Core\Database\Entities\PanelConnection;
use Flute\Core\Database\Entities\Server;
use Throwable;

/**
 * Site servers a connected panel also runs, by address, that are not linked to it yet.
 */
final class PanelMatchHint
{
    private const TTL = 900;

    /** @return array{panel: PanelConnection, count: int}|null the panel with the most such servers */
    public static function find(): ?array
    {
        $unlinked = array_values(array_filter(
            [...Server::findAll()],
            static fn(Server $s): bool => (int) ( $s->panel_connection_id ?? 0 ) === 0,
        ));
        if ($unlinked === []) {
            return null;
        }

        $best = null;
        foreach (PanelConnection::query()->where('enabled', true)->fetchAll() as $panel) {
            $rows = self::servers($panel);
            $count = 0;
            foreach (PanelMatch::match($rows, null, $unlinked) as $ext => $server) {
                $row = array_values(array_filter(
                    $rows,
                    static fn(array $r): bool => (string) ( $r['external_id'] ?? '' ) === (string) $ext,
                ))[0] ?? [];
                if (!PanelMatch::isGuess($row, $server, null)) {
                    $count++;
                }
            }
            if ($count > 0 && ( $best === null || $count > $best['count'] )) {
                $best = ['panel' => $panel, 'count' => $count];
            }
        }

        return $best;
    }

    /**
     * ponytail: the panel list is cached for TTL, so a server added in the panel shows up here within 15 minutes.
     *
     * @return list<array<string, mixed>>
     */
    private static function servers(PanelConnection $panel): array
    {
        try {
            return cache()->callback(
                'admin.servers.panel-hint.' . $panel->id,
                static fn(): array => app(PanelProviderRegistry::class)->for($panel)->listServers($panel),
                self::TTL,
            );
        } catch (Throwable) {
            return [];
        }
    }
}
