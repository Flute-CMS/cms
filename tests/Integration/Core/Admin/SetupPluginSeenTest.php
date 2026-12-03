<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Admin;

use Flute\Admin\UI\Home\Setup\SetupChecklist;
use Flute\Core\Api\GameLink\LinkSyncService;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Servers\ServerConnectTokenService;
use Flute\Tests\Support\IntegrationTestCase;
use Flute\Tests\Support\PresenceRows;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class SetupPluginSeenTest extends IntegrationTestCase
{
    public function test_the_link_step_waits_for_the_first_sync_not_for_the_token(): void
    {
        $this->bootApp('/');
        $db = db();
        $db->begin();
        $server = null;

        try {
            // The copied database may hold linked servers of its own; within this transaction none has spoken yet.
            $db->update('servers', ['last_seen_at' => null])->run();

            $server = new Server();
            $server->name = 'PHPUnit Setup ' . bin2hex(random_bytes(3));
            $server->ip = '127.0.0.1';
            $server->port = 27015;
            $server->mod = '730';
            $server->saveOrFail();
            app(ServerConnectTokenService::class)->reset($server);

            self::assertFalse(SetupChecklist::pluginSeen(), 'a token was issued, the plugin never called');

            app(LinkSyncService::class)->sync($server, ['platform' => ['game' => 'cs2']]);

            self::assertTrue(SetupChecklist::pluginSeen());
        } finally {
            if ($server !== null) {
                PresenceRows::purge($server->id);
            }
            $db->rollback();
        }
    }
}
