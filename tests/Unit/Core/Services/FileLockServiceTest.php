<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Services;

use Flute\Core\Services\FileLockService;
use Flute\Tests\Support\FluteTestCase;
use RuntimeException;

final class FileLockServiceTest extends FluteTestCase
{
    public function test_lock_files_follow_the_configured_cache_directory(): void
    {
        $previous = getenv('CACHE_DIRECTORY');

        try {
            putenv('CACHE_DIRECTORY=storage/app/cache-elsewhere');
            self::assertStringEndsWith('storage/app/cache-elsewhere/locks', FileLockService::directory());

            putenv('CACHE_DIRECTORY');
            self::assertStringEndsWith('storage/app/cache/locks', FileLockService::directory());
        } finally {
            putenv($previous === false ? 'CACHE_DIRECTORY' : 'CACHE_DIRECTORY=' . $previous);
        }
    }

    public function test_manual_lock_reports_locked_until_released(): void
    {
        $lockFile = $this->tempLockFile();
        $handle = FileLockService::acquireLock($lockFile);
        self::assertIsResource($handle);

        try {
            self::assertTrue(FileLockService::isLocked($lockFile));
            self::assertFalse(FileLockService::acquireLock($lockFile));
        } finally {
            FileLockService::releaseLock($handle);
        }

        self::assertFalse(FileLockService::isLocked($lockFile));
    }

    public function test_with_lock_is_reentrant_for_same_process(): void
    {
        $lockFile = $this->tempLockFile();
        $events = [];

        $result = FileLockService::withLock($lockFile, static function () use ($lockFile, &$events): string {
            $events[] = FileLockService::isHeldByWithLock($lockFile);

            return FileLockService::withLock($lockFile, static function () use ($lockFile, &$events): string {
                $events[] = FileLockService::isHeldByWithLock($lockFile);

                return 'done';
            });
        });

        self::assertSame('done', $result);
        self::assertSame([true, true], $events);
        self::assertFalse(FileLockService::isLocked($lockFile));
    }

    public function test_with_lock_releases_lock_when_callback_throws(): void
    {
        $lockFile = $this->tempLockFile();

        try {
            FileLockService::withLock($lockFile, static function (): void {
                throw new RuntimeException('boom');
            });
            self::fail('Expected callback exception to propagate.');
        } catch (RuntimeException $e) {
            self::assertSame('boom', $e->getMessage());
        }

        self::assertFalse(FileLockService::isLocked($lockFile));

        $handle = FileLockService::acquireLock($lockFile);
        self::assertIsResource($handle);
        FileLockService::releaseLock($handle);
    }

    public function test_with_lock_or_fallback_only_handles_contention_timeout(): void
    {
        $lockFile = $this->tempLockFile();
        $handle = FileLockService::acquireLock($lockFile);
        self::assertIsResource($handle);

        try {
            $result = FileLockService::withLockOrFallback(
                $lockFile,
                static fn(): string => 'locked',
                static fn(): string => 'fallback',
                0.0,
            );
        } finally {
            FileLockService::releaseLock($handle);
        }

        self::assertSame('fallback', $result);
    }

    private function tempLockFile(): string
    {
        $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'flute-lock-' . bin2hex(random_bytes(6));

        return $dir . DIRECTORY_SEPARATOR . 'test.lock';
    }
}
