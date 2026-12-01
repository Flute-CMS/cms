<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Cycle\Database\Injection\Parameter;
use DateTimeImmutable;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\CommandDelivery;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Players\Values\IdentityRef;
use Flute\Core\Servers\CommandDeliveryQueue;
use Flute\Core\Servers\Events\CommandDeliveryFinished;
use Flute\Core\Servers\Exceptions\GameActionUnavailable;
use Flute\Core\Servers\GameAction;
use Flute\Core\Servers\GameActions;
use Flute\Core\Servers\ServerConnectTokenService;
use Flute\Core\Servers\Values\ActionSupport;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Tests\Integration\Core\Fixtures\DirectDeliveryFakeAdapter;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Without the plugin: what the game adapter can do runs at once; everything else is refused with no row.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class DirectDeliveryIntegrationTest extends IntegrationTestCase
{
    private const STEAM = '76561198000000001';

    /** @var list<int> */
    private array $servers = [];

    /** @var list<array{int, string, string, ?string}> */
    private array $finished = [];

    protected function tearDown(): void
    {
        foreach ($this->servers as $id) {
            db()->delete('command_deliveries', ['server_id' => $id])->run();
            db()->delete('servers', ['id' => $id])->run();
        }

        parent::tearDown();
    }

    public function test_the_adapter_runs_the_action_and_the_row_ends_done(): void
    {
        $server = $this->server();
        $actions = app(GameActions::class);
        $player = new IdentityRef('steam', self::STEAM);

        self::assertSame(ActionSupport::Yes, $actions->supports($server, GameAction::Raw));
        self::assertSame([$server], $actions->capableServers([$server], GameAction::Kick));

        $raw = $actions->send(
            $server,
            GameAction::Raw,
            ['command' => 'sm_reload "{steamid}"; {command_id}'],
            'phpunit',
            $player,
            'reload:1',
        );
        $kick = $actions->send($server, GameAction::Kick, ['reason' => 'afk'], 'phpunit', $player);

        self::assertSame(CommandDelivery::STATUS_DONE, $raw->status);
        self::assertNotNull($raw->executedAt);
        self::assertSame(
            [['execute', 'sm_reload "' . self::STEAM . '"; ' . $raw->id], ['kick', self::STEAM, 'afk']],
            DirectDeliveryFakeAdapter::$calls,
            'placeholders are substituted as for a plugin',
        );
        self::assertSame(
            [[$raw->id, 'raw', 'done', null], [$kick->id, 'player.kick', 'done', null]],
            $this->finished,
            'one result event per row, after the status is stored',
        );
        self::assertSame('done', app(CommandDeliveryQueue::class)->status($raw->id));

        // The same dedupe key answers the finished row; the server is not touched again.
        $again = $actions->send($server, GameAction::Raw, ['command' => 'sm_reload'], 'phpunit', $player, 'reload:1');
        self::assertSame($raw->id, $again->id);
        self::assertCount(2, DirectDeliveryFakeAdapter::$calls);
        self::assertCount(2, $this->finished);
    }

    public function test_a_failing_adapter_ends_the_row_failed_with_its_reason(): void
    {
        $server = $this->server();
        DirectDeliveryFakeAdapter::$fail = 'RCON authentication failed';

        $delivery = app(GameActions::class)->send(
            $server,
            GameAction::Raw,
            ['command' => 'status'],
            'phpunit',
            dedupeKey: 'status:1',
        );

        self::assertSame(CommandDelivery::STATUS_FAILED, $delivery->status);
        self::assertSame('RCON authentication failed', $delivery->last_error);
        self::assertNull($delivery->executedAt);
        self::assertSame([[$delivery->id, 'raw', 'failed', 'RCON authentication failed']], $this->finished);

        $row = db()->select()->from('command_deliveries')->where('id', $delivery->id)->run()->fetch();
        self::assertSame('failed', $row['status']);
        self::assertSame(1, (int) $row['attempts']);
        self::assertSame(1, (int) $row['max_attempts']);
        self::assertNull($row['claimed_at']);
    }

    public function test_what_the_adapter_cannot_do_is_refused_and_leaves_no_row(): void
    {
        $server = $this->server();
        $actions = app(GameActions::class);
        $player = new IdentityRef('steam', self::STEAM);

        // No direct form: only the plugin mutes, messages and bans. Groups: this adapter does not grant them.
        foreach ([
            [GameAction::CommsMute, ['reason' => 'x', 'duration' => 60]],
            [GameAction::MessagePlayer, ['text' => 'hi']],
            [GameAction::BanApply, ['reason' => 'x', 'duration' => 0]],
            [GameAction::GroupAdd, ['group' => 'vip']],
        ] as [$action, $args]) {
            self::assertSame(ActionSupport::No, $actions->supports($server, $action));
            $this->refused(static fn() => $actions->send($server, $action, $args, 'phpunit', $player));
        }

        // A delay is the plugin's job: nobody would come back for the row.
        $this->refused(static fn() => $actions->send(
            $server,
            GameAction::Raw,
            ['command' => 'status'],
            'phpunit',
            notBefore: new DateTimeImmutable('+10 minutes'),
        ));

        // No access right now (no RCON password, breaker open).
        DirectDeliveryFakeAdapter::$available = false;
        self::assertSame(ActionSupport::No, $actions->supports($server, GameAction::Raw));
        self::assertSame([], $actions->capableServers([$server], GameAction::Raw));
        $this->refused(static fn() => $actions->send($server, GameAction::Raw, ['command' => 'status'], 'phpunit'));

        // A game nobody wrote an adapter for.
        $unknown = $this->server('phpunit-unknown-game');
        $this->refused(static fn() => $actions->send($unknown, GameAction::Raw, ['command' => 'status'], 'phpunit'));

        self::assertSame([], DirectDeliveryFakeAdapter::$calls);
        self::assertSame([], $this->finished);
        self::assertSame(
            [],
            db()
                ->select('id')
                ->from('command_deliveries')
                ->where('server_id', 'in', new Parameter($this->servers))
                ->fetchAll(),
        );
    }

    public function test_a_linked_server_never_falls_back_past_its_plugin(): void
    {
        $server = $this->server();
        app(ServerConnectTokenService::class)->reset($server);
        cache()->delete(\Flute\Core\Cache\CacheKeys::linkServer($server->id));

        $delivery = app(GameActions::class)->send($server, GameAction::Raw, ['command' => 'status'], 'phpunit');

        self::assertSame(CommandDelivery::STATUS_PENDING, $delivery->status, 'queued for the plugin');
        self::assertSame(3, $delivery->max_attempts);
        self::assertSame([], DirectDeliveryFakeAdapter::$calls);
        self::assertSame([], $this->finished);
    }

    public function test_one_of_two_callers_runs_a_pending_row(): void
    {
        $server = $this->server();
        $queue = app(CommandDeliveryQueue::class);
        $row = $queue->enqueueCommand($server->id, 'status', 'phpunit', maxAttempts: 1);
        $runs = 0;

        $first = $queue->runNow($row->id, static function () use ($queue, $row, &$runs): void {
            $runs++;
            self::assertNull($queue->runNow($row->id, static fn() => self::fail('ran twice')), 'the row is taken');
        });

        self::assertSame(1, $runs);
        self::assertSame('done', $first['status'] ?? null);
        self::assertNull($queue->runNow($row->id, static fn() => self::fail('ran after it ended')));
        self::assertCount(1, $this->finished);
    }

    private function server(string $game = DirectDeliveryFakeAdapter::GAME): Server
    {
        if (!isset($this->app)) {
            $this->app = $this->bootApp();
            $this->app->get(DatabaseConnection::class)->getOrm();
            app(SurfaceRegistry::class)->add(SurfaceKeys::GAME_ADAPTER, DirectDeliveryFakeAdapter::class);
            events()->addListener(CommandDeliveryFinished::NAME, function (CommandDeliveryFinished $e): void {
                // The status is already stored when a listener hears about it.
                self::assertSame($e->status, app(CommandDeliveryQueue::class)->status($e->deliveryId));
                $this->finished[] = [$e->deliveryId, $e->action, $e->status, $e->reason];
            });
        }

        $server = new Server();
        $server->name = 'PHPUnit Direct ' . bin2hex(random_bytes(3));
        $server->ip = '127.0.0.1';
        $server->port = 27015;
        $server->mod = $game;
        $server->saveOrFail();
        $this->servers[] = $server->id;

        return $server;
    }

    private \Flute\Core\App $app;

    private function refused(callable $send): void
    {
        try {
            $send();
            self::fail('expected a no_link refusal');
        } catch (GameActionUnavailable $e) {
            self::assertSame(GameActionUnavailable::NO_LINK, $e->reason);
        }
    }
}
