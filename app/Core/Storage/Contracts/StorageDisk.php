<?php

declare(strict_types = 1);

namespace Flute\Core\Storage\Contracts;

/**
 * Storage disk abstraction: paths are relative to the disk root; implementations map them to absolute paths or object keys.
 */
interface StorageDisk
{
    public function put(string $path, string $contents): bool;

    /**
     * Read raw contents of $path, or null when it does not exist / is unreadable.
     */
    public function get(string $path): ?string;

    public function exists(string $path): bool;

    public function delete(string $path): bool;

    public function url(string $path): string;

    /**
     * Open a read stream for $path, or null on failure. Caller closes it.
     *
     * @return resource|null
     */
    public function readStream(string $path);

    /**
     * @param resource $resource
     */
    public function writeStream(string $path, $resource): bool;

    /**
     * Size of $path in bytes, or null when it does not exist.
     */
    public function size(string $path): ?int;

    public function lastModified(string $path): ?int;

    /**
     * Files directly under $dir, without subfolders.
     *
     * @return list<array{name: string, size: int, mtime: int}>
     */
    public function files(string $dir): array;

    /**
     * A link that reads $path for $seconds without the site in between, or null when
     * the backend cannot sign one (the local disk) — the caller then streams the file.
     * With $downloadName the link answers as an attachment saved under that name.
     */
    public function temporaryUrl(string $path, int $seconds, ?string $downloadName = null): ?string;

    /**
     * Remove the directory $path with everything under it. The disk root is never removed.
     */
    public function deleteDirectory(string $path): bool;
}
