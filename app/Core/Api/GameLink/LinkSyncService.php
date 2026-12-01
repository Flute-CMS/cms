<?php

declare(strict_types = 1);

namespace Flute\Core\Api\GameLink;

use DateTimeImmutable;
use Flute\Core\Api\GameLink\Contracts\LinkSyncContributor;
use Flute\Core\Api\GameLink\Menu\LinkMenuService;
use Flute\Core\Api\GameLink\Menu\MenuOverrides;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Players\PlayerPresence;
use Flute\Core\Players\Values\IdentityRef;
use Flute\Core\Servers\CommandDeliveryQueue;
use Flute\Core\Servers\ServerPlayerHistory;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Throwable;

/**
 * One heartbeat: remember the live state, apply acks, dispatch events, then claim the commands deliverable now.
 * `require_online` is decided against the player list that arrived in this request.
 */
final class LinkSyncService
{
    public const FAST_INTERVAL = 5;
    public const IDLE_INTERVAL = 30;

    /** Idle interval of a server with players on it: its first command should not wait half a minute. */
    public const POPULATED_INTERVAL = 10;

    private const STAT_COUNTERS = ['kills', 'deaths', 'assists', 'headshots', 'connected_seconds'];

    private const MAX_PLAYERS = 1000;
    private const MAX_BATCH = 100;
    private const MAX_EXTRA_BYTES = 2048;
    private const DEFAULT_COMMANDS = 50;
    private const LAST_SEEN_WRITE_EVERY = 30;

