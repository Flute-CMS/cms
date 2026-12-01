<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Database\DatabaseConnection as Orm;
use Flute\Core\Database\Entities\CommandDelivery;
use Flute\Core\Database\Entities\DatabaseConnection;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Players\Values\IdentityRef;
use Flute\Core\Servers\Exceptions\GameActionUnavailable;
use Flute\Core\Servers\GameAction;
use Flute\Core\Servers\GameActions;
use Flute\Core\Servers\ServerConnectTokenService;
use Flute\Core\Servers\Values\ActionSupport;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Tests\Integration\Core\Fixtures\FakePluginEconomy;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PluginEconomyDeliveryTest extends IntegrationTestCase
{
    private const STEAM = '76561198000000002';

    /** @var list<int> */
    private array $servers = [];

    private \Flute\Core\App $app;

    protected function tearDown(): void
    {
        foreach ($this->servers as $id) {
            db()->delete('command_deliveries', ['server_id' => $id])->run();
            db()->delete('database_connections', ['server_id' => $id])->run();
            db()->delete('servers', ['id' => $id])->run();
        }

        parent::tearDown();
    }

    public function test_money_is_moved_in_the_plugin_database_once_per_key(): void
    {
        $server = $this->server(withEconomy: true);
        $actions = app(GameActions::class);
        $player = new IdentityRef('steam', self::STEAM);

        self::assertSame(ActionSupport::Yes, $actions->supports($server, GameAction::EconomyDeposit));
        self::assertSame([$server], $actions->capableServers([$server], GameAction::EconomyWithdraw));

        $in = $actions->send($server, GameAction::EconomyDeposit, ['amount' => 500], 'phpunit', $player, 'g:1');
        $out = $actions->send(
            $server,
            GameAction::EconomyWithdraw,
            ['amount' => '200', 'currency' => 'gold'],
            'phpunit',
            $player,
            'g:1:remove',
        );
        $again = $actions->send($server, GameAction::EconomyDeposit, ['amount' => 500], 'phpunit', $player, 'g:1');

        self::assertSame(CommandDelivery::STATUS_DONE, $in->status);
        self::assertSame(CommandDelivery::STATUS_DONE, $out->status);
        self::assertSame($in->id, $again->id, 'a repeated key answers the row it made');
        self::assertSame(
            [['deposit', $server->id, self::STEAM, 500, null], ['withdraw', $server->id, self::STEAM, 200, 'gold']],
            FakePluginEconomy::$calls,
        );
    }

    public function test_a_linked_server_moves_money_in_the_database_too(): void
    {
        $server = $this->server(withEconomy: true);
        app(ServerConnectTokenService::class)->reset($server);
        cache()->delete(\Flute\Core\Cache\CacheKeys::linkServer($server->id));
        $actions = app(GameActions::class);

        self::assertSame(ActionSupport::Yes, $actions->supports($server, GameAction::EconomyDeposit));
        $delivery = $actions->send(
            $server,
            GameAction::EconomyDeposit,
            ['amount' => 10],
            'phpunit',
            new IdentityRef('steam', self::STEAM),
        );

        self::assertSame(CommandDelivery::STATUS_DONE, $delivery->status, 'not queued for the plugin');
        self::assertSame(1, $delivery->max_attempts);
        self::assertCount(1, FakePluginEconomy::$calls);

        $raw = $actions->send($server, GameAction::Raw, ['command' => 'status'], 'phpunit');
        self::assertSame(CommandDelivery::STATUS_PENDING, $raw->status);
    }

    public function test_a_server_without_the_database_is_not_offered_and_a_bad_write_fails_the_row(): void
    {
        $bare = $this->server(withEconomy: false);
        $actions = app(GameActions::class);
        $player = new IdentityRef('steam', self::STEAM);

        self::assertSame(ActionSupport::No, $actions->supports($bare, GameAction::EconomyDeposit));
        try {
            $actions->send($bare, GameAction::EconomyDeposit, ['amount' => 5], 'phpunit', $player);
            self::fail('expected no_link');
        } catch (GameActionUnavailable $e) {
            self::assertSame(GameActionUnavailable::NO_LINK, $e->reason);
        }

        $server = $this->server(withEconomy: true);
        $zero = $actions->send($server, GameAction::EconomyDeposit, ['amount' => 0], 'phpunit', $player);
        self::assertSame(CommandDelivery::STATUS_FAILED, $zero->status);
        self::assertSame(GameActionUnavailable::INVALID_ARGS, $zero->last_error);

        FakePluginEconomy::$fail = 'table is gone';
        $broken = $actions->send($server, GameAction::EconomyDeposit, ['amount' => 5], 'phpunit', $player);
        self::assertSame(CommandDelivery::STATUS_FAILED, $broken->status);
        self::assertSame('table is gone', $broken->last_error);
        self::assertSame([], FakePluginEconomy::$calls);
    }

    private function server(bool $withEconomy): Server
    {
        if (!isset($this->app)) {
            $this->app = $this->bootApp();
            $this->app->get(Orm::class)->getOrm();
            app(SurfaceRegistry::class)->add(SurfaceKeys::PLUGIN_ECONOMY, FakePluginEconomy::class);
        }

        $server = new Server();
        $server->name = 'PHPUnit Economy ' . bin2hex(random_bytes(3));
        $server->ip = '127.0.0.1';
        $server->port = 27015;
        $server->mod = 'phpunit-no-adapter';
        $server->saveOrFail();
        $this->servers[] = $server->id;

        if ($withEconomy) {
            // The site's own database stands in for the plugin's: the fake never reads it.
            $connection = new DatabaseConnection();
            $connection->integration = FakePluginEconomy::INTEGRATION;
            $connection->dbname = (string) db()->query('SELECT DATABASE()')->fetchColumn();
            $connection->server = $server;
            $connection->additional = [
                'driver' => 'mysql',
                'host' => (string) getenv('DB_HOST'),
                'port' => (int) getenv('DB_PORT'),
                'user' => (string) getenv('DB_USERNAME'),
                'password' => (string) getenv('DB_PASSWORD'),
            ];
            $connection->saveOrFail();
            $server = Server::findByPK($server->id);
        }

        return $server;
    }
}
