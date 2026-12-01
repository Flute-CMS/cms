<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Resilience;

use Flute\Core\Resilience\Locks;
use Flute\Core\Services\FileLockService;
use Flute\Tests\Support\FluteTestCase;
use Predis\ClientInterface;

/** The one-host backend: a file under flock. The shared backend is Redis, covered by integration tests. */
final class LocksTest extends FluteTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Locks::via(false);
    }

    protected function tearDown(): void
    {
        Locks::via(null);
        parent::tearDown();
    }

    public function test_a_held_lock_is_refused_until_it_is_released(): void
    {
        $name = 'unit.lock.' . bin2hex(random_bytes(6));

        $first = Locks::acquire($name, 60);
        self::assertNotNull($first);
        self::assertSame($name, $first->name);
        self::assertNull(Locks::acquire($name, 60), 'held');
        self::assertNotNull($other = Locks::acquire($name . '.other', 60), 'another name is free');

        $first->release();
        $first->release();

        self::assertNotNull($second = Locks::acquire($name, 60), 'free again');
        $second->release();
        $other->release();
    }

    public function test_an_expired_lock_can_be_retaken_and_its_old_handle_frees_nothing(): void
    {
        $name = 'unit.lock.' . bin2hex(random_bytes(6));

        $stale = Locks::acquire($name, 60);
        self::assertNotNull($stale);
        self::assertNull(Locks::acquire($name, 60));

        $this->expire($name);

        $fresh = Locks::acquire($name, 60);
        self::assertNotNull($fresh, 'the lifetime ran out');

        $stale->release();
        self::assertNull(Locks::acquire($name, 60), 'a late release of the old owner must not free the new one');

        $fresh->release();
    }

    public function test_lifetime_locks_live_apart_from_the_waiting_locks(): void
    {
        $name = 'unit.lock.' . bin2hex(random_bytes(6));
        $lock = Locks::acquire($name, 60);
        self::assertNotNull($lock);

        // The sweep drops empty files, which is how a waiting lock looks between uses.
        self::assertFileExists(FileLockService::directory() . '/ttl/' . sha1($name) . '.lock');
        self::assertFileDoesNotExist(FileLockService::directory() . '/' . sha1($name) . '.lock');

        $lock->release();
    }

    public function test_the_sweep_removes_only_expired_files(): void
    {
        $dir = sys_get_temp_dir() . '/flute-locks-' . bin2hex(random_bytes(6));
        mkdir($dir);
        file_put_contents($dir . '/old.lock', ( time() - 5 ) . ' a');
        file_put_contents($dir . '/released.lock', '');
        file_put_contents($dir . '/live.lock', ( time() + 60 ) . ' b');

        Locks::sweep($dir);

        self::assertSame(['live.lock'], array_values(array_diff(scandir($dir), ['.', '..'])));

        unlink($dir . '/live.lock');
        rmdir($dir);
    }

    public function test_unreachable_shared_storage_means_not_acquired_never_an_exception(): void
    {
        $down = $this->createStub(ClientInterface::class);
        $down->method('__call')->willThrowException(new \RuntimeException('connection refused'));
        Locks::via($down);

        self::assertNull(Locks::acquire('unit.lock.down', 10));
        self::assertNull(Locks::claim('unit.lock.down', 10), 'a failed store is not "held"');
    }

    public function test_a_lock_file_that_cannot_be_opened_is_a_failed_store_not_a_held_lock(): void
    {
        $name = 'unit.lock.' . bin2hex(random_bytes(6));
        $file = ( new \ReflectionMethod(Locks::class, 'file') )->invoke(null, $name);
        mkdir($file);

        try {
            self::assertNull(@Locks::claim($name, 60));
        } finally {
            rmdir($file);
        }
    }

    public function test_claim_tells_a_held_lock_from_a_free_one(): void
    {
        $name = 'unit.lock.' . bin2hex(random_bytes(6));

        $first = Locks::claim($name, 60);
        self::assertInstanceOf(\Flute\Core\Resilience\LockHandle::class, $first);
        self::assertFalse(Locks::claim($name, 60));

        $first->release();
    }

    /** Moves the stored expiry to now, as if the lifetime had run out, keeping the owner's token. */
    private function expire(string $name): void
    {
        $file = ( new \ReflectionMethod(Locks::class, 'file') )->invoke(null, $name);
        [, $token] = explode(' ', (string) file_get_contents($file), 2);
        file_put_contents($file, time() . ' ' . $token);
    }
}
