<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Database\DatabaseConnection as Orm;
use Flute\Core\Database\Entities\CommandDelivery;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Players\Values\IdentityRef;
use Flute\Core\Servers\Exceptions\GameActionUnavailable;
use Flute\Core\Servers\GameAction;
use Flute\Core\Servers\GameActions;
use Flute\Core\Servers\ServerConnectTokenService;
use Flute\Core\Servers\Values\ActionSupport;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Tests\Integration\Core\Fixtures\FakeGroupCarrier;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class GroupCarrierDeliveryTest extends IntegrationTestCase
{
    private const STEAM = '76561198000000003';

    /** @var list<int> */
    private array $servers = [];

    protected function tearDown(): void
    {
        foreach ($this->servers as $id) {
            db()->delete('command_deliveries', ['server_id' => $id])->run();
            db()->delete('servers', ['id' => $id])->run();
        }

        parent::tearDown();
    }

    public function test_a_carried_server_takes_groups_at_once_with_their_term_and_once_per_key(): void
    {
        $server = $this->server(carried: true);
        app(ServerConnectTokenService::class)->reset($server);
        $actions = app(GameActions::class);
        $player = new IdentityRef('steam', self::STEAM);

        self::assertSame(ActionSupport::Yes, $actions->supports($server, GameAction::GroupAdd));
        $until = '2031-01-02T03:04:05+00:00';
        $add = $actions->send(
            $server,
            GameAction::GroupAdd,
            [
                'group' => 'vip',
                'expires_at' => $until,
            ],
            'phpunit',
            $player,
            'g:1:add',
        );
        $again = $actions->send($server, GameAction::GroupAdd, ['group' => 'vip'], 'phpunit', $player, 'g:1:add');
        $remove = $actions->send($server, GameAction::GroupRemove, ['group' => 'vip'], 'phpunit', $player, 'g:1:rm');

        self::assertSame(CommandDelivery::STATUS_DONE, $add->status, 'run here, not queued for the plugin');
        self::assertSame($add->id, $again->id);
        self::assertSame(CommandDelivery::STATUS_DONE, $remove->status);
        self::assertSame(
            [
                ['add', $server->id, self::STEAM, 'vip', $until],
                ['remove', $server->id, self::STEAM, 'vip', null],
            ],
            FakeGroupCarrier::$calls,
        );
        self::assertSame(
            CommandDelivery::STATUS_PENDING,
            $actions->send($server, GameAction::Raw, ['command' => 'status'], 'phpunit')->status,
            'other actions still go to the plugin',
        );
    }

    public function test_a_group_the_carrier_leaves_goes_to_the_plugin_of_the_same_server(): void
    {
        $server = $this->server(carried: true);
        app(ServerConnectTokenService::class)->reset($server);
        FakeGroupCarrier::$left = ['admin'];
        $actions = app(GameActions::class);
        $player = new IdentityRef('steam', self::STEAM);

        $own = $actions->send($server, GameAction::GroupAdd, ['group' => 'vip'], 'phpunit', $player);
        $left = $actions->send($server, GameAction::GroupAdd, ['group' => 'admin'], 'phpunit', $player);

        self::assertSame(CommandDelivery::STATUS_DONE, $own->status);
        self::assertSame(CommandDelivery::STATUS_PENDING, $left->status, 'queued for the plugin');
        self::assertSame([['add', $server->id, self::STEAM, 'vip', null]], FakeGroupCarrier::$calls);
    }

    public function test_a_server_the_carrier_does_not_take_is_untouched_and_a_refusal_fails_the_row(): void
    {
        $bare = $this->server(carried: false);
        $actions = app(GameActions::class);
        $player = new IdentityRef('steam', self::STEAM);

        self::assertSame(ActionSupport::No, $actions->supports($bare, GameAction::GroupAdd));
        try {
            $actions->send($bare, GameAction::GroupAdd, ['group' => 'vip'], 'phpunit', $player);
            self::fail('expected no_link');
        } catch (GameActionUnavailable $e) {
            self::assertSame(GameActionUnavailable::NO_LINK, $e->reason);
        }

        $server = $this->server(carried: true);
        FakeGroupCarrier::$fail = 'RCON did not answer';
        $failed = $actions->send($server, GameAction::GroupAdd, ['group' => 'vip'], 'phpunit', $player);
        self::assertSame(CommandDelivery::STATUS_FAILED, $failed->status);
        self::assertSame('RCON did not answer', $failed->last_error);
        self::assertSame([], FakeGroupCarrier::$calls);
    }

    private function server(bool $carried): Server
    {
        if ($this->servers === []) {
            $this->bootApp()->get(Orm::class)->getOrm();
            app(SurfaceRegistry::class)->add(SurfaceKeys::GROUP_CARRIER, FakeGroupCarrier::class);
        }

        $server = new Server();
        $server->name = 'PHPUnit Carrier ' . bin2hex(random_bytes(3));
        $server->ip = '127.0.0.1';
        $server->port = 27015;
        $server->mod = 'phpunit-no-adapter';
        $server->saveOrFail();
        $this->servers[] = $server->id;
        if ($carried) {
            FakeGroupCarrier::$servers[] = $server->id;
        }

        return $server;
    }
}
