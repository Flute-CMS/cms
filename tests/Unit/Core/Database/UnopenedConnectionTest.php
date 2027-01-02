<?php

declare(strict_types = 1);

namespace Flute\Core\Database\Concerns {
    if (!function_exists(__NAMESPACE__ . '\logs')) {
        function logs(mixed ...$args): mixed
        {
            return function_exists('logs') ? \logs(...$args) : new \Psr\Log\NullLogger();
        }
    }

    if (!function_exists(__NAMESPACE__ . '\config')) {
        function config(mixed ...$args): mixed
        {
            return function_exists('config') ? \config(...$args) : null;
        }
    }
}

namespace Flute\Tests\Unit\Core\Database {
    use Cycle\Database\Config\DatabaseConfig;
    use Cycle\Database\DatabaseManager as CycleDatabaseManager;
    use Flute\Core\Database\DatabaseConnection;
    use Flute\Core\Database\DatabaseManager;
    use Flute\Tests\Support\FluteTestCase;

    final class UnopenedConnectionTest extends FluteTestCase
    {
        public function test_the_connection_opens_on_the_first_ask_before_any_orm(): void
        {
            $dbal = new CycleDatabaseManager(new DatabaseConfig(['databases' => [], 'connections' => []]));
            $manager = $this->createStub(DatabaseManager::class);
            $manager->method('getDbal')->willReturn($dbal);

            $connection = new class($manager) extends DatabaseConnection {
                public function __construct(DatabaseManager $databaseManager)
                {
                    $this->databaseManager = $databaseManager;
                }
            };

            self::assertSame($dbal, $connection->getDbal());
        }
    }
}
