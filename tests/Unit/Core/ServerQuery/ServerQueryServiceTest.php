<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\ServerQuery;

use Flute\Core\Database\Entities\Server;
use Flute\Core\ServerQuery\QueryDriverInterface;
use Flute\Core\ServerQuery\QueryResult;
use Flute\Core\ServerQuery\ServerQueryService;
use Flute\Tests\Support\FluteTestCase;
use InvalidArgumentException;
use stdClass;

final class ServerQueryServiceTest extends FluteTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        RecordingServerQueryDriver::reset();
        FailingServerQueryDriver::reset();
    }

    public function test_register_driver_rejects_classes_that_do_not_implement_query_driver_interface(): void
    {
        $service = new ServerQueryService();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Server query driver must implement QueryDriverInterface.');

        $service->registerDriver('broken', stdClass::class);
    }

    public function test_registered_driver_is_used_with_raw_parameters_and_settings(): void
    {
        $service = new ServerQueryService();
        $service->registerDriver('custom', RecordingServerQueryDriver::class);

        $result = $service->queryRaw('127.0.0.1', 27015, 'custom', 5, [
            'query_port' => 27016,
            'rcon' => false,
        ]);

        self::assertTrue($service->hasDriver('custom'));
        self::assertContains('custom', $service->getSupportedMods());
        self::assertTrue($result->online);
        self::assertSame(12, $result->players);
        self::assertSame(32, $result->maxPlayers);
        self::assertSame('custom on 127.0.0.1:27015', $result->hostname);
        self::assertSame(
            [
                'ip' => '127.0.0.1',
                'port' => 27015,
                'timeout' => 5,
                'settings' => [
                    'query_port' => 27016,
                    'rcon' => false,
                ],
            ],
            RecordingServerQueryDriver::$lastQuery,
        );
    }

    public function test_driver_exception_returns_offline_result_for_raw_query(): void
    {
        $service = new ServerQueryService();
        $service->registerDriver('custom-fail', FailingServerQueryDriver::class);

        $result = $service->queryRaw('127.0.0.1', 27015, 'custom-fail');

        self::assertFalse($result->online);
        self::assertSame(1, FailingServerQueryDriver::$queryCalls);
    }

    public function test_invalid_raw_endpoint_returns_offline_without_calling_driver(): void
    {
        $service = new ServerQueryService();
        $service->registerDriver('custom', RecordingServerQueryDriver::class);

        foreach ([0, -1, 65536] as $port) {
            RecordingServerQueryDriver::reset();

            $result = $service->queryRaw('127.0.0.1', $port, 'custom');

            self::assertFalse($result->online);
            self::assertNull(RecordingServerQueryDriver::$lastQuery);
        }
    }

    public function test_batch_query_keeps_invalid_server_endpoint_offline_without_breaking_valid_servers(): void
    {
        $service = new ServerQueryService();
        $service->registerDriver('custom', RecordingServerQueryDriver::class);

        $results = $service->queryBatch([
            $this->server(20, 'custom', '127.0.0.1', 27015),
            $this->server(21, 'custom', '127.0.0.2', 0),
        ]);

        self::assertTrue($results[20]->online);
        self::assertFalse($results[21]->online);
    }

    public function test_batch_query_keeps_other_servers_when_one_custom_driver_throws(): void
    {
        $service = new ServerQueryService();
        $service->registerDriver('custom', RecordingServerQueryDriver::class);
        $service->registerDriver('custom-fail', FailingServerQueryDriver::class);

        $results = $service->queryBatch([
            $this->server(10, 'custom', '127.0.0.1', 27015),
            $this->server(11, 'custom-fail', '127.0.0.2', 27016),
        ]);

        self::assertTrue($results[10]->online);
        self::assertFalse($results[11]->online);
        self::assertSame(1, FailingServerQueryDriver::$queryCalls);
    }

    private function server(int $id, string $mod, string $ip, int $port): Server
    {
        $server = new Server();
        $server->id = $id;
        $server->mod = $mod;
        $server->ip = $ip;
        $server->port = $port;

        return $server;
    }
}

final class FailingServerQueryDriver implements QueryDriverInterface
{
    public static int $queryCalls = 0;

    public static function reset(): void
    {
        self::$queryCalls = 0;
    }

    public function query(string $ip, int $port, int $timeout = 3, array $settings = []): QueryResult
    {
        self::$queryCalls++;

        throw new \RuntimeException('query failed');
    }
}
