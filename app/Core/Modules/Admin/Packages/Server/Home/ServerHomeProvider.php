<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Home;

use Flute\Admin\Packages\Server\Services\ServerStatusSnapshots;
use Flute\Admin\Packages\Server\Support\ServerGames;
use Flute\Admin\UI\Home\Contracts\HomeWidgetProvider;
use Flute\Admin\UI\Home\HomeActor;
use Flute\Admin\UI\Home\HomeWidget;
use Flute\Admin\UI\Schema\Component;
use Flute\Core\Database\Entities\Server;
use Throwable;

/**
 * Lives in its own `home.servers` slot, so the status strip stays a KPI row.
 * Status comes from the shared batched snapshot cache, never a per-server panel probe; no servers, no block.
 * No TPS: no game-query protocol reports it; a plugin bridge can add its own widget to the slot.
 */
final class ServerHomeProvider implements HomeWidgetProvider
{
    private const LIMIT = 8;

    public function widgets(HomeActor $actor): array
    {
        $hasServers = fn(): bool => $this->servers() !== [];

        return [
            HomeWidget::stat('core.servers.players', 'admin.servers', 100, $hasServers, fn(): Component => $this->cell(
                'players',
            )),
            HomeWidget::stat('core.servers.up', 'admin.servers', 95, $hasServers, fn(): Component => $this->cell('up')),
            HomeWidget::for(
                'home.servers',
                'core.servers.status',
                'admin.servers',
                50,
                $hasServers,
                fn(): Component => $this->component(),
            ),
        ];
    }

    /** @var array{players: int, online: int, total: int}|null */
    private ?array $totals = null;

    /** @return array{players: int, online: int, total: int} */
    private function totals(): array
    {
        if ($this->totals !== null) {
            return $this->totals;
        }

        try {
            $servers = array_values(rep(Server::class)->select()->where('enabled', true)->fetchAll());
        } catch (Throwable) {
            $servers = [];
        }
        // Only the listed servers are probed; the rest count from whatever snapshot is cached, offline when cold.
        $snapshots = new ServerStatusSnapshots();
        $snapshots->warm($this->servers());

        $players = 0;
        $online = 0;
        foreach ($servers as $server) {
            $snapshot = $snapshots->get($server->id);
            if (!empty($snapshot['online'])) {
                $online++;
                $players += (int) ( $snapshot['players'] ?? 0 );
            }
        }

        return $this->totals = ['players' => $players, 'online' => $online, 'total' => count($servers)];
    }

    private function cell(string $kind): Component
    {
        $t = $this->totals();

        if ($kind === 'players') {
            return Component::make('stat-cell', 'home-stat-players_online')->props([
                'label' => 'admin-home.servers.players_online',
                'value' => number_format($t['players'], 0, '.', ' '),
                'hint' => 'admin-home.servers.players_hint',
                'empty' => $t['total'] === 0,
            ]);
        }

        // Offline servers are an attention row already; the cell stays a plain count.
        return Component::make('stat-cell', 'home-stat-servers_up')->props([
            'label' => 'admin-home.servers.up',
            'value' => $t['online'] . '/' . $t['total'],
            'hint' => 'admin-home.servers.players_hint',
            'empty' => $t['total'] === 0,
        ]);
    }

    /** @var list<Server>|null */
    private ?array $servers = null;

    /** @return list<Server> */
    private function servers(): array
    {
        if ($this->servers !== null) {
            return $this->servers;
        }

        try {
            $this->servers = array_values(
                rep(Server::class)->select()->orderBy('id', 'ASC')->limit(self::LIMIT)->fetchAll(),
            );
        } catch (Throwable) {
            $this->servers = [];
        }

        return $this->servers;
    }

    private function component(): Component
    {
        $servers = $this->servers();
        $snapshots = new ServerStatusSnapshots();
        $snapshots->warm($servers);

        $rows = [];
        $onlineCount = 0;
        $players = 0;

        foreach ($servers as $server) {
            $snapshot = $snapshots->get($server->id);
            $online = $server->enabled && (bool) ( $snapshot['online'] ?? false );

            if ($online) {
                $onlineCount++;
                $players += (int) ( $snapshot['players'] ?? 0 );
            }

            $rows[] = [
                'name' => (string) $server->name,
                'game' => ServerGames::name($server->mod),
                'endpoint' => (string) $server->getConnectionString(),
                'enabled' => (bool) $server->enabled,
                'online' => $online,
                'map' => (string) ( $snapshot['map'] ?? '' ),
                'players' => (int) ( $snapshot['players'] ?? 0 ),
                'maxPlayers' => (int) ( $snapshot['maxPlayers'] ?? 0 ),
                'url' => (string) url('/admin/servers/' . $server->id),
            ];
        }

        return Component::make('raw', 'home-servers')->props([
            'html' => (string) view('admin-server::home-servers', [
                'rows' => $rows,
                'onlineCount' => $onlineCount,
                'total' => count($rows),
                'players' => $players,
                'allUrl' => (string) url('/admin/servers'),
            ])->toHtml(),
        ]);
    }
}
