<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Resilience\Locks;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Predis\ClientInterface;
use Redis;
use Symfony\Component\Cache\Adapter\RedisAdapter;

/** The shared backend against a real Redis: CI provides one, locally set REDIS_HOST and REDIS_PORT (Redis 6+). */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class LocksRedisIntegrationTest extends IntegrationTestCase
{
    public function test_the_lock_is_atomic_expires_and_is_released_only_by_its_owner(): void
    {
        $host = (string) getenv('REDIS_HOST');

        if ($host === '') {
            self::markTestSkipped('No Redis in this environment (REDIS_HOST is not set).');
        }

        $this->bootApp();

        $connect = static fn(): object => RedisAdapter::createConnection(
            'redis://' . $host . ':' . ( getenv('REDIS_PORT') ?: '6379' ),
            ['timeout' => 2],
        );
        $client = $connect();
        self::assertTrue($client instanceof Redis || $client instanceof ClientInterface);

        Locks::via($client);
        $name = 'unit.lock.' . bin2hex(random_bytes(6));

        $first = Locks::acquire($name, 60);
        self::assertNotNull($first);
        self::assertNull(Locks::acquire($name, 60), 'held on this connection');

        // "Another host": its own connection to the same Redis.
        $elsewhere = $connect();
        Locks::via($elsewhere);
        self::assertNull(Locks::acquire($name, 60), 'held for every host');

        $first->release();
        $second = Locks::acquire($name, 1);
        self::assertNotNull($second, 'released by its owner');

        usleep(1_300_000);
        $third = Locks::acquire($name, 60);
        self::assertNotNull($third, 'the lifetime ran out in Redis itself');

        $second->release();
        self::assertNull(Locks::acquire($name, 60), 'a late release of the old owner frees nothing');

        $third->release();
        self::assertNotNull($last = Locks::acquire($name, 5));
        $last->release();
    }
}
