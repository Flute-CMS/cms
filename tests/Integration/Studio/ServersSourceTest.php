<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Studio;

use Flute\Core\Database\Entities\Server;
use Flute\Core\Modules\Studio\Components\Data\ServersSource;
use Flute\Core\ServerQuery\ServerQueryService;
use Flute\Tests\Support\IntegrationTestCase;
use Flute\Tests\Unit\Core\ServerQuery\RecordingServerQueryDriver;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ServersSourceTest extends IntegrationTestCase
{
    protected static function ownedTables(): array
    {
        return ['servers'];
    }

    public function test_ids_pick_enabled_servers_in_the_given_order(): void
    {
        $app = $this->bootApp('/');
        RecordingServerQueryDriver::reset();
        $queries = new ServerQueryService();
        $queries->registerDriver('custom', RecordingServerQueryDriver::class);
        $app->bind(ServerQueryService::class, $queries);
        $a = self::server('e2e-a', true);
        $b = self::server('e2e-b', true);
        $off = self::server('e2e-off', false);

        $rows = ServersSource::live('', 12, [$b, $off, $a, 999999]);

        self::assertSame([$b, $a], array_column($rows, 'id'));
        self::assertSame(['e2e-b', 'e2e-a'], array_column($rows, 'title'));
        self::assertSame(['1', '1'], array_column($rows, 'online'));
        self::assertSame([12, 12], array_column($rows, 'players'));
        self::assertSame([$b], array_column(ServersSource::live('', 1, [$b, $a]), 'id'));
        self::assertSame(2, RecordingServerQueryDriver::$queryCalls);
    }

    private static function server(string $name, bool $enabled): int
    {
        $s = new Server();
        $s->name = $name;
        $s->ip = '127.0.0.1';
        $s->port = 27015;
        $s->mod = 'custom';
        $s->enabled = $enabled;
        $s->createdAt = new \DateTimeImmutable();
        $s->save();

        return $s->id;
    }
}
