<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Database;

use Cycle\Database\Config\MySQL\TcpConnectionConfig;
use Cycle\Database\Config\MySQLDriverConfig;
use Flute\Core\Database\Support\EphemeralMySQLDriver;
use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;

final class EphemeralMySQLDriverTest extends TestCase
{
    public function test_a_host_that_accepts_and_stays_silent_is_given_up_on_the_read_timeout(): void
    {
        $listener = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
        self::assertNotFalse($listener, $errstr);
        $port = (int) substr((string) strrchr((string) stream_socket_get_name($listener, false), ':'), 1);

        // Without the driver's own timeout the connect waits on this one, not forever.
        $before = ini_set('mysqlnd.net_read_timeout', '6');

        $driver = EphemeralMySQLDriver::create(new MySQLDriverConfig(
            connection: new TcpConnectionConfig('silent', '127.0.0.1', $port, options: [PDO::ATTR_TIMEOUT => 6]),
            driver: EphemeralMySQLDriver::class,
            reconnect: false,
            options: ['readTimeout' => 1],
        ));

        $started = microtime(true);
        $refused = false;

        try {
            $driver->connect();
        } catch (PDOException) {
            $refused = true;
        } finally {
            $elapsed = microtime(true) - $started;
            $restored = ini_get('mysqlnd.net_read_timeout');
            ini_set('mysqlnd.net_read_timeout', $before === false ? '86400' : $before);
            fclose($listener);
        }

        self::assertTrue($refused);
        self::assertLessThan(4, $elapsed);
        self::assertSame('6', $restored);
    }
}
