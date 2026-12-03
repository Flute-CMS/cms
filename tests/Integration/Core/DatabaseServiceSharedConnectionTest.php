<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Database\Entities\DatabaseConnection;
use Flute\Core\Services\DatabaseService;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class DatabaseServiceSharedConnectionTest extends IntegrationTestCase
{
    protected static function ownedTables(): array
    {
        return ['database_connections'];
    }

    public function test_a_server_less_connection_is_found_and_listed(): void
    {
        $this->bootApp();

        $connection = new DatabaseConnection();
        $connection->integration = 'example_shared_probe';
        $connection->dbname = (string) config('database.default', 'default');
        $connection->saveOrFail();

        $service = new DatabaseService();

        self::assertSame(db($connection->dbname), $service->open('example_shared_probe'));
        self::assertSame(
            [$connection->id],
            array_map(
                static fn(DatabaseConnection $c): int => $c->id,
                $service->integration('example_shared_probe')['connections'],
            ),
        );
    }
}
