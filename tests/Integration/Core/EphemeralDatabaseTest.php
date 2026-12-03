<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Cycle\Database\Exception\ReadonlyConnectionException;
use Flute\Core\Services\DatabaseService;
use Flute\Core\Services\Exceptions\PrivateDatabaseHostException;
use Flute\Tests\Support\IntegrationTestCase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use ReflectionProperty;
use RuntimeException;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class EphemeralDatabaseTest extends IntegrationTestCase
{
    public function test_internal_address_is_refused_until_confirmed(): void
    {
        foreach (['127.0.0.1', 'localhost', '10.0.0.5', '192.168.1.10', 'no-such-host.invalid'] as $host) {
            try {
                ( new DatabaseService() )->ephemeral(['host' => $host, 'database' => 'x']);
                self::fail("{$host} was accepted");
            } catch (PrivateDatabaseHostException $e) {
                self::assertSame($host, $e->host);
            }
        }
    }

    public function test_host_and_database_are_required(): void
    {
        $this->expectException(InvalidArgumentException::class);

        ( new DatabaseService() )->ephemeral(['host' => '127.0.0.1']);
    }

    public function test_confirmed_connection_reads_and_refuses_writes(): void
    {
        $db = ( new DatabaseService() )->ephemeral($this->dsn(), allowPrivateHost: true);

        self::assertSame(1, (int) $db->query('SELECT 1 AS one')->fetch()['one']);
        self::assertTrue($db->hasTable('flute_users'));
        self::assertFalse($db->hasTable('users'));

        $this->expectException(ReadonlyConnectionException::class);
        $db->execute('DELETE FROM flute_users WHERE id = -1');
    }

    public function test_prefix_is_applied(): void
    {
        $db = ( new DatabaseService() )->ephemeral($this->dsn() + ['prefix' => 'flute_'], allowPrivateHost: true);

        self::assertTrue($db->hasTable('users'));
    }

    public function test_connection_is_never_pooled(): void
    {
        $service = new DatabaseService();
        $pool = new ReflectionProperty(DatabaseService::class, 'pool');
        $before = $pool->getValue();

        $first = $service->ephemeral($this->dsn(), allowPrivateHost: true);
        $second = $service->ephemeral($this->dsn(), allowPrivateHost: true);

        self::assertNotSame($first, $second);
        self::assertNotSame($first->getDriver(), $second->getDriver());
        self::assertSame($before, $pool->getValue());
    }

    public function test_refused_login_does_not_leak_credentials(): void
    {
        $dsn = ['user' => 'q3b_nobody', 'password' => 'q3b-wrong-secret'] + $this->dsn();

        $caught = null;
        try {
            ( new DatabaseService() )->ephemeral($dsn, allowPrivateHost: true);
        } catch (RuntimeException $e) {
            $caught = $e;
        }
        self::assertInstanceOf(RuntimeException::class, $caught, 'A wrong password connected.');
        self::assertStringStartsWith(
            'Could not connect to the database: SQLSTATE[HY000] [1045]',
            $caught->getMessage(),
        );
        self::assertStringNotContainsString('q3b-wrong-secret', $caught->getMessage());
        self::assertStringNotContainsString('q3b_nobody', $caught->getMessage());
        self::assertNull($caught->getPrevious());
    }

    /** @return array<string, string> */
    private function dsn(): array
    {
        return [
            'driver' => 'mysql',
            'host' => self::testEnv('DB_HOST', 'db'),
            'port' => self::testEnv('DB_PORT', '3306'),
            'database' => self::testEnv('DB_DATABASE', 'flute_test'),
            'user' => self::testEnv('DB_USERNAME', 'flute'),
            'password' => self::testEnv('DB_PASSWORD', ''),
        ];
    }
}
