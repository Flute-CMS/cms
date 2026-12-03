<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Support;

use Flute\Core\Support\LifecycleLock;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class LifecycleLockTest extends TestCase
{
    private string $lockFile;

    protected function setUp(): void
    {
        $this->lockFile = sys_get_temp_dir() . '/flute-lifecycle-lock-' . bin2hex(random_bytes(6)) . '/lifecycle.lock';
    }

    protected function tearDown(): void
    {
        @unlink($this->lockFile);
        @rmdir(dirname($this->lockFile));
    }

    public function test_acquire_succeeds_and_writes_holder_info(): void
    {
        $this->skipIfHolderUnreadableWhileHeld();

        $lock = new LifecycleLock($this->lockFile);

        self::assertTrue($lock->acquire('module-install:Test'));
        self::assertFileExists($this->lockFile);

        $holder = $lock->getHolder();
        self::assertIsArray($holder);
        self::assertSame('module-install:Test', $holder['operation']);
        self::assertSame(getmypid(), $holder['pid']);
        self::assertEqualsWithDelta(time(), $holder['timestamp'], 5);

        $lock->release();
    }

    public function test_second_acquire_conflicts_while_lock_is_held(): void
    {
        $first = new LifecycleLock($this->lockFile);
        $second = new LifecycleLock($this->lockFile);

        self::assertTrue($first->acquire('cms-update'));
        self::assertFalse($second->acquire('module-install:Other'));

        $first->release();
    }

    public function test_acquire_or_fail_names_the_current_holder(): void
    {
        $this->skipIfHolderUnreadableWhileHeld();

        $first = new LifecycleLock($this->lockFile);
        $second = new LifecycleLock($this->lockFile);

        self::assertTrue($first->acquire('cms-update'));

        try {
            $second->acquireOrFail('module-uninstall:Other');
            self::fail('Expected RuntimeException was not thrown');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('cms-update', $e->getMessage());
            self::assertStringContainsString('module-uninstall:Other', $e->getMessage());
            self::assertStringContainsString((string) getmypid(), $e->getMessage());
        } finally {
            $first->release();
        }
    }

    public function test_release_allows_reacquire(): void
    {
        $first = new LifecycleLock($this->lockFile);
        $second = new LifecycleLock($this->lockFile);

        self::assertTrue($first->acquire('module-install:A'));
        $first->release();

        self::assertTrue($second->acquire('module-install:B'));
        $second->release();
    }

    public function test_acquire_is_idempotent_for_the_same_instance(): void
    {
        $lock = new LifecycleLock($this->lockFile);

        self::assertTrue($lock->acquire('cms-update'));
        self::assertTrue($lock->acquire('cms-update'));

        $lock->release();
    }

    public function test_is_stale_false_for_fresh_holder(): void
    {
        $lock = new LifecycleLock($this->lockFile);
        $lock->acquire('cms-update');

        self::assertFalse($lock->isStale());

        $lock->release();
    }

    public function test_is_stale_false_when_old_but_pid_alive(): void
    {
        $this->writeHolderFile('cms-update', getmypid(), time() - 3600);

        self::assertFalse(( new LifecycleLock($this->lockFile) )->isStale());
    }

    public function test_is_stale_true_when_old_and_pid_dead(): void
    {
        if (!function_exists('posix_kill')) {
            self::markTestSkipped('posix extension is required for pid liveness checks');
        }

        $this->writeHolderFile('cms-update', $this->deadPid(), time() - 3600);

        self::assertTrue(( new LifecycleLock($this->lockFile) )->isStale());
    }

    public function test_acquire_succeeds_over_leftover_file_of_dead_process(): void
    {
        $this->skipIfHolderUnreadableWhileHeld();

        // A dead holder releases flock automatically — the leftover file must not block.
        $this->writeHolderFile('module-install:Crashed', $this->deadPid(), time() - 3600);

        $lock = new LifecycleLock($this->lockFile);

        self::assertTrue($lock->acquire('module-install:Fresh'));
        self::assertSame('module-install:Fresh', $lock->getHolder()['operation']);

        $lock->release();
    }

    private function skipIfHolderUnreadableWhileHeld(): void
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            self::markTestSkipped(
                'Windows locks the byte range exclusively, so holder info cannot be read while the lock is held.',
            );
        }
    }

    private function writeHolderFile(string $operation, int $pid, int $timestamp): void
    {
        $directory = dirname($this->lockFile);

        if (!is_dir($directory)) {
            mkdir($directory, 0o755, true);
        }

        file_put_contents($this->lockFile, json_encode([
            'operation' => $operation,
            'pid' => $pid,
            'timestamp' => $timestamp,
        ]));
    }

    private function deadPid(): int
    {
        // Far above pid_max on Linux — guaranteed to not be a live process.
        return 999999999;
    }
}
