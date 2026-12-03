<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use DateTimeImmutable;
use DateTimeZone;
use Flute\Core\Api\GameLink\LinkLiveState;
use Flute\Core\Api\GameLink\LinkSyncService;
use Flute\Core\Cache\CacheKeys;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\Permission;
use Flute\Core\Database\Entities\Player;
use Flute\Core\Database\Entities\PlayerSession;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Database\Entities\User;
use Flute\Core\Players\Events\PlayerSessionEnded;
use Flute\Core\Players\Events\PlayerSessionStarted;
use Flute\Core\Players\PlayerCard;
use Flute\Core\Players\PlayerMergeService;
use Flute\Core\Players\PlayerPresence;
use Flute\Core\Players\PlayerService;
use Flute\Core\Players\Values\IdentityRef;
use Flute\Core\Router\Contracts\RouterInterface;
use Flute\Core\Services\RetentionCleanupService;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\IntegrationTestCase;
use Flute\Tests\Support\PresenceRows;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Psr\Log\AbstractLogger;

/**
 * Play sessions against a real database: what a heartbeat opens and closes, and how the time is counted.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PlayerPresenceIntegrationTest extends IntegrationTestCase
{
    /** @var list<Server> */
    private array $servers = [];

    /** @var list<PlayerSessionStarted|PlayerSessionEnded> */
    private array $events = [];

    /** @var list<int> */
    private array $transactionLevels = [];

    /** @var list<object> */
    private array $accounts = [];

    public function test_a_player_in_the_sync_gets_a_session_and_a_card_and_leaving_closes_it_by_the_site_clock(): void
    {
        $this->boot();
        $server = $this->server();

        try {
            $uuid = $this->uuid();
            $this->sync($server, [$this->wire($uuid, 'Steve', ['connected_seconds' => 99999])]);

            $open = $this->sessions($server);
            self::assertCount(1, $open);
            self::assertNull($open[0]['ended_at']);
            self::assertSame('sync', $open[0]['source']);
            self::assertSame('Steve', $open[0]['name']);

            $player = app(PlayerService::class)->resolvePlayer(new IdentityRef('minecraft', $uuid));
            self::assertInstanceOf(Player::class, $player, 'the heartbeat creates the player');
            self::assertSame('Steve', $player->name);
            self::assertSame($player->id, (int) $open[0]['player_id']);
            self::assertNotNull($this->column('players', 'last_seen_at', ['id' => $player->id]));
            self::assertSame($server->id, app(PlayerPresence::class)->currentServer($player));

            $this->age($server, 600);
            $this->sync($server, []);

            $closed = $this->sessions($server);
            self::assertCount(1, $closed);
            self::assertNotNull($closed[0]['ended_at']);
            self::assertEqualsWithDelta(600, (int) $closed[0]['seconds'], 5, 'the site counts, not connected_seconds');
            self::assertSame((int) $closed[0]['seconds'], (int) $this->column('player_server_time', 'seconds', [
                'player_id' => $player->id,
            ]));
            self::assertSame(1, (int) $this->column('player_server_time', 'sessions', ['player_id' => $player->id]));
            self::assertSame((int) $closed[0]['seconds'], $this->dailySum($player->id));
            self::assertNull(app(PlayerPresence::class)->currentServer($player));

            self::assertCount(1, $this->eventsOf(PlayerSessionStarted::class));
            $ended = $this->eventsOf(PlayerSessionEnded::class);
            self::assertCount(1, $ended);
            self::assertSame((int) $closed[0]['id'], $ended[0]->sessionId);
            self::assertSame((int) $closed[0]['seconds'], $ended[0]->seconds);
            self::assertSame('sync', $ended[0]->reason);
            self::assertSame([0, 0], $this->transactionLevels, 'events fire after the commit');
        } finally {
            $this->cleanup();
        }
    }

    public function test_the_duration_a_plugin_reports_is_never_written(): void
    {
        $this->boot();
        $server = $this->server();

        try {
            $presence = app(PlayerPresence::class);
            $identity = new IdentityRef('minecraft', $this->uuid());

            self::assertNull($presence->close($server, $identity, 500), 'nothing open — nothing invented');
            self::assertSame([], $this->sessions($server));

            $first = $presence->open($server, $identity, 'Alex');
            $again = $presence->open($server, $identity, 'Alex');
            self::assertInstanceOf(PlayerSession::class, $first);
            self::assertSame($first->id, $again?->id, 'open is idempotent');
            self::assertSame('event', $first->source);

            $this->age($server, 100);
            $closed = $presence->close($server, $identity, 99999);

            self::assertInstanceOf(PlayerSession::class, $closed);
            self::assertEqualsWithDelta(100, $closed->seconds, 5);
            self::assertSame('quit', $this->eventsOf(PlayerSessionEnded::class)[0]->reason);
            self::assertNull($presence->close($server, $identity, 99999));
            self::assertCount(1, $this->sessions($server));
        } finally {
            $this->cleanup();
        }
    }

    public function test_join_event_then_sync_with_the_same_player_keeps_one_session(): void
    {
        $this->boot();
        $server = $this->server();

        try {
            $uuid = $this->uuid();
            app(PlayerPresence::class)->open($server, new IdentityRef('minecraft', str_replace('-', '', $uuid)));
            $this->sync($server, [$this->wire($uuid)]);
            $this->forget($server);
            $this->sync($server, [$this->wire($uuid)]);

            self::assertCount(1, $this->sessions($server), 'no cached roster — the open sessions decide');
            self::assertCount(1, $this->eventsOf(PlayerSessionStarted::class));
        } finally {
            $this->cleanup();
        }
    }

    public function test_a_silent_server_loses_its_sessions_at_the_last_confirmed_moment(): void
    {
        $this->boot();
        $server = $this->server();

        try {
            $uuid = $this->uuid();
            $this->sync($server, [$this->wire($uuid)]);
            $this->age($server, 1800, 600);

            $presence = app(PlayerPresence::class);
            self::assertSame(1, $presence->closeStale());
            self::assertSame(0, $presence->closeStale());

            $row = $this->sessions($server)[0];
            self::assertSame(1200, (int) $row['seconds'], 'the silence is not play time');
            self::assertSame('stale', $this->eventsOf(PlayerSessionEnded::class)[0]->reason);

            // The server comes back before the sweep: same rule, and a fresh session starts.
            $this->forget($server);
            $this->sync($server, [$this->wire($uuid)]);
            $this->age($server, 900, 400);
            $this->forget($server);
            $this->sync($server, [$this->wire($uuid)]);

            $rows = $this->sessions($server);
            self::assertCount(3, $rows);
            self::assertSame(500, (int) $rows[1]['seconds']);
            self::assertNull($rows[2]['ended_at']);
        } finally {
            $this->cleanup();
        }
    }

    public function test_a_session_over_site_midnight_is_split_between_two_days(): void
    {
        $this->boot();
        $server = $this->server();

        try {
            $presence = app(PlayerPresence::class);
            $identity = new IdentityRef('minecraft', $this->uuid());
            $session = $presence->open($server, $identity);

            $zone = new DateTimeZone((string) config('app.timezone'));
            $today = new DateTimeImmutable('today', $zone);
            $started = $today->modify('-600 seconds');
            db()->update('player_sessions', ['started_at' => $started], ['id' => $session->id])->run();

            $player = Player::findByPK($session->player_id);
            self::assertSame(600, $presence->timeBetween($player, $today->modify('-1 day'), $today));

            $closed = $presence->close($server, $identity);
            $yesterday = $today->modify('-1 day')->format('Y-m-d');

            $days = $presence->daily($player, $today->modify('-3 days'), $today->modify('+1 day'));
            self::assertSame([$yesterday, $today->format('Y-m-d')], array_keys($days));
            self::assertSame(600, $days[$yesterday]);
            self::assertSame($closed->seconds - 600, $days[$today->format('Y-m-d')]);
            self::assertSame(600, $presence->timeBetween($player, $today->modify('-1 day'), $today));
            self::assertSame($closed->seconds - 600, $presence->timeBetween($player, $today, $today->modify('+1 day')));
            self::assertSame(300, $presence->timeBetween($player, $today->modify('-300 seconds'), $today));
            self::assertSame(2, $this->rows('player_daily_time', ['player_id' => $player->id]));
        } finally {
            $this->cleanup();
        }
    }

    public function test_an_unchanged_roster_costs_one_update_a_minute(): void
    {
        $this->boot();
        $server = $this->server();

        try {
            $roster = [];
            for ($i = 0; $i < 50; $i++) {
                $roster[] = $this->wire($this->uuid());
            }

            $join = $this->queries(fn() => $this->sync($server, $roster));
            self::assertCount(50, $this->sessions($server));

            $steady = $this->queries(function () use ($server, $roster): void {
                for ($i = 0; $i < 5; $i++) {
                    $this->sync($server, $roster);
                }
            });
            self::assertSame([], $this->presenceQueries($steady), 'an unchanged heartbeat costs what it did before');

            cache()->delete('presence.touched.' . $server->id);
            $minute = $this->queries(function () use ($server, $roster): void {
                for ($i = 0; $i < 5; $i++) {
                    $this->sync($server, $roster);
                    $this->sync($server, ['full' => false]);
                }
            });
            $writes = array_filter(
                $this->presenceQueries($minute),
                static fn(string $q): bool => !str_starts_with($q, 'SELECT'),
            );
            self::assertCount(1, $writes, implode("\n", $writes));
            self::assertStringStartsWith('UPDATE', (string) reset($writes));
            self::assertCount(2, $this->presenceQueries($minute));
            self::assertCount(50, $this->sessions($server), 'no new rows');

            $this->age($server, 60);
            $leave = $this->queries(fn() => $this->sync($server, []));
            $rejoin = $this->queries(fn() => $this->sync($server, $roster));
            self::assertCount(100, $this->sessions($server));
            self::assertLessThan(
                80,
                count($this->presenceQueries($rejoin)),
                'known players rejoin in a few batched writes',
            );

            // Past the creation of players nobody has seen (three queries each in PlayerService),
            // a join is one insert per player plus a fixed handful.
            self::assertLessThan(( 50 * 4 ) + 30, count($join));
            self::assertLessThan(( 50 * 4 ) + 30, count($leave));
        } finally {
            $this->cleanup();
        }
    }

    public function test_a_mass_join_and_leave_cost_the_same_number_of_queries_for_any_roster(): void
    {
        $this->boot();

        try {
            $cost = [];
            foreach ([10, 50] as $n) {
                $server = $this->server();
                $roster = [];
                for ($i = 0; $i < $n; $i++) {
                    $roster[] = $this->wire($this->uuid());
                }

                $cost['first join'][$n] = $this->playerQueries(fn() => $this->sync($server, $roster));
                $this->age($server, 600);
                $cost['leave'][$n] = $this->playerQueries(fn() => $this->sync($server, []));
                $cost['join'][$n] = $this->playerQueries(fn() => $this->sync($server, $roster));
                self::assertCount($n * 2, $this->sessions($server));
                self::assertEqualsWithDelta(
                    $n * 600,
                    (int) array_sum(array_column($this->sessions($server), 'seconds')),
                    $n * 5,
                );
            }

            foreach ($cost as $step => $queries) {
                self::assertSame($queries[10], $queries[50], $step . ' grows with the roster');
                self::assertLessThanOrEqual(25, $queries[50], $step);
            }
        } finally {
            $this->cleanup();
        }
    }

    public function test_two_concurrent_syncs_of_one_server_open_one_session_per_player(): void
    {
        $this->boot();
        $server = $this->server();

        try {
            $roster = [$this->wire($this->uuid()), $this->wire($this->uuid()), $this->wire($this->uuid())];
            $startAt = (string) ( microtime(true) + 1.5 );
            $procs = [];
            $pipes = [];
            foreach ([0, 1] as $i) {
                $procs[$i] = proc_open(
                    [
                        PHP_BINARY,
                        __DIR__ . '/Fixtures/presence-sync-race-worker.php',
                        $startAt,
                        (string) $server->id,
                        json_encode($roster),
                    ],
                    [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                    $pipes[$i],
                );
            }
            foreach ($procs as $i => $proc) {
                $raw = trim((string) stream_get_contents($pipes[$i][1]));
                $err = trim((string) stream_get_contents($pipes[$i][2]));
                proc_close($proc);
                self::assertSame(['ok' => true], json_decode($raw, true), 'worker failed: ' . $raw . ' ' . $err);
            }

            $rows = $this->sessions($server);
            self::assertCount(3, $rows);
            self::assertCount(3, array_unique(array_column($rows, 'identity_value')));
            self::assertCount(3, array_unique(array_column($rows, 'player_id')));
            self::assertSame(3, $this->rows('player_server_time', ['server_id' => $server->id]));
        } finally {
            $this->cleanup();
        }
    }

    public function test_reads_agree_with_each_other_and_include_the_running_session(): void
    {
        $this->boot();
        $one = $this->server();
        $two = $this->server();

        try {
            $presence = app(PlayerPresence::class);
            $identity = new IdentityRef('minecraft', $this->uuid());
            $other = new IdentityRef('minecraft', $this->uuid());

            $presence->open($one, $identity);
            $this->age($one, 300);
            $presence->close($one, $identity);
            $presence->open($two, $identity);
            $this->age($two, 200);
            $presence->close($two, $identity);
            $presence->open($one, $identity);
            $presence->open($one, $other);
            $this->age($one, 120);

            $player = app(PlayerService::class)->resolvePlayer($identity);
            $rival = app(PlayerService::class)->resolvePlayer($other);
            $from = new DateTimeImmutable('today -2 days');
            $to = new DateTimeImmutable('tomorrow');

            $total = $presence->timeOn($player);
            self::assertEqualsWithDelta(620, $total, 8);
            self::assertEqualsWithDelta(420, $presence->timeOn($player, $one), 6);
            self::assertEqualsWithDelta(200, $presence->timeOn($player, $two), 4);
            self::assertEqualsWithDelta($total, $presence->timeBetween($player, $from, $to), 2);
            self::assertEqualsWithDelta($total, array_sum($presence->daily($player, $from, $to)), 2);
            self::assertEqualsWithDelta(200, $presence->timeBetween($player, $from, $to, $two->id), 4);

            $batch = $presence->timeForPlayers([$player->id, $rival->id, 0], $from, $to);
            self::assertEqualsWithDelta($total, $batch[$player->id], 2);
            self::assertEqualsWithDelta(120, $batch[$rival->id], 4);

            $servers = $presence->servers($player);
            self::assertSame([$one->id, $two->id], array_map(static fn($row): int => $row->server_id, $servers));
            self::assertEqualsWithDelta(
                $total,
                array_sum(array_map(static fn($row): int => $row->seconds, $servers)),
                2,
            );

            $top = array_values(array_filter(
                $presence->top($from, $to, null, 100),
                static fn(array $row): bool => in_array($row['player_id'], [$player->id, $rival->id], true),
            ));
            self::assertSame([$player->id, $rival->id], array_column($top, 'player_id'));
            self::assertEqualsWithDelta($total, $top[0]['seconds'], 2);

            $sessions = $presence->sessions($player);
            self::assertCount(3, $sessions);
            self::assertNull($sessions[0]->endedAt);
            self::assertCount(2, $presence->sessions($player, 20, $sessions[0]->id));
            self::assertCount(1, $presence->sessions($player, 20, null, $two->id));

            self::assertSame($one->id, $presence->currentServer($player));
            self::assertSame(
                [$player->id => $one->id, $rival->id => $one->id],
                $presence->currentServers([$player->id, $rival->id, 0]),
            );
            $presence->close($one, $other);
            self::assertSame([$player->id => $one->id], $presence->currentServers([$player->id, $rival->id]));
            self::assertEqualsWithDelta(time(), $presence->lastSeen($player)?->getTimestamp(), 5);
            self::assertLessThanOrEqual(
                $presence->lastSeen($player, $one)?->getTimestamp(),
                $presence->firstSeen($player, $one)?->getTimestamp(),
            );
            self::assertNull($presence->firstSeen($rival, $two));
            self::assertNull($presence->lastSeen(new Player()));
            self::assertSame(0, $presence->timeOn(new Player()));
        } finally {
            $this->cleanup();
        }
    }

    public function test_merge_moves_sessions_and_totals_and_unmerge_gives_them_back(): void
    {
        $this->boot();
        $server = $this->server();

        try {
            $presence = app(PlayerPresence::class);
            $a = new IdentityRef('minecraft', $this->uuid());
            $b = new IdentityRef('minecraft', $this->uuid());

            $presence->open($server, $a);
            $presence->open($server, $b);
            db()->update(
                'player_sessions',
                ['started_at' => new DateTimeImmutable('-600 seconds')],
                [
                    'identity_value' => $a->value,
                ],
            )->run();
            db()->update(
                'player_sessions',
                ['started_at' => new DateTimeImmutable('-300 seconds')],
                [
                    'identity_value' => $b->value,
                ],
            )->run();
            $presence->close($server, $a);
            $presence->close($server, $b);

            $players = app(PlayerService::class);
            $winner = $players->resolvePlayer($a);
            $loser = $players->resolvePlayer($b);
            // The loser came to this server first: the merged row takes its first visit.
            $first = static fn(int $playerId, string $at) => db()->update(
                'player_server_time',
                ['first_seen_at' => new DateTimeImmutable($at)],
                ['player_id' => $playerId],
            )->run();
            $first($winner->id, '-300 seconds');
            $first($loser->id, '-900 seconds');
            $won = $presence->timeOn($winner);
            $lost = $presence->timeOn($loser);
            self::assertEqualsWithDelta(600, $won, 4);
            self::assertEqualsWithDelta(300, $lost, 4);
            $from = new DateTimeImmutable('today -1 day');
            $to = new DateTimeImmutable('tomorrow');

            $merge = app(PlayerMergeService::class)->merge($winner, $loser);

            self::assertSame($won + $lost, $presence->timeOn($winner));
            self::assertSame($won + $lost, $presence->timeBetween($winner, $from, $to));
            self::assertCount(2, $presence->sessions($winner));
            self::assertSame(2, (int) $this->column('player_server_time', 'sessions', ['player_id' => $winner->id]));
            self::assertEqualsWithDelta(time() - 900, $presence->firstSeen($winner)?->getTimestamp(), 6);
            self::assertSame(0, $this->rows('player_server_time', ['player_id' => $loser->id]));
            self::assertSame(0, $this->rows('player_daily_time', ['player_id' => $loser->id]));

            $restored = app(PlayerMergeService::class)->unmerge($merge);

            self::assertSame($won, $presence->timeOn($winner));
            self::assertSame($lost, $presence->timeOn($restored));
            self::assertSame($won, $presence->timeBetween($winner, $from, $to));
            self::assertSame($lost, $presence->timeBetween($restored, $from, $to));
            self::assertCount(1, $presence->sessions($winner));
            self::assertCount(1, $presence->sessions($restored));
            self::assertSame(1, (int) $this->column('player_server_time', 'sessions', ['player_id' => $winner->id]));
            self::assertEqualsWithDelta(time() - 900, $presence->firstSeen($restored)?->getTimestamp(), 6);
            self::assertEqualsWithDelta(time() - 300, $presence->firstSeen($winner)?->getTimestamp(), 6);
        } finally {
            $this->cleanup();
        }
    }

    public function test_retention_trims_old_sessions_and_days_but_never_open_ones_or_lifetime_totals(): void
    {
        $this->boot();
        $server = $this->server();

        try {
            $base = ['player_id' => 987654321, 'server_id' => $server->id, 'identity_type' => 'minecraft'];
            $session = static fn(string $value, string $started, ?string $ended): array => $base
            + [
                'identity_value' => $value,
                'started_at' => new DateTimeImmutable($started),
                'last_seen_at' => new DateTimeImmutable($ended ?? $started),
                'ended_at' => $ended === null ? null : new DateTimeImmutable($ended),
                'seconds' => 60,
                'source' => 'sync',
            ];
            foreach ([
                $session('old', '-100 days', '-100 days +1 minute'),
                $session('recent', '-80 days', '-80 days +1 minute'),
                $session('open', '-100 days', null),
            ] as $row) {
                db()->insert('player_sessions')->values($row)->run();
            }

            $key = ['player_id' => 987654321, 'server_id' => $server->id];
            foreach (['-401 days' => 10, '-399 days' => 20] as $day => $seconds) {
                db()
                    ->insert('player_daily_time')
                    ->values(
                        $key
                        + [
                            'day' => ( new DateTimeImmutable($day) )->format('Y-m-d'),
                            'seconds' => $seconds,
                            'sessions' => 1,
                        ],
                    )
                    ->run();
            }
            db()
                ->insert('player_server_time')
                ->values(
                    $key
                    + [
                        'seconds' => 30,
                        'sessions' => 2,
                        'first_seen_at' => new DateTimeImmutable('-401 days'),
                        'last_seen_at' => new DateTimeImmutable('-80 days'),
                    ],
                )
                ->run();

            app(RetentionCleanupService::class)->run();

            self::assertSame(['recent', 'open'], array_column($this->sessions($server), 'identity_value'));
            self::assertSame(20, $this->dailySum(987654321));
            self::assertSame(30, (int) $this->column('player_server_time', 'seconds', $key));
        } finally {
            $this->cleanup();
        }
    }

    public function test_a_broken_presence_layer_never_breaks_the_heartbeat(): void
    {
        $app = $this->boot();
        $server = $this->server();

        try {
            $app->bind(PlayerPresence::class, new class() {
                public function reconcile(): never
                {
                    throw new \RuntimeException('presence is down');
                }
            });

            $response = app(LinkSyncService::class)->sync($server, ['players' => [$this->wire($this->uuid())]]);

            self::assertSame($server->id, $response['server_id']);
            self::assertArrayHasKey('commands', $response);
            self::assertCount(1, LinkLiveState::get($server->id)['players']);
        } finally {
            $this->cleanup();
        }
    }

    public function test_the_player_card_shows_play_time_and_the_last_visit(): void
    {
        $app = $this->boot();
        $server = $this->server();

        try {
            $presence = app(PlayerPresence::class);
            $identity = new IdentityRef('minecraft', $this->uuid());
            $presence->open($server, $identity, 'PHPUnit Presence');
            $this->age($server, ( 3 * 3600 ) + ( 25 * 60 ));
            $presence->close($server, $identity);
            $player = app(PlayerService::class)->resolvePlayer($identity);

            $lines = app(PlayerCard::class)->lines($player, null);
            $line = array_values(array_filter(
                $lines,
                static fn($l): bool => $l->label === __('gamelink.presence.playtime'),
            ));
            self::assertCount(1, $line, 'the core registers its own card line');
            self::assertStringContainsString('3', $line[0]->value);
            self::assertStringContainsString('25', $line[0]->value);
            self::assertStringContainsString(date('d.m.Y'), $line[0]->value);

            user()->clearCurrentUser();
            $request = FluteRequest::create('/players/' . $player->id, 'GET');
            $app->bind(FluteRequest::class, $request);
            $html = (string) $app->get(RouterInterface::class)->dispatch($request)->getContent();

            self::assertStringContainsString(__('gamelink.presence.playtime'), $html);
            self::assertStringContainsString($line[0]->value, html_entity_decode($html));

            $silent = new Player();
            $silent->saveOrFail();
            self::assertSame(
                [],
                array_filter(
                    app(PlayerCard::class)->lines($silent, null),
                    static fn($l): bool => $l->label === __('gamelink.presence.playtime'),
                ),
            );
            $silent->delete();
        } finally {
            $this->cleanup();
        }
    }

    public function test_the_admin_player_card_shows_play_time(): void
    {
        $app = $this->boot('/admin/players');
        $server = $this->server();

        try {
            $presence = app(PlayerPresence::class);
            $identity = new IdentityRef('minecraft', $this->uuid());
            $presence->open($server, $identity, 'PHPUnit Presence');
            $this->age($server, ( 3 * 3600 ) + ( 25 * 60 ));
            $presence->close($server, $identity);
            $player = app(PlayerService::class)->resolvePlayer($identity);

            $role = new Role();
            $role->name = 'phpunit_presence_' . bin2hex(random_bytes(3));
            $role->priority = 5;
            $role->addPermission(Permission::query()->where(['name' => 'admin.boss'])->fetchOne());
            $role->save();
            $admin = new User();
            $admin->name = 'PHPUnit Presence Admin';
            $admin->email = 'phpunit_presence_' . bin2hex(random_bytes(4)) . '@example.test';
            $admin->verified = true;
            $admin->addRole($role);
            $admin->save();
            $this->accounts = [$admin, $role];
            user()->setCurrentUser($admin);

            $app->get(\Flute\Admin\AdminPanel::class)->initialize();
            $page = new \Flute\Admin\Packages\Players\Pages\PlayerCardPage();
            $schema = json_encode(
                $page->schema(\Flute\Admin\UI\PageContext::permissive([], [
                    'player' => (string) $player->id,
                ]))->toArray(),
                JSON_UNESCAPED_UNICODE,
            );

            self::assertStringContainsString('admin-players.playtime', $schema);
            self::assertStringContainsString(
                \Flute\Core\Players\Surfaces\PlaytimeCardLine::duration(( 3 * 3600 ) + ( 25 * 60 )),
                $schema,
            );

            self::assertSame(0, $presence->timeOnForUser($admin), 'an account without a player has no play time');
            app(PlayerService::class)->attach($player, new IdentityRef('user', (string) $admin->id));
            self::assertSame($presence->timeOn($player), $presence->timeOnForUser($admin));
            self::assertSame(0, $presence->timeOnForUser($admin, $this->server()));
        } finally {
            $this->cleanup();
        }
    }

    private function boot(string $uri = '/'): \Flute\Core\App
    {
        $app = $this->bootApp($uri);
        $app->get(DatabaseConnection::class)->getOrm();

        foreach ([PlayerSessionStarted::NAME, PlayerSessionEnded::NAME] as $name) {
            // Installed modules answer a session with queries of their own; the budgets here are the core's.
            foreach (events()->getListeners($name) as $listener) {
                $owner = match (true) {
                    $listener instanceof \Closure => (new \ReflectionFunction($listener))
                        ->getClosureScopeClass()
                        ?->getName(),
                    is_array($listener) => is_object($listener[0]) ? $listener[0]::class : $listener[0],
                    is_object($listener) => $listener::class,
                    default => is_string($listener) ? $listener : null,
                };
                if (str_starts_with((string) $owner, 'Flute\\Modules\\')) {
                    events()->removeListener($name, $listener);
                }
            }
            events()->addListener($name, function (object $event): void {
                $this->events[] = $event;
                $this->transactionLevels[] = db()->getDriver()->getTransactionLevel();
            });
        }

        return $app;
    }

    private function server(): Server
    {
        $server = new Server();
        $server->name = 'PHPUnit Presence ' . bin2hex(random_bytes(3));
        $server->ip = '127.0.0.1';
        $server->port = 25565;
        $server->mod = 'minecraft';
        $server->saveOrFail();

        return $this->servers[] = $server;
    }

    private function uuid(): string
    {
        return 'bbbbbbbb-0000-4000-8000-' . bin2hex(random_bytes(6));
    }

    /**
     * @param array<string, int> $stats
     * @return array<string, mixed>
     */
    private function wire(string $uuid, string $name = 'Player', array $stats = []): array
    {
        return ['identity' => ['type' => 'minecraft', 'value' => $uuid], 'name' => $name, 'stats' => $stats];
    }

    /**
     * @param array<mixed> $payload a player list, or a whole payload when it carries `full`
     */
    private function sync(Server $server, array $payload): void
    {
        app(LinkSyncService::class)->sync(
            $server,
            array_key_exists('full', $payload) ? $payload : ['players' => $payload],
        );
    }

    /** What a few minutes of silence do: the cached roster and the write marker are gone. */
    private function forget(Server $server): void
    {
        cache()->delete(CacheKeys::linkServer($server->id));
        cache()->delete('presence.touched.' . $server->id);
    }

    private function age(Server $server, int $started, int $seen = 0): void
    {
        db()->update(
            'player_sessions',
            [
                'started_at' => new DateTimeImmutable('@' . ( time() - $started )),
                'last_seen_at' => new DateTimeImmutable('@' . ( time() - $seen )),
            ],
            ['server_id' => $server->id, 'ended_at' => null],
        )->run();
    }

    /** @return list<array<string, mixed>> */
    private function sessions(Server $server): array
    {
        return db()
            ->select()
            ->from('player_sessions')
            ->where('server_id', $server->id)
            ->orderBy('id')
            ->run()
            ->fetchAll();
    }

    /** @param array<string, mixed> $where */
    private function column(string $table, string $column, array $where): mixed
    {
        return db()->select($column)->from($table)->where($where)->run()->fetchColumn();
    }

    /** @param array<string, mixed> $where */
    private function rows(string $table, array $where): int
    {
        return db()->select()->from($table)->where($where)->count();
    }

    private function dailySum(int $playerId): int
    {
        return (int) array_sum(array_column(
            db()->select('seconds')->from('player_daily_time')->where('player_id', $playerId)->run()->fetchAll(),
            'seconds',
        ));
    }

    /**
     * @template T of object
     * @param class-string<T> $class
     * @return list<T>
     */
    private function eventsOf(string $class): array
    {
        return array_values(array_filter($this->events, static fn(object $e): bool => $e instanceof $class));
    }

    /** @return list<string> */
    private function queries(callable $work): array
    {
        $logger = new class() extends AbstractLogger {
            /** @var list<string> */
            public array $queries = [];

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                if (preg_match('/^(SELECT|INSERT|UPDATE|DELETE) /', (string) $message) === 1) {
                    $this->queries[] = (string) $message;
                }
            }
        };

        $driver = db()->getDriver();
        self::assertInstanceOf(\Psr\Log\LoggerAwareInterface::class, $driver);
        $driver->setLogger($logger);
        try {
            $work();
        } finally {
            $driver->setLogger(new \Psr\Log\NullLogger());
        }

        return $logger->queries;
    }

    /** Queries on player tables and the server lock; the rest of a heartbeat is left out. */
    private function playerQueries(callable $work): int
    {
        return count(preg_grep('/player|FOR UPDATE/', $this->queries($work)));
    }

    /**
     * @param list<string> $queries
     * @return list<string>
     */
    private function presenceQueries(array $queries): array
    {
        return array_values(array_filter(
            $queries,
            static fn(string $q): bool => (
                preg_match('/player_sessions|player_server_time|player_daily_time|FOR UPDATE/', $q) === 1
            ),
        ));
    }

    private function cleanup(): void
    {
        user()->clearCurrentUser();
        $db = db();
        foreach ($this->accounts as $row) {
            // Raw: an account is only soft-deleted through the entity.
            if ($row instanceof User) {
                $db->delete('user_roles', ['user_id' => $row->id])->run();
                $db->delete('users', ['id' => $row->id])->run();
            } else {
                $row->delete();
            }
        }

        foreach ($this->servers as $server) {
            $playerIds = array_map('intval', array_column(
                $db
                    ->select('player_id')
                    ->distinct()
                    ->from('player_sessions')
                    ->where('server_id', $server->id)
                    ->run()
                    ->fetchAll(),
                'player_id',
            ));
            foreach ($playerIds as $playerId) {
                $db->delete('player_merges', ['winner_id' => $playerId])->run();
                $db->delete('audit_logs', ['entity' => 'player', 'entity_id' => (string) $playerId])->run();
            }
            PresenceRows::purge($server->id);
            $db->delete('command_deliveries', ['server_id' => $server->id])->run();
            $db->delete('server_online_hours', ['server_id' => $server->id])->run();
            $db->delete('servers', ['id' => $server->id])->run();
        }
    }
}
