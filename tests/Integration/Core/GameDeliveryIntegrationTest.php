<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use DateTimeImmutable;
use Flute\Core\Api\GameLink\LinkLiveState;
use Flute\Core\Api\GameLink\LinkSyncService;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\CommandDelivery;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Database\Entities\User;
use Flute\Core\Players\PlayerService;
use Flute\Core\Players\Values\IdentityRef;
use Flute\Core\Servers\CommandDeliveryQueue;
use Flute\Core\Servers\DeliveryStatus;
use Flute\Core\Servers\Events\CommandDeliveryFinished;
use Flute\Core\Servers\Exceptions\GameActionUnavailable;
use Flute\Core\Servers\GameAction;
use Flute\Core\Servers\GameActions;
use Flute\Core\Servers\ServerConnectTokenService;
use Flute\Core\Servers\Values\ActionSupport;
use Flute\Core\Servers\Values\ModuleAction;
use Flute\Core\Services\RetentionCleanupService;
use Flute\Tests\Support\IntegrationTestCase;
use Flute\Tests\Support\PresenceRows;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Writes to a game server through the action vocabulary: one row per dedupe key, one result event per delivery.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class GameDeliveryIntegrationTest extends IntegrationTestCase
{
    private const UUID = '069a79f4-44e9-4726-a5be-fca90e38aaf5';

    /** @var list<int> */
    private array $servers = [];

    protected function tearDown(): void
    {
        foreach ($this->servers as $id) {
            db()->delete('command_deliveries', ['server_id' => $id])->run();
            PresenceRows::purge($id);
            db()->delete('servers', ['id' => $id])->run();
        }

        parent::tearDown();
    }

    public function test_send_queues_the_action_once_per_dedupe_key(): void
    {
        $server = $this->server();
        $actions = app(GameActions::class);
        $player = new IdentityRef('minecraft', self::UUID);

        $first = $actions->send($server, GameAction::GroupAdd, ['group' => 'vip'], 'rewards', $player, 'grant:1:add');
        $again = $actions->send($server, GameAction::GroupAdd, ['group' => 'vip'], 'rewards', $player, 'grant:1:add');
        $other = $actions->send(
            $server,
            GameAction::GroupRemove,
            ['group' => 'vip'],
            'rewards',
            $player,
            'grant:1:remove',
        );
        $foreign = $actions->send($server, GameAction::GroupAdd, ['group' => 'vip'], 'example', $player, 'grant:1:add');

        self::assertSame($first->id, $again->id);
        self::assertNotSame($first->id, $other->id);
        self::assertNotSame($first->id, $foreign->id, 'a key is unique within its source only');
        self::assertSame(3, $this->queued($server));

        self::assertSame(CommandDelivery::STATUS_PENDING, $first->status);
        self::assertSame(CommandDelivery::KIND_ACTION, $first->kind);
        self::assertSame('group.add', $first->command);
        self::assertSame(['args' => ['group' => 'vip']], $first->payload);
        self::assertNull($first->expiresAt, 'a state action waits for the server however long');
        self::assertFalse($first->require_online);
        self::assertSame(
            $first->id,
            app(CommandDeliveryQueue::class)->find($server->id, 'rewards', 'grant:1:add')?->id,
        );

        $kick = $actions->send($server, GameAction::Kick, ['reason' => 'afk'], 'example', $player);
        self::assertTrue($kick->require_online);
        self::assertEqualsWithDelta(time() + 120, $kick->expiresAt?->getTimestamp(), 5);

        $raw = $actions->send($server, GameAction::Raw, ['command' => 'say hi'], 'rewards');
        self::assertSame(CommandDelivery::KIND_RAW, $raw->kind);
        self::assertSame('say hi', $raw->command);

        // A finished delivery is still the answer to its key: running it again is retry().
        db()->update('command_deliveries', ['status' => 'failed'], ['id' => $first->id])->run();
        self::assertSame(
            $first->id,
            $actions->send($server, GameAction::GroupAdd, ['group' => 'vip'], 'rewards', $player, 'grant:1:add')->id,
        );
        self::assertSame('failed', app(CommandDeliveryQueue::class)->status($first->id));
    }

    public function test_two_processes_sending_one_key_leave_one_row(): void
    {
        $server = $this->server();
        $key = 'race:' . bin2hex(random_bytes(4));

        $startAt = (string) ( microtime(true) + 1.5 );
        $procs = [];
        $pipes = [];
        foreach ([0, 1, 2] as $i) {
            $procs[$i] = proc_open(
                [PHP_BINARY, __DIR__ . '/Fixtures/game-action-race-worker.php', $startAt, (string) $server->id, $key],
                [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes[$i],
            );
        }

        $ids = [];
        foreach ($procs as $i => $proc) {
            $raw = trim((string) stream_get_contents($pipes[$i][1]));
            $err = trim((string) stream_get_contents($pipes[$i][2]));
            proc_close($proc);
            $decoded = json_decode($raw, true);
            self::assertIsArray($decoded, 'worker failed: ' . $raw . ' ' . $err);
            $ids[] = $decoded[0];
        }

        self::assertCount(1, array_unique($ids), 'every sender is answered with the same delivery');
        self::assertSame(1, $this->queued($server));
    }

    public function test_what_the_server_cannot_do_is_refused_before_the_queue(): void
    {
        $server = $this->server();
        $actions = app(GameActions::class);
        $player = new IdentityRef('minecraft', self::UUID);

        self::assertSame(ActionSupport::Unknown, $actions->supports($server, GameAction::CommsMute));
        self::assertSame([$server], $actions->capableServers([$server], GameAction::CommsMute));

        $this->refused('invalid_args', static fn() => $actions->send(
            $server,
            GameAction::GroupAdd,
            ['group' => ['vip']],
            'phpunit',
            $player,
        ));
        $this->refused('invalid_args', static fn() => $actions->send(
            $server,
            GameAction::GroupAdd,
            [],
            'phpunit',
            $player,
        ));
        $this->refused('invalid_args', static fn() => $actions->send(
            $server,
            GameAction::GroupAdd,
            ['group' => 'vip'],
            'phpunit',
        ));
        $this->refused('invalid_args', static fn() => $actions->send(
            $server,
            GameAction::MessageBroadcast,
            ['text' => str_repeat('x', 513)],
            'phpunit',
        ));
        $this->refused('invalid_args', static fn() => $actions->send(
            $server,
            'group.rename',
            ['group' => 'vip'],
            'phpunit',
        ));
        $this->refused('no_identity', static fn() => $actions->send(
            $server,
            GameAction::Kick,
            ['reason' => ''],
            'phpunit',
            new IdentityRef('minecraft', 'nope'),
        ));

        LinkLiveState::put($server->id, [
            'interval' => 30,
            'platform' => ['actions' => ['group.add', 'raw']],
            'players' => [],
        ]);

        self::assertSame(ActionSupport::Yes, $actions->supports($server, GameAction::GroupAdd));
        self::assertSame(ActionSupport::No, $actions->supports($server, GameAction::CommsMute));
        self::assertSame([], $actions->capableServers([$server], GameAction::CommsMute));
        $this->refused('unsupported_action', static fn() => $actions->send(
            $server,
            GameAction::CommsMute,
            ['reason' => 'x', 'duration' => 60],
            'phpunit',
            $player,
        ));

        $bare = $this->server(token: false);
        self::assertSame(ActionSupport::No, $actions->supports($bare, GameAction::GroupAdd));
        $this->refused('no_link', static fn() => $actions->send(
            $bare,
            GameAction::GroupAdd,
            ['group' => 'vip'],
            'phpunit',
            $player,
        ));

        self::assertSame(0, $this->queued($server) + $this->queued($bare), 'a refusal leaves no row');
    }

    public function test_a_module_action_takes_the_same_path(): void
    {
        $server = $this->server();
        $actions = app(GameActions::class);
        $player = new IdentityRef('minecraft', self::UUID);

        $actions->register(
            new ModuleAction('clans.tag', ['tag', 'name'], needsPlayer: true, ttl: 600, requireOnline: true),
        );

        try {
            $actions->register(new ModuleAction('ban.forever'));
            self::fail('a module took a core namespace');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('ban.forever', $e->getMessage());
        }

        $this->refused('invalid_args', static fn() => $actions->send(
            $server,
            'clans.tag',
            ['tag' => 'FLT'],
            'clans',
            $player,
        ));
        $this->refused('invalid_args', static fn() => $actions->send(
            $server,
            'clans.tag',
            ['tag' => 'FLT', 'name' => 'Flute'],
            'clans',
        ));

        $delivery = $actions->send(
            $server,
            'clans.tag',
            ['tag' => 'FLT', 'name' => 'Flute'],
            'clans',
            $player,
            'clan:7:tag:3',
        );
        self::assertSame('clans.tag', $delivery->command);
        self::assertTrue($delivery->require_online);
        self::assertEqualsWithDelta(time() + 600, $delivery->expiresAt?->getTimestamp(), 5);
        self::assertSame(
            $delivery->id,
            $actions->send(
                $server,
                'clans.tag',
                ['tag' => 'FLT', 'name' => 'Flute'],
                'clans',
                $player,
                'clan:7:tag:3',
            )->id,
        );

        LinkLiveState::put($server->id, [
            'interval' => 30,
            'platform' => ['actions' => ['group.add']],
            'players' => [],
        ]);
        $this->refused('unsupported_action', static fn() => $actions->send(
            $server,
            'clans.tag',
            ['tag' => '', 'name' => 'Flute'],
            'clans',
            $player,
        ));

        $seen = [];
        events()->addListener(CommandDeliveryFinished::NAME, static function (CommandDeliveryFinished $e) use (
            &$seen,
        ): void {
            if ($e->source === 'clans') {
                $seen[] = [$e->dedupeKey, $e->action, $e->status, $e->reason];
            }
        });

        $queue = app(CommandDeliveryQueue::class);
        $row = $queue->claimBatch($server->id, 10, [self::UUID])[0];
        $queue->ack($server->id, (int) $row['id'], (string) $row['claim_token'], 'failed', 'unsupported_action');

        self::assertSame([['clan:7:tag:3', 'clans.tag', 'failed', 'unsupported_action']], $seen);
    }

    public function test_an_action_of_one_game_is_neither_run_nor_offered_on_another(): void
    {
        $silent = $this->server(mod: 'examplegame');
        $unlinked = $this->server(token: false, mod: 'examplegame');
        $lacking = $this->server(mod: 'examplegame');
        $otherGame = $this->server();
        $actions = app(GameActions::class);
        $actions->register(new ModuleAction('example.give', ['item'], games: ['examplegame']));
        LinkLiveState::put($lacking->id, [
            'interval' => 30,
            'platform' => ['actions' => ['group.add']],
            'players' => [],
        ]);
        $all = [$silent, $unlinked, $lacking, $otherGame];

        self::assertSame(ActionSupport::Unknown, $actions->supports($silent, 'example.give'));
        self::assertSame(ActionSupport::No, $actions->supports($otherGame, 'example.give'));
        self::assertSame([$silent], $actions->capableServers($all, 'example.give'));
        self::assertSame([$silent, $unlinked], $actions->offeredServers($all, 'example.give'));
        self::assertSame($all, $actions->offeredServers($all, GameAction::GroupAdd));
        $this->refused('unsupported_action', static fn() => $actions->send(
            $otherGame,
            'example.give',
            ['item' => 'x'],
            'example',
        ));
    }

    public function test_every_ending_announces_itself_once_after_the_status_is_stored(): void
    {
        $server = $this->server();
        $queue = app(CommandDeliveryQueue::class);
        $actions = app(GameActions::class);

        $seen = [];
        events()->addListener(CommandDeliveryFinished::NAME, static function (CommandDeliveryFinished $e) use (
            &$seen,
            $queue,
        ): void {
            self::assertSame($e->status, $queue->status($e->deliveryId), 'the listener reads the stored status');
            $seen[$e->deliveryId][] = $e->status . ':' . $e->reason . ':' . $e->action;
        });

        $send = static fn(string $text, ?DateTimeImmutable $expiresAt = null): int => $actions->send(
            $server,
            GameAction::MessageBroadcast,
            ['text' => $text],
            'phpunit',
            expiresAt: $expiresAt ?? new DateTimeImmutable('+1 hour'),
        )->id;
        $claim = static function (int $id) use ($queue, $server): string {
            foreach ($queue->claimBatch($server->id, 50) as $row) {
                if ((int) $row['id'] === $id) {
                    return (string) $row['claim_token'];
                }
            }
            self::fail('delivery ' . $id . ' was not claimed');
        };

        $done = $send('done');
        $token = $claim($done);
        self::assertSame('done', $queue->ack($server->id, $done, $token, 'done'));
        self::assertSame(
            'done',
            $queue->ack($server->id, $done, $token, 'done'),
            'a repeated ack is answered, not re-announced',
        );
        self::assertSame(['done::message.broadcast'], $seen[$done]);

        $refused = $send('refused');
        $queue->ack($server->id, $refused, $claim($refused), 'failed', 'unsupported_action');
        self::assertSame(['failed:unsupported_action:message.broadcast'], $seen[$refused]);

        $worn = $send('worn');
        self::assertSame('pending', $queue->ack($server->id, $worn, $claim($worn), 'failed', 'boom'));
        self::assertSame('pending', $queue->ack($server->id, $worn, $claim($worn), 'failed', 'boom'));
        self::assertArrayNotHasKey($worn, $seen, 'a retryable failure is not an ending');
        self::assertSame('failed', $queue->ack($server->id, $worn, $claim($worn), 'failed', 'boom'));
        self::assertSame(['failed:boom:message.broadcast'], $seen[$worn]);

        $lapsed = $send('lapsed');
        $claim($lapsed);
        db()->update('command_deliveries', ['attempts' => 3], ['id' => $lapsed])->run();
        $queue->sweepStale(new DateTimeImmutable('+1 minute'));
        $queue->sweepStale(new DateTimeImmutable('+1 minute'));
        self::assertSame(
            ['failed:' . CommandDeliveryQueue::REASON_CLAIM_LAPSED . ':message.broadcast'],
            $seen[$lapsed],
        );

        $expired = $send('expired', new DateTimeImmutable('-1 minute'));
        $queue->expireDue($server->id);
        $queue->expireDue();
        self::assertSame(['expired:expired:message.broadcast'], $seen[$expired]);

        $cancelled = $send('cancelled');
        self::assertTrue($queue->cancel($cancelled));
        self::assertFalse($queue->cancel($cancelled));
        self::assertFalse($queue->cancel($done), 'only a pending delivery can be withdrawn');
        self::assertSame(['expired:cancelled:message.broadcast'], $seen[$cancelled]);

        $raw = $actions->send($server, GameAction::Raw, ['command' => 'say hi'], 'phpunit', dedupeKey: 'raw:1')->id;
        $queue->ack($server->id, $raw, $claim($raw), 'done');
        self::assertSame(['done::raw'], $seen[$raw]);

        // retry: back to the queue with fresh attempts and the lifetime it had; no event.
        $before = count($seen, COUNT_RECURSIVE);
        self::assertFalse($queue->retry($done));
        self::assertTrue($queue->retry($expired));
        self::assertTrue($queue->retry($worn));
        $row = db()->select()->from('command_deliveries')->where('id', $worn)->run()->fetch();
        self::assertSame('pending', $row['status']);
        self::assertSame(0, (int) $row['attempts']);
        self::assertNull($row['last_error']);
        // Stored in the driver's zone, not the site's.
        $expires = new \DateTimeImmutable((string) $row['expires_at'], db()->getDriver()->getTimezone());
        self::assertEqualsWithDelta(time() + 3600, $expires->getTimestamp(), 10);
        self::assertSame($before, count($seen, COUNT_RECURSIVE));
        $queue->ack($server->id, $worn, $claim($worn), 'done');
        self::assertSame(['failed:boom:message.broadcast', 'done::message.broadcast'], $seen[$worn]);
    }

    public function test_a_throwing_listener_does_not_break_the_ack(): void
    {
        $server = $this->server();
        $queue = app(CommandDeliveryQueue::class);
        events()->addListener(CommandDeliveryFinished::NAME, static fn() => throw new \RuntimeException('listener'));

        $id = $queue->enqueueCommand($server->id, 'say hi', 'phpunit')->id;
        $token = (string) $queue->claimBatch($server->id)[0]['claim_token'];

        self::assertSame('done', $queue->ack($server->id, $id, $token, 'done'));
    }

    public function test_finished_deliveries_are_pruned_and_live_ones_kept(): void
    {
        $server = $this->server();
        $queue = app(CommandDeliveryQueue::class);
        $old = new DateTimeImmutable('-91 days');

        $ids = [];
        foreach (['done', 'failed', 'expired', 'pending', 'claimed'] as $status) {
            $ids[$status] = $queue->enqueueCommand($server->id, 'say ' . $status, 'phpunit')->id;
            db()->update(
                'command_deliveries',
                ['status' => $status, 'updated_at' => $old, 'created_at' => $old],
                ['id' => $ids[$status]],
            )->run();
        }
        $fresh = $queue->enqueueCommand($server->id, 'say fresh', 'phpunit')->id;
        db()->update('command_deliveries', ['status' => 'done'], ['id' => $fresh])->run();
        // Never updated: the age is the creation time, and a live row stays whatever its age.
        $untouched = [];
        foreach (['done', 'pending'] as $status) {
            $untouched[$status] = $queue->enqueueCommand($server->id, 'say untouched ' . $status, 'phpunit')->id;
            db()->update(
                'command_deliveries',
                ['status' => $status, 'updated_at' => null, 'created_at' => $old],
                ['id' => $untouched[$status]],
            )->run();
        }

        app(RetentionCleanupService::class)->run();

        $left = array_map(
            'intval',
            db()
                ->select('id')
                ->from('command_deliveries')
                ->where('server_id', $server->id)
                ->orderBy('id')
                ->fetchAll(\PDO::FETCH_COLUMN),
        );
        self::assertSame([$ids['pending'], $ids['claimed'], $fresh, $untouched['pending']], $left);
    }

    public function test_sync_interval_follows_queue_players_and_hot(): void
    {
        $server = $this->server();
        $sync = app(LinkSyncService::class);
        $player = ['identity' => ['type' => 'minecraft', 'value' => self::UUID], 'name' => 'Notch'];

        self::assertSame(30, $sync->sync($server, ['players' => []])['next_sync']);
        self::assertSame(10, $sync->sync($server, ['players' => [$player]])['next_sync']);

        LinkLiveState::hot($server->id, 1, 120);
        self::assertSame(2, LinkLiveState::hotInterval($server->id), 'the floor is hot_min_interval');
        self::assertSame(2, $sync->sync($server, ['players' => []])['next_sync']);

        LinkLiveState::hot($server->id, 3, 120);
        self::assertSame(3, $sync->sync($server, ['players' => [$player]])['next_sync']);

        LinkLiveState::hot($server->id, 20, 120);
        self::assertSame(
            10,
            $sync->sync($server, ['players' => [$player]])['next_sync'],
            'hot never slows a server down',
        );

        cache()->delete(\Flute\Core\Cache\CacheKeys::linkServer($server->id) . '.hot');
        self::assertNull(LinkLiveState::hotInterval($server->id));

        app(CommandDeliveryQueue::class)->enqueueCommand(
            $server->id,
            'say later',
            'phpunit',
            notBefore: new DateTimeImmutable('+1 hour'),
        );
        self::assertSame(5, $sync->sync($server, ['players' => []])['next_sync']);
    }

    public function test_groups_and_teams_read_what_the_plugin_sends(): void
    {
        $server = $this->server();
        $sync = app(LinkSyncService::class);

        self::assertNull(LinkLiveState::groups($server->id), 'a silent server');
        self::assertSame([], LinkLiveState::teams($server->id));

        $other = 'aaaaaaaa-0000-4000-8000-000000000001';
        $sync->sync($server, [
            'platform' => ['capabilities' => ['actions' => ['group.add']]],
            'players' => [
                ['identity' => ['type' => 'minecraft', 'value' => self::UUID], 'name' => 'A'],
                ['identity' => ['type' => 'minecraft', 'value' => $other], 'name' => 'B', 'stats' => 'junk'],
            ],
        ]);
        self::assertNull(LinkLiveState::groups($server->id), 'an old plugin reports no list');
        self::assertSame([], LinkLiveState::teams($server->id));
        self::assertNull(
            LinkLiveState::get($server->id)['players'][0]['groups'],
            'groups a plugin does not report are unknown, not none',
        );

        $groups = array_map(static fn(int $i): string => 'vip:' . $i, range(1, 250));
        $sync->sync($server, [
            'platform' => [
                'capabilities' => [
                    'actions' => ['group.add'],
                    'groups' => [...$groups, 'vip:1', 7, str_repeat('g', 65)],
                ],
            ],
            'players' => [
                [
                    'identity' => ['type' => 'minecraft', 'value' => self::UUID],
                    'name' => 'A',
                    'stats' => ['team' => 'ct', 'kills' => 3, 'deaths' => -1, 'junk' => 1],
                    'groups' => ['vip:1', 7],
                ],
                [
                    'identity' => ['type' => 'minecraft', 'value' => $other],
                    'name' => 'B',
                    'stats' => ['team' => 't'],
                    'groups' => [],
                ],
            ],
        ]);
        self::assertSame([['vip:1'], []], array_column(LinkLiveState::get($server->id)['players'], 'groups'));

        $stored = LinkLiveState::groups($server->id);
        self::assertCount(200, $stored);
        self::assertSame(array_slice($groups, 0, 200), $stored);
        self::assertSame(['kills' => 3, 'team' => 'ct'], LinkLiveState::get($server->id)['players'][0]['stats']);

        $teams = LinkLiveState::teams($server->id);
        self::assertSame(['ct', 't'], array_keys($teams));
        self::assertSame(str_replace('-', '', self::UUID), str_replace('-', '', $teams['ct'][0]->value));
        self::assertSame('minecraft', $teams['t'][0]->type);

        $sync->sync($server, ['platform' => ['capabilities' => ['groups' => []]], 'players' => []]);
        self::assertSame([], LinkLiveState::groups($server->id), 'the plugin says there are none');

        // The list is a hint: a group outside it is still queued.
        LinkLiveState::put($server->id, [
            'interval' => 30,
            'platform' => ['actions' => ['group.add'], 'groups' => ['vip:1']],
            'players' => [],
        ]);
        app(GameActions::class)->send(
            $server,
            GameAction::GroupAdd,
            ['group' => 'vip:new'],
            'phpunit',
            new IdentityRef('minecraft', self::UUID),
        );
        self::assertSame(1, $this->queued($server));
    }

    public function test_identity_for_picks_the_users_identity_of_the_servers_game(): void
    {
        $server = $this->server();
        $actions = app(GameActions::class);
        $players = app(PlayerService::class);

        $user = new User();
        $user->name = 'PHPUnit Delivery User';
        $user->email = 'phpunit_delivery_' . bin2hex(random_bytes(3)) . '@example.test';
        $user->verified = true;
        $user->save();
        $uuid = 'bbbbbbbb-0000-4000-8000-' . bin2hex(random_bytes(6));

        try {
            self::assertNull($actions->identityFor($user, $server), 'no game account linked');

            $player = $players->findOrCreate(new IdentityRef('user', (string) $user->id));
            self::assertNotNull($player);
            $players->attach($player, new IdentityRef('minecraft', $uuid));
            $this->app->get(DatabaseConnection::class)->getOrm()->getHeap()->clean();

            $ref = $actions->identityFor(User::findByPK($user->id), $server);
            self::assertSame('minecraft', $ref?->type);
            self::assertSame(str_replace('-', '', $uuid), str_replace('-', '', (string) $ref?->value));
            // A second account of the same game on the player: every one is given, the first stays the one.
            $second = 'cccccccc-0000-4000-8000-' . bin2hex(random_bytes(6));
            self::assertNotNull($players->attach(
                $players->resolvePlayer(new IdentityRef('user', (string) $user->id)),
                new IdentityRef('minecraft', $second),
            ));
            $this->app->get(DatabaseConnection::class)->getOrm()->getHeap()->clean();
            $all = $actions->identitiesFor(User::findByPK($user->id), $server);
            self::assertCount(2, $all);
            self::assertSame($ref?->value, $all[0]->value);

            $delivery = $actions->send(
                $server,
                GameAction::GroupAdd,
                ['group' => 'vip'],
                'rewards',
                $ref,
                'grant:9:add',
            );
            self::assertSame($player->id, $delivery->player_id, 'the delivery knows the player');

            $steam = '7656119900' . random_int(1000000, 9999999);
            $players->attach(
                $players->resolvePlayer(new IdentityRef('user', (string) $user->id)),
                new IdentityRef('steam', $steam),
            );
            $this->app->get(DatabaseConnection::class)->getOrm()->getHeap()->clean();
            self::assertSame(
                $steam,
                $actions->identityFor(User::findByPK($user->id), $this->server(false, '240'))?->value,
                'a Steam game without an adapter or a plugin',
            );
            self::assertNull($actions->identityFor(User::findByPK($user->id), $this->server(false, 'samp')));
        } finally {
            if (isset($player)) {
                db()->delete('player_identities', ['player_id' => $player->id])->run();
                db()->delete('players', ['id' => $player->id])->run();
            }
            db()->delete('users', ['id' => $user->id])->run();
        }
    }

    public function test_delivery_status_describes_a_delivery_for_a_module_card(): void
    {
        $server = $this->server();
        $delivery = app(CommandDeliveryQueue::class)->enqueueCommand($server->id, 'say hi', 'rewards');

        self::assertSame('pending', DeliveryStatus::describe($delivery)['status']);
        self::assertSame('none', DeliveryStatus::describe(null)['status']);

        $delivery->status = CommandDelivery::STATUS_FAILED;
        $delivery->last_error = 'unsupported_action';
        $failed = DeliveryStatus::describe($delivery);
        self::assertSame(DeliveryStatus::reasonLabel('unsupported_action'), $failed['reason']);
        self::assertSame('failed', $failed['status']);
        self::assertSame('danger', $failed['tone']);
        self::assertStringContainsString('/admin/servers/deliveries?', $failed['url']);
        self::assertStringContainsString('source=rewards', $failed['url']);

        foreach ([
            'unsupported_action',
            'expired',
            'invalid_args',
            'no_link',
            'player_offline',
            'cancelled',
        ] as $reason) {
            self::assertStringNotContainsString('gamelink.', DeliveryStatus::reasonLabel($reason), $reason);
        }
        self::assertSame('plugin said no', DeliveryStatus::reasonLabel('plugin said no'));
        self::assertSame('', DeliveryStatus::reasonLabel(null));
    }

    private function server(bool $token = true, string $mod = 'minecraft'): Server
    {
        if (!isset($this->booted)) {
            $this->app = $this->bootApp();
            $this->app->get(DatabaseConnection::class)->getOrm();
            $this->booted = true;
        }

        $server = new Server();
        $server->name = 'PHPUnit Delivery ' . bin2hex(random_bytes(3));
        $server->ip = '127.0.0.1';
        $server->port = 25565;
        $server->mod = $mod;
        $server->saveOrFail();
        $this->servers[] = $server->id;

        if ($token) {
            app(ServerConnectTokenService::class)->reset($server);
        }
        cache()->delete(\Flute\Core\Cache\CacheKeys::linkServer($server->id));

        return $server;
    }

    private bool $booted;

    private \Flute\Core\App $app;

    private function queued(Server $server): int
    {
        return db()->select()->from('command_deliveries')->where('server_id', $server->id)->count();
    }

    private function refused(string $reason, callable $send): void
    {
        try {
            $send();
            self::fail("expected a '{$reason}' refusal");
        } catch (GameActionUnavailable $e) {
            self::assertSame($reason, $e->reason);
        }
    }
}