    public function __construct(
        private readonly CommandDeliveryQueue $queue,
        private readonly SurfaceRegistry $registry,
        private readonly LinkMenuService $menu,
        private readonly LinkIdentity $identities,
        private readonly LinkEvents $events,
    ) {
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function sync(Server $server, array $payload): array
    {
        $incoming = (array) ( $payload['events'] ?? [] );
        LinkEvents::assertBatch($incoming);

        $previous = LinkLiveState::get($server->id) ?? [];
        $full = (bool) ( $payload['full'] ?? array_key_exists('players', $payload) );
        $state = [
            'at' => time(),
            'platform' => self::platform((array) ( $payload['platform'] ?? [] )),
            'uptime' => max(0, (int) ( $payload['uptime'] ?? 0 )),
            'max_players' => max(0, (int) ( $payload['max_players'] ?? 0 )),
            'metrics' => self::scalars((array) ( $payload['metrics'] ?? [] )),
            'match' => is_array($payload['match'] ?? null)
                ? self::match($payload['match'])
                : ( $full ? null : $previous['match'] ?? null ),
            'players' => $full
                ? $this->players($server, (array) ( $payload['players'] ?? [] ))
                : $previous['players'] ?? [],
            'refused' => $full
                ? $this->refused($server, (array) ( $payload['players'] ?? [] ))
                : (int) ( $previous['refused'] ?? 0 ),
            'seen_written_at' => (int) ( $previous['seen_written_at'] ?? 0 ),
        ];

        $this->acks((array) ( $payload['acks'] ?? [] ), $server->id);
        $events = $this->events->receive($server, $incoming, presence: !$full);

        $limit = (int) ( $payload['max_commands'] ?? self::DEFAULT_COMMANDS );
        $rows = $this->queue->claimBatch($server->id, $limit, LinkLiveState::onlineValues($state));
        $accounts = app(LinkAccounts::class);
        // ponytail: one lookup per distinct identity of the batch (bounded by max_commands); a batch resolver if batches grow.
        $users = [];
        $commands = array_map(static function (array $row) use ($accounts, &$users): array {
            if (!isset($row['identity_type'], $row['identity_value'])) {
                return LinkCommands::toWire($row, null);
            }
            $key = $row['identity_type'] . ':' . $row['identity_value'];
            if (!array_key_exists($key, $users)) {
                $users[$key] = $accounts->userFor(
                    new IdentityRef((string) $row['identity_type'], (string) $row['identity_value']),
                )?->id;
            }

            return LinkCommands::toWire($row, $users[$key]);
        }, $rows);

        $state['interval'] = self::interval(
            $server->id,
            $rows !== [] || $this->queue->hasPending($server->id),
            $state['players'] !== [],
        );

        if (( $state['at'] - $state['seen_written_at'] ) >= self::LAST_SEEN_WRITE_EVERY) {
            db()->update('servers', ['last_seen_at' => new DateTimeImmutable()], ['id' => $server->id])->run();
            $state['seen_written_at'] = $state['at'];
        }

        LinkLiveState::put($server->id, $state);
        ServerPlayerHistory::record($server->id, count($state['players']));
        $this->presence($server, $state['players'], $full, $previous['players'] ?? null);

        return [
            'server_id' => $server->id,
            'server_time' => ( new DateTimeImmutable() )->format(DATE_ATOM),
            'next_sync' => $state['interval'],
            'maintenance' => (bool) config('app.maintenance_mode', false),
            'commands' => $commands,
            'events' => $events,
            'data' => (object) $this->contributions($server, $state),
            'menu_enabled' => app(MenuOverrides::class)->enabled($server),
            'menu_version' => $this->menu->version(),
        ];
    }

    /**
     * Play time is a by-product of the heartbeat: a failure here is logged and the
     * plugin still gets its answer.
     *
     * @param list<array<string, mixed>> $players
     */
    private function presence(Server $server, array $players, bool $full, mixed $previous): void
    {
        try {
            $presence = app(PlayerPresence::class);
            if ($full) {
                $presence->reconcile($server, self::refs($players), is_array($previous) ? self::refs($previous) : null);
            } else {
                $presence->seen($server);
            }
        } catch (Throwable $e) {
            logs()->warning('gamelink.presence.failed', ['server' => $server->id, 'error' => $e->getMessage()]);
        }
    }

    /**
     * @param array<mixed> $players
     * @return list<IdentityRef>
     */
    private static function refs(array $players): array
    {
        $refs = [];
        foreach ($players as $player) {
            if (is_array($player) && isset($player['identity']['type'], $player['identity']['value'])) {
                $name = (string) ( $player['name'] ?? '' );
                $refs[] = new IdentityRef(
                    (string) $player['identity']['type'],
                    (string) $player['identity']['value'],
                    $name === '' ? [] : ['name' => $name],
                );
            }
        }

        return $refs;
    }

    private static function interval(int $serverId, bool $busy, bool $populated): int
    {
        $interval = match (true) {
            $busy => self::FAST_INTERVAL,
            $populated => max(1, (int) config('gamelink.populated_interval', self::POPULATED_INTERVAL)),
            default => self::IDLE_INTERVAL,
        };

        return max(
            (int) config('gamelink.hot_min_interval', 2),
            min($interval, LinkLiveState::hotInterval($serverId) ?? $interval),
        );
    }

    /**
     * @param array<mixed> $acks
     * @return list<array{id: int, status: string}>
     */
    public function acks(array $acks, int $serverId): array
    {
        $results = [];
        foreach (array_slice($acks, 0, self::MAX_BATCH) as $ack) {
            if (!is_array($ack)) {
                continue;
            }

            $id = (int) ( $ack['id'] ?? 0 );
            $results[] = [
                'id' => $id,
                'status' => $this->queue->ack(
                    $serverId,
                    $id,
                    (string) ( $ack['claim_token'] ?? '' ),
                    (string) ( $ack['status'] ?? '' ),
                    (string) ( $ack['reason'] ?? '' ),
                    (int) ( $ack['retry_in'] ?? 0 ),
                ),
            ];
        }

        return $results;
    }

    /**
     * @param array<string, mixed> $state
     * @return array<string, mixed>
     */
    private function contributions(Server $server, array $state): array
    {
        $data = [];
        foreach ($this->registry->providersAs(
            SurfaceKeys::LINK_SYNC_CONTRIBUTOR,
            LinkSyncContributor::class,
        ) as $contributor) {
            try {
                $data = array_merge($data, $contributor->contribute($server, $state));
            } catch (Throwable $e) {
                logs()->warning('gamelink.sync.contributor_failed', [
                    'contributor' => $contributor::class,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $data;
    }

    /**
     * @param array<mixed> $raw
     * @return array<string, mixed>
     */
    private static function platform(array $raw): array
    {
        $caps = (array) ( $raw['capabilities'] ?? [] );
        $actions = array_values(array_unique(array_filter(
            (array) ( $caps['actions'] ?? [] ),
            static fn(mixed $c): bool => is_string($c) && preg_match('/^[a-z0-9_.]{1,64}$/', $c) === 1,
        )));
        $menu = is_array($caps['menu'] ?? null) ? $caps['menu'] : null;

        return [
            'game' => strtolower(mb_substr((string) ( $raw['game'] ?? '' ), 0, 32)),
            'software' => mb_substr((string) ( $raw['software'] ?? '' ), 0, 128),
            'plugin' => mb_substr((string) ( $raw['plugin'] ?? '' ), 0, 128),
            'auth_mode' => in_array($raw['auth_mode'] ?? null, ['online', 'offline'], true) ? $raw['auth_mode'] : '',
            'actions' => array_slice($actions, 0, 200),
            'groups' => is_array($caps['groups'] ?? null) ? self::groups($caps['groups']) : null,
            'link' => (bool) ( $caps['link'] ?? false ),
            'menu' => $menu === null
                ? null
                : [
                    'images' => (bool) ( $menu['images'] ?? false ),
                    'descriptions' => (bool) ( $menu['descriptions'] ?? false ),
                    'html' => (bool) ( $menu['html'] ?? false ),
                    'qr' => (bool) ( $menu['qr'] ?? false ),
                    'colors' => (bool) ( $menu['colors'] ?? false ),
                    'input' => (bool) ( $menu['input'] ?? false ),
                    'max_items_per_page' => max(0, min(100, (int) ( $menu['max_items_per_page'] ?? 0 ))),
                    'max_title_len' => max(0, min(256, (int) ( $menu['max_title_len'] ?? 0 ))),
                ],
        ];
    }

    /**
     * @param array<mixed> $raw
     * @return list<string>
     */
    private static function groups(array $raw): array
    {
        $groups = array_unique(array_filter(
            $raw,
            static fn(mixed $g): bool => is_string($g) && $g !== '' && strlen($g) <= 64,
        ));

        return array_slice(array_values($groups), 0, max(0, (int) config('gamelink.groups_max', 200)));
    }

    /**
     * @param array<mixed> $raw
     * @return array<string, int|string>
     */
    private static function stats(array $raw): array
    {
        $stats = [];
        foreach (self::STAT_COUNTERS as $key) {
            if (is_int($raw[$key] ?? null) && $raw[$key] >= 0) {
                $stats[$key] = $raw[$key];
            }
        }
        if (is_int($raw['score'] ?? null)) {
            $stats['score'] = $raw['score'];
        }
        if (is_string($raw['team'] ?? null) && $raw['team'] !== '' && strlen($raw['team']) <= 16) {
            $stats['team'] = $raw['team'];
        }

        return $stats;
    }

    /**
     * @param array<mixed> $raw
     * @return array<string, mixed>|null
     */
    private static function match(array $raw): ?array
    {
        $id = EventNormalizer::text($raw['id'] ?? null, 64);
        if ($id === null) {
            return null;
        }

        return [
            'id' => $id,
            'map' => EventNormalizer::text($raw['map'] ?? null, 64),
            'started_at' => EventNormalizer::text($raw['started_at'] ?? null, 40),
            'round' => EventNormalizer::count($raw['round'] ?? null),
            'teams' => EventNormalizer::teams((array) ( $raw['teams'] ?? [] )),
        ];
    }

    /**
     * Players with a valid id the server's auth mode turns away: a sign the mode does not fit the server.
     *
     * @param array<mixed> $raw
     */
    private function refused(Server $server, array $raw): int
    {
        $refused = 0;
        foreach (array_slice($raw, 0, self::MAX_PLAYERS) as $p) {
            $identity = is_array($p) ? $this->identities->tryParse($p['identity'] ?? null) : null;
            if ($identity !== null && !$this->identities->acceptsOn($server, $identity)) {
                $refused++;
            }
        }

        return $refused;
    }

    /**
     * @param array<mixed> $raw
     * @return list<array<string, mixed>>
     */
    private function players(Server $server, array $raw): array
    {
        $players = [];
        foreach (array_slice($raw, 0, self::MAX_PLAYERS) as $p) {
            $identity = is_array($p) ? $this->identities->tryParseFor($server, $p['identity'] ?? null) : null;
            if ($identity === null) {
                continue;
            }

            $players[] = [
                'identity' => LinkIdentity::toWire($identity),
                'name' => mb_substr((string) ( $p['name'] ?? '' ), 0, 64),
                'ping' => max(0, (int) ( $p['ping'] ?? 0 )),
                // Null = the plugin does not report groups: "holds none" is a different answer.
                'groups' => is_array($p['groups'] ?? null)
                    ? array_slice(array_values(array_filter($p['groups'], 'is_string')), 0, 50)
                    : null,
                'stats' => self::stats((array) ( $p['stats'] ?? [] )),
                'extra' => self::extra($p['extra'] ?? null),
            ];
        }

        return $players;
    }

    /**
     * A plugin's own data, under its namespace key. Over the limit it is dropped whole.
     *
     * @return array<array-key, mixed>
     */
    private static function extra(mixed $raw): array
    {
        return (
            is_array($raw) && strlen((string) json_encode($raw, JSON_PARTIAL_OUTPUT_ON_ERROR)) <= self::MAX_EXTRA_BYTES
                ? $raw
                : []
        );
    }

    /**
     * @param array<mixed> $raw
     * @return array<string, scalar>
     */
    private static function scalars(array $raw): array
    {
        $out = [];
        foreach (array_slice($raw, 0, 50, true) as $key => $value) {
            if (is_string($key) && is_scalar($value)) {
                $out[mb_substr($key, 0, 64)] = is_string($value) ? mb_substr($value, 0, 256) : $value;
            }
        }

        return $out;
    }
}
