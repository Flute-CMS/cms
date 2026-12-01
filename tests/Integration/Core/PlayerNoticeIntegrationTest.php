<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Api\GameLink\LinkLiveState;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\Player;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Players\PlayerService;
use Flute\Core\Players\Values\IdentityRef;
use Flute\Core\Servers\PlayerNotice;
use Flute\Core\Servers\ServerConnectTokenService;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PlayerNoticeIntegrationTest extends IntegrationTestCase
{
    private ?Server $server = null;

    private ?Player $player = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();

        $server = new Server();
        $server->name = 'PHPUnit Notice ' . bin2hex(random_bytes(3));
        $server->ip = '127.0.0.1';
        $server->port = 25565;
        $server->mod = 'minecraft';
        $server->saveOrFail();
        app(ServerConnectTokenService::class)->reset($server);
        cache()->delete(\Flute\Core\Cache\CacheKeys::linkServer($server->id));
        $this->server = $server;
        $this->player = app(PlayerService::class)->findOrCreate(
            new IdentityRef('minecraft', 'dddddddd-0000-4000-8000-' . bin2hex(random_bytes(6))),
        );
    }

    protected function tearDown(): void
    {
        if ($this->server !== null) {
            db()->delete('command_deliveries', ['server_id' => $this->server->id])->run();
            db()->delete('servers', ['id' => $this->server->id])->run();
        }
        if ($this->player !== null) {
            db()->delete('player_identities', ['player_id' => $this->player->id])->run();
            db()->delete('players', ['id' => $this->player->id])->run();
        }

        parent::tearDown();
    }

    public function test_a_silent_plugin_gets_a_chat_line_and_the_menu_refresh(): void
    {
        $sent = app(PlayerNotice::class)->tell(
            $this->server,
            $this->player,
            'Check',
            'Join the call',
            'phpunit',
            'n:1',
            refreshMenu: true,
        );

        self::assertSame(['message.player', 'menu.refresh'], array_map(static fn($d) => $d->command, $sent));
        self::assertSame(['args' => ['text' => 'Check: Join the call']], $sent[0]->payload);
        self::assertSame($this->player->id, $sent[0]->player_id);
        self::assertCount(2, app(PlayerNotice::class)->tell(
            $this->server,
            $this->player,
            'Check',
            'Join the call',
            'phpunit',
            'n:1',
            refreshMenu: true,
        ));
        self::assertSame(2, $this->queued(), 'one notice per key');
    }

    public function test_a_plugin_that_draws_titles_and_notifications_gets_those_instead_of_chat(): void
    {
        LinkLiveState::put($this->server->id, [
            'interval' => 30,
            'platform' => ['actions' => ['message.title', 'notify.player', 'message.player']],
            'players' => [],
        ]);

        $sent = app(PlayerNotice::class)->tell($this->server, $this->player, 'Check', 'Join', 'phpunit');

        self::assertSame(['message.title', 'notify.player'], array_map(static fn($d) => $d->command, $sent));
    }

    public function test_a_plugin_that_draws_nothing_and_a_player_without_an_id_there_get_nothing(): void
    {
        $other = new Server();
        $other->name = 'PHPUnit Notice CS ' . bin2hex(random_bytes(3));
        $other->ip = '127.0.0.1';
        $other->port = 27015;
        $other->mod = 'cs2';
        $other->saveOrFail();
        app(ServerConnectTokenService::class)->reset($other);

        try {
            self::assertNull(app(PlayerNotice::class)->identity($this->player, $other));
            self::assertSame([], app(PlayerNotice::class)->tell($other, $this->player, 'Check', 'Join', 'phpunit'));
        } finally {
            db()->delete('servers', ['id' => $other->id])->run();
        }

        LinkLiveState::put($this->server->id, [
            'interval' => 30,
            'platform' => ['actions' => ['group.add']],
            'players' => [],
        ]);
        self::assertSame([], app(PlayerNotice::class)->tell($this->server, $this->player, 'Check', 'Join', 'phpunit'));
        self::assertSame(0, $this->queued());
    }

    private function queued(): int
    {
        return db()->select()->from('command_deliveries')->where('server_id', $this->server->id)->count();
    }
}
