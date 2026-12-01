<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Rcon;

use Flute\Core\Database\Entities\Server;
use Flute\Core\Rcon\RconDriverInterface;
use Flute\Core\Rcon\RconService;
use Flute\Tests\Support\FluteTestCase;
use InvalidArgumentException;
use RuntimeException;
use stdClass;

final class RconServiceTest extends FluteTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        RecordingRconDriver::reset();
        FailingRconDriver::reset();
    }

    public function test_register_driver_rejects_classes_that_do_not_implement_rcon_interface(): void
    {
        $service = new RconService();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('RCON driver must implement RconDriverInterface.');

        $service->registerDriver('broken', stdClass::class);
    }

    public function test_execute_uses_registered_driver_and_configured_rcon_port(): void
    {
        $service = new RconService();
        $service->registerDriver('custom', RecordingRconDriver::class);

        $result = $service->execute(
            $this->server([
                'mod' => 'custom',
                'port' => 27015,
                'settings' => ['rcon_port' => 27020],
            ]),
            'status',
            7,
        );

        self::assertSame('executed:status', $result);
        self::assertSame(
            [
                'ip' => '127.0.0.55',
                'port' => 27020,
                'password' => 'secret',
                'command' => 'status',
                'timeout' => 7,
            ],
            RecordingRconDriver::$lastExecute,
        );
    }

    public function test_missing_password_is_not_available_and_throws_before_driver_call(): void
    {
        $service = new RconService();
        $service->registerDriver('custom', RecordingRconDriver::class);
        $server = $this->server(['mod' => 'custom', 'rcon' => null]);

        self::assertFalse($service->isAvailable($server));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('RCON password is not configured');

        $service->execute($server, 'status');
    }

    public function test_invalid_configured_rcon_port_is_not_available_and_does_not_call_driver(): void
    {
        $service = new RconService();
        $service->registerDriver('custom', RecordingRconDriver::class);
        $server = $this->server([
            'mod' => 'custom',
            'settings' => ['rcon_port' => 'abc'],
        ]);

        self::assertFalse($service->isAvailable($server));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Invalid RCON port configured.');

        try {
            $service->execute($server, 'status');
        } finally {
            self::assertNull(RecordingRconDriver::$lastExecute);
        }
    }

    public function test_invalid_server_port_is_not_available_when_rcon_port_is_absent(): void
    {
        $service = new RconService();
        $service->registerDriver('custom', RecordingRconDriver::class);
        $server = $this->server([
            'mod' => 'custom',
            'port' => 0,
        ]);

        self::assertFalse($service->isAvailable($server));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Invalid RCON port configured.');

        $service->execute($server, 'status');
    }

    public function test_out_of_range_configured_rcon_port_is_rejected(): void
    {
        $service = new RconService();
        $service->registerDriver('custom', RecordingRconDriver::class);
        $server = $this->server([
            'mod' => 'custom',
            'settings' => ['rcon_port' => 65536],
        ]);

        self::assertFalse($service->isAvailable($server));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Invalid RCON port configured.');

        $service->execute($server, 'status');
    }

    public function test_repeated_driver_failures_open_circuit_until_reset(): void
    {
        $service = new RconService();
        $service->registerDriver('custom-fail', FailingRconDriver::class);
        $server = $this->server(['mod' => 'custom-fail', 'ip' => '127.0.0.77', 'port' => 27025]);

        for ($i = 0; $i < 3; $i++) {
            try {
                $service->execute($server, 'status');
            } catch (RuntimeException $e) {
                self::assertSame('driver failed', $e->getMessage());
            }
        }

        self::assertSame(3, FailingRconDriver::$executeCalls);
        self::assertFalse($service->isAvailable($server));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('RCON circuit open');

        try {
            $service->execute($server, 'status');
        } finally {
            self::assertSame(3, FailingRconDriver::$executeCalls);
            $service->resetBreaker($server);
        }
    }

    public function test_repeated_driver_test_exceptions_open_circuit_without_leaking_exceptions(): void
    {
        $service = new RconService();
        $service->registerDriver('custom-fail', FailingRconDriver::class);
        $server = $this->server(['mod' => 'custom-fail', 'ip' => '127.0.0.88', 'port' => 27035]);

        for ($i = 0; $i < 3; $i++) {
            self::assertFalse($service->test($server));
        }

        self::assertSame(3, FailingRconDriver::$testCalls);
        self::assertFalse($service->isAvailable($server));
        self::assertFalse($service->test($server));
        self::assertSame(3, FailingRconDriver::$testCalls);

        $service->resetBreaker($server);
    }

    private function server(array $overrides = []): Server
    {
        $server = new Server();
        $server->id = $overrides['id'] ?? random_int(1000, 9999);
        $server->name = $overrides['name'] ?? 'Test Server';
        $server->ip = $overrides['ip'] ?? '127.0.0.55';
        $server->port = $overrides['port'] ?? 27015;
        $server->mod = $overrides['mod'] ?? 'custom';
        $server->rcon = array_key_exists('rcon', $overrides) ? $overrides['rcon'] : 'secret';
        $server->additional = $overrides['settings'] ?? null;

        return $server;
    }
}

final class RecordingRconDriver implements RconDriverInterface
{
    /** @var array{ip: string, port: int, password: string, command: string, timeout: int}|null */
    public static ?array $lastExecute = null;

    public static function reset(): void
    {
        self::$lastExecute = null;
    }

    public function execute(string $ip, int $port, string $password, string $command, int $timeout = 3): string
    {
        self::$lastExecute = compact('ip', 'port', 'password', 'command', 'timeout');

        return "executed:{$command}";
    }

    public function test(string $ip, int $port, string $password, int $timeout = 3): bool
    {
        return true;
    }
}

final class FailingRconDriver implements RconDriverInterface
{
    public static int $executeCalls = 0;

    public static int $testCalls = 0;

    public static function reset(): void
    {
        self::$executeCalls = 0;
        self::$testCalls = 0;
    }

    public function execute(string $ip, int $port, string $password, string $command, int $timeout = 3): string
    {
        self::$executeCalls++;

        throw new RuntimeException('driver failed');
    }

    public function test(string $ip, int $port, string $password, int $timeout = 3): bool
    {
        self::$testCalls++;

        throw new RuntimeException('test failed');
    }
}
