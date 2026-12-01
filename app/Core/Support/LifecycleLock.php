<?php

declare(strict_types = 1);

namespace Flute\Core\Support;

use RuntimeException;

/**
 * Single global advisory file lock for lifecycle operations (module install/uninstall, core update).
 * flock(LOCK_EX | LOCK_NB), so a crashed holder releases it; holder info is written for the stale guard.
 */
class LifecycleLock
{
    public const DEFAULT_RELATIVE_PATH = 'app/lifecycle.lock';

    public const STALE_AFTER_SECONDS = 1800;

    protected string $lockFile;

    /** @var resource|null */
    protected $handle = null;

    protected bool $acquired = false;

    public function __construct(?string $lockFile = null)
    {
        $this->lockFile = $lockFile ?? self::defaultLockFile();
    }

    public function __destruct()
    {
        $this->release();
    }

    public static function defaultLockFile(): string
    {
        if (function_exists('storage_path')) {
            return storage_path(self::DEFAULT_RELATIVE_PATH);
        }

        $basePath = defined('BASE_PATH') ? BASE_PATH : getcwd() . DIRECTORY_SEPARATOR;

        return rtrim(str_replace('\\', '/', $basePath), '/') . '/storage/' . self::DEFAULT_RELATIVE_PATH;
    }

    public function acquire(string $operation): bool
    {
        if ($this->acquired) {
            return true;
        }

        $handle = $this->openAndLock();

        if ($handle === null && $this->isStale()) {
            // The recorded holder is long dead but something (e.g. an inherited
            // descriptor) still pins the flock — break the stale lock file.
            @unlink($this->lockFile);
            $handle = $this->openAndLock();
        }

        if ($handle === null) {
            return false;
        }

        ftruncate($handle, 0);
        rewind($handle);
        fwrite($handle, json_encode([
            'operation' => $operation,
            'pid' => getmypid(),
            'timestamp' => time(),
        ], JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR));
        fflush($handle);

        $this->handle = $handle;
        $this->acquired = true;

        return true;
    }

    /**
     * Acquire the lock or throw a RuntimeException naming the current holder.
     *
     * @throws RuntimeException
     */
    public function acquireOrFail(string $operation): void
    {
        if ($this->acquire($operation)) {
            return;
        }

        $holder = $this->getHolder();
        $details = 'unknown operation';

        if ($holder !== null) {
            $details = sprintf(
                'operation "%s" (pid %d, started %s)',
                (string) ( $holder['operation'] ?? 'unknown' ),
                (int) ( $holder['pid'] ?? 0 ),
                date('Y-m-d H:i:s', (int) ( $holder['timestamp'] ?? 0 )),
            );
        }

        throw new RuntimeException(
            "Cannot start lifecycle operation \"{$operation}\": another lifecycle operation is already running — "
            . $details
            . '. Wait for it to finish and retry.',
        );
    }

    public function isHeldByThisInstance(): bool
    {
        return $this->acquired;
    }

    public function release(): void
    {
        if ($this->handle === null) {
            return;
        }

        if ($this->acquired) {
            ftruncate($this->handle, 0);
        }

        flock($this->handle, LOCK_UN);
        fclose($this->handle);

        $this->handle = null;
        $this->acquired = false;
    }

    /**
     * Holder info written by the current (or last) acquirer, or null.
     *
     * @return array{operation?: string, pid?: int, timestamp?: int}|null
     */
    public function getHolder(): ?array
    {
        if (!is_file($this->lockFile)) {
            return null;
        }

        $raw = @file_get_contents($this->lockFile);

        if ($raw === false || trim($raw) === '') {
            return null;
        }

        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : null;
    }

    public function isStale(): bool
    {
        $holder = $this->getHolder();

        if ($holder === null) {
            return false;
        }

        $timestamp = (int) ( $holder['timestamp'] ?? 0 );

        if ($timestamp <= 0 || ( time() - $timestamp ) < self::STALE_AFTER_SECONDS) {
            return false;
        }

        $pid = (int) ( $holder['pid'] ?? 0 );

        return $pid > 0 && !$this->isPidAlive($pid);
    }

    public function getLockFile(): string
    {
        return $this->lockFile;
    }

    protected function isPidAlive(int $pid): bool
    {
        if (function_exists('posix_kill')) {
            if (@posix_kill($pid, 0)) {
                return true;
            }

            // EPERM (1): the process exists but belongs to another user.
            return function_exists('posix_get_last_error') && posix_get_last_error() === 1;
        }

        // Cannot verify — assume alive so a possibly live lock is never broken.
        return true;
    }

    /**
     * @return resource|null
     */
    private function openAndLock()
    {
        $directory = dirname($this->lockFile);

        if (!is_dir($directory)) {
            @mkdir($directory, 0o755, true);
        }

        $handle = @fopen($this->lockFile, 'c+');

        if ($handle === false) {
            return null;
        }

        if (!flock($handle, LOCK_EX | LOCK_NB)) {
            fclose($handle);

            return null;
        }

        return $handle;
    }
}
