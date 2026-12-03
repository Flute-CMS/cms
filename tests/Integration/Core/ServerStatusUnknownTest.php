<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Bots\Commands\OnlineCommand;
use Flute\Core\Bots\Values\BotRequest;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Modules\Sections\Support\ServerLine;
use Flute\Core\Modules\Studio\Components\Data\ServersSource;
use Flute\Core\Resilience\Locks;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** A cold server another request is asking right now has no status yet: no consumer reports it down. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ServerStatusUnknownTest extends IntegrationTestCase
{
    protected static function ownedTables(): array
    {
        return ['servers'];
    }

    public function test_a_server_being_asked_elsewhere_is_unknown_not_down(): void
    {
        $this->bootApp('/');
        $this->setAside('servers', ['enabled' => true], 'enabled', false);

        $server = new Server();
        $server->name = 'unknown-status';
        $server->ip = '127.0.0.1';
        $server->port = 27999;
        $server->mod = '730';
        $server->enabled = true;
        $server->createdAt = new \DateTimeImmutable();
        $server->save();

        $key = 'server_query.v1.' . $server->id . '.' . md5('127.0.0.1:27999:730') . '.asking';
        $held = Locks::acquire($key, 30);
        self::assertNotNull($held);

        try {
            $rows = ServersSource::live('', 12, [$server->id]);
            self::assertSame('1', $rows[0]['checking']);
            self::assertSame('', $rows[0]['online']);

            self::assertNull(ServerLine::load($server->id), 'no line rather than an offline one');

            $reply = ( new OnlineCommand() )->handle(new BotRequest(BotRequest::TELEGRAM, null, '1'));
            $text = implode("\n", $reply->text) . "\n" . (string) $reply->footer;
            self::assertStringContainsString('unknown-status', $text);
            self::assertStringContainsString(
                __('bots.online.checking', [':count' => 1, ':names' => 'unknown-status']),
                $text,
            );
            self::assertStringNotContainsString(__('bots.online.all_offline'), $text);
            self::assertStringNotContainsString(
                __('bots.online.offline', [':count' => 1, ':names' => 'unknown-status']),
                $text,
            );
        } finally {
            $held->release();
        }
    }
}
