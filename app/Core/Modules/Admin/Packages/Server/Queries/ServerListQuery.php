<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Queries;

use Cycle\Database\Injection\Fragment;
use Cycle\Database\Injection\Parameter;
use Flute\Admin\Packages\Server\Services\ServerStatusSnapshots;
use Flute\Admin\Packages\Server\Support\ServerGames;
use Flute\Admin\UI\Table\TableState;
use Flute\Core\Api\GameLink\LinkLiveState;
use Flute\Core\Database\Entities\PanelConnection;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Database\Entities\ServerGroupMember;
use Flute\Core\Servers\ServerPlayerHistory;

/**
 * Read model for the servers list: search, status and game filters, and the sort whitelist, all from TableState.
 */
final class ServerListQuery
{
    /** Sort allow-list: public column key => Cycle entity field. */
    private const SORT = [
        'identity' => 'name',
        'createdAt' => 'createdAt',
    ];

    private ServerStatusSnapshots $snapshots;

    public function __construct(?ServerStatusSnapshots $snapshots = null)
    {
        $this->snapshots = $snapshots ?? new ServerStatusSnapshots();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function all(TableState $state): array
    {
        $field = self::SORT[$state->sort() ?? ''] ?? 'name';
        $dir = strtoupper($state->direction()) === 'DESC' ? 'DESC' : 'ASC';

        // ponytail: hard cap, a community with 500+ servers needs paging per group.
        $servers = $this->build($state)->orderBy($field, $dir)->limit(500)->fetchAll();
        $this->snapshots->warm($servers);
        $panels = self::panels($servers);

        $groups = [];
        foreach (ServerGroupMember::findAll() as $member) {
            $groups[$member->server_id][] = (string) $member->server_group_id;
        }

        $peaks = $this->peaks();

        $rows = [];
        foreach ($servers as $server) {
            $row = $this->toRow($server, $panels[$server->panel_connection_id ?? 0] ?? null);
            $rows[] = $row
            + [
                'groups' => $groups[$server->id] ?? [],
                'peak24h' => isset($peaks[$row['id']]) ? (string) $peaks[$row['id']] : '—',
            ];
        }

        return $rows;
    }

    /**
     * Most players each server had at once over the last 24 hours.
     *
     * @return array<int, int>
     */
    private function peaks(): array
    {
        try {
            $rows = db()
                ->select('server_id', new Fragment('MAX(peak) AS peak'))
                ->from(ServerPlayerHistory::TABLE)
                ->where('hour_start', '>=', gmdate('Y-m-d H:i:s', time() - 86400))
                ->groupBy('server_id')
                ->fetchAll();
        } catch (\Throwable) {
            return [];
        }

        $peaks = [];
        foreach ($rows as $row) {
            $peaks[(int) $row['server_id']] = (int) $row['peak'];
        }

        return $peaks;
    }

    /** @return \Cycle\ORM\Select<Server> */
    private function build(TableState $state): \Cycle\ORM\Select
    {
        $select = rep(Server::class)->select()->load('dbconnections');

        $q = trim($state->search());
        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $select->where(static function ($qb) use ($like): void {
                $qb->where('name', 'like', $like)->orWhere('ip', 'like', $like)->orWhere('display_ip', 'like', $like);
            });
        }

        $filters = $state->filters();

        $status = (string) ( $filters['status'] ?? '' );
        if ($status === 'active') {
            $select->where('enabled', true);
        } elseif ($status === 'inactive') {
            $select->where('enabled', false);
        }

        $mod = (string) ( $filters['mod'] ?? '' );
        if ($mod !== '') {
            $select->where('mod', $mod);
        }

        return $select;
    }

    /**
     * @param iterable<Server> $servers
     * @return array<int, PanelConnection>
     */
    private static function panels(iterable $servers): array
    {
        $ids = [];
        foreach ($servers as $server) {
            $id = $server->panel_connection_id ?? 0;
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }

        if ($ids === []) {
            return [];
        }

        $panels = [];
        foreach (PanelConnection::query()
            ->where('id', 'in', new Parameter(array_values($ids)))
            ->fetchAll() as $panel) {
            $panels[$panel->id] = $panel;
        }

        return $panels;
    }

    /**
     * @return array<string, mixed>
     */
    private function toRow(Server $server, ?PanelConnection $panel): array
    {
        $integrations = [];
        $dbHealth = null;
        foreach ($server->dbconnections as $connection) {
            $integrations[] = (string) $connection->integration;
            $dbHealth = $connection->isBroken() ? 'fail' : $dbHealth ?? 'ok';
        }

        $hasToken = (string) ( $server->connect_token ?? '' ) !== '';

        $snapshot = $this->snapshots->get($server->id);
        $cover = (string) ( $snapshot['mapImage'] ?? '' );

        if ($cover === '') {
            $fallback = 'assets/img/maps/' . $server->mod . '/-.webp';
            if (is_file(path('public/' . $fallback))) {
                $cover = (string) asset($fallback);
            } elseif (ctype_digit((string) $server->mod)) {
                $cover = 'https://cdn.cloudflare.steamstatic.com/steam/apps/' . $server->mod . '/header.jpg';
            }
        }

        return [
            'id' => $server->id,
            'cover' => $cover,
            'map' => (string) ( $snapshot['map'] ?? '' ),
            'players' => self::players($snapshot),
            'url' => (string) url('/admin/servers/' . $server->id),
            'name' => $server->name,
            '_name' => $server->name,
            'endpoint' => $server->getConnectionString(),
            'game' => ServerGames::name($server->mod),
            'mod' => $server->mod,
            'enabled' => $server->enabled,
            'online' => (bool) ( $snapshot['online'] ?? false ),
            'connections' => count($integrations),
            'integrations' => $integrations,
            'panel' => $panel !== null,
            'panel_type' => $panel?->type,
            'panel_name' => $panel?->name,
            'panel_broken' => $panel?->isBroken() ?? false,
            'panel_identifier' => (string) ( $server->panel_identifier ?? '' ),
            'players_now' => (int) ( $snapshot['players'] ?? 0 ),
            // Health of each attachment: null = not set up, ok, warn, fail.
            'health' => [
                'link' => $hasToken ? ( LinkLiveState::get($server->id) !== null ? 'ok' : 'warn' ) : null,
                'db' => $dbHealth,
                'panel' => $panel === null ? null : ( $panel->isBroken() ? 'fail' : 'ok' ),
            ],
            '_href' => (string) url('/admin/servers/' . $server->id),
            'createdAt' => isset($server->createdAt) ? $server->createdAt->format('d.m.Y') : '',
        ];
    }

    /**
     * A server that reports more players than slots (a hub counting its whole network) shows the players alone.
     *
     * @param array<string, mixed> $snapshot
     */
    private static function players(array $snapshot): string
    {
        if (!isset($snapshot['players'])) {
            return '—';
        }

        $players = (int) $snapshot['players'];
        $slots = (int) ( $snapshot['maxPlayers'] ?? 0 );

        return $slots >= $players && $slots > 0 ? $players . ' / ' . $slots : (string) $players;
    }
}
