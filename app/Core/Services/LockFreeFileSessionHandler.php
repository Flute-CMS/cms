<?php

declare(strict_types = 1);

namespace Flute\Core\Services;

use SessionHandlerInterface;
use SessionUpdateTimestampHandlerInterface;

/**
 * File sessions that never hold a lock across the request (the idea of Laravel's
 * file driver). PHP's own files handler flocks sess_* from session_start() to the
 * end of the request, so parallel requests of one browser (wire calls, polling,
 * prefetch) queue behind each other.
 *
 * - read: plain read, no lock.
 * - write: only when the data changed — PHP's `lazy_write` calls updateTimestamp()
 *   instead — and atomically (temp file + rename), so a reader sees the old or the
 *   new file, never a torn one.
 * - a session destroyed while this request ran (logout, id regeneration in a
 *   parallel request) is not resurrected by this request's write.
 * - gc: by mtime; updateTimestamp touches the file, so live sessions stay fresh.
 *
 * ponytail: concurrent writes to one live session are last-writer-wins — two
 * requests that both change data lose one change. Acceptable for session data
 * (ids, flags, flashes); per-key merge or Redis if that ever bites.
 * Symfony's AbstractSessionHandler is not reused: its open() emits its own
 * Cache-Control header, which Response::send() would then duplicate.
 */
final class LockFreeFileSessionHandler implements SessionHandlerInterface, SessionUpdateTimestampHandlerInterface
{
    /** @var array<string, true> ids that had data when this request read them */
    private array $readWithData = [];

    public function __construct(
        private readonly string $directory,
    ) {
    }

    public function open(string $path, string $name): bool
    {
        return is_dir($this->directory) || @mkdir($this->directory, 0o700, true) || is_dir($this->directory);
    }

    public function close(): bool
    {
        return true;
    }

    public function read(string $id): string|false
    {
        $file = $this->file($id);
        $data = $file !== null && is_file($file) ? @file_get_contents($file) : false;

        if (!is_string($data) || $data === '') {
            return '';
        }

        $this->readWithData[$id] = true;

        return $data;
    }

    public function write(string $id, string $data): bool
    {
        $file = $this->file($id);
        if ($file === null) {
            return false;
        }

        if ($data === '') {
            return $this->destroy($id);
        }

        clearstatcache(true, $file);
        if (isset($this->readWithData[$id]) && !is_file($file)) {
            // Destroyed by a parallel request (logout, regenerate) after we read it.
            return true;
        }

        $tmp = @tempnam($this->directory, 'tmp_');
        if ($tmp === false) {
            return false;
        }

        // tempnam() creates the file 0600; rename() in the same directory is atomic.
        if (@file_put_contents($tmp, $data) !== strlen($data) || !@rename($tmp, $file)) {
            @unlink($tmp);

            return false;
        }

        return true;
    }

    public function destroy(string $id): bool
    {
        $file = $this->file($id);
        unset($this->readWithData[$id]);

        return $file === null || !is_file($file) || @unlink($file) || !is_file($file);
    }

    public function gc(int $max_lifetime): int|false
    {
        $deadline = time() - $max_lifetime;
        $removed = 0;

        foreach ([
            ...( glob($this->directory . '/sess_*') ?: [] ),
            ...( glob($this->directory . '/tmp_*') ?: [] ),
        ] as $file) {
            $mtime = @filemtime($file);
            if ($mtime !== false && $mtime < $deadline && @unlink($file)) {
                $removed++;
            }
        }

        return $removed;
    }

    public function validateId(string $id): bool
    {
        return $this->read($id) !== '';
    }

    public function updateTimestamp(string $id, string $data): bool
    {
        $file = $this->file($id);
        if ($file === null) {
            return false;
        }

        clearstatcache(true, $file);

        // Never re-create a file a parallel request just destroyed.
        return !is_file($file) || @touch($file);
    }

    /** Session ids come from a cookie: refuse anything that is not a plain id. */
    private function file(string $id): ?string
    {
        return preg_match('/^[A-Za-z0-9,-]{1,256}$/D', $id) === 1 ? $this->directory . '/sess_' . $id : null;
    }
}
