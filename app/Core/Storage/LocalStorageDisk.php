<?php

declare(strict_types = 1);

namespace Flute\Core\Storage;

use Flute\Core\Storage\Contracts\StorageDisk;
use Throwable;

/**
 * Local filesystem disk, the default; paths resolve under the root and are served from the URL prefix.
 */
final class LocalStorageDisk implements StorageDisk
{
    private string $root;

    private string $urlPrefix;

    public function __construct(string $root, string $urlPrefix)
    {
        $this->root = rtrim(str_replace('\\', '/', $root), '/');
        $this->urlPrefix = rtrim($urlPrefix, '/');
    }

    public function root(): string
    {
        return $this->root;
    }

    public function put(string $path, string $contents): bool
    {
        $full = $this->absolute($path);

        if (!$this->ensureDir(dirname($full))) {
            return false;
        }

        return @file_put_contents($full, $contents, LOCK_EX) !== false;
    }

    public function get(string $path): ?string
    {
        $full = $this->absolute($path);

        if (!is_file($full) || !is_readable($full)) {
            return null;
        }

        $contents = @file_get_contents($full);

        return $contents === false ? null : $contents;
    }

    public function exists(string $path): bool
    {
        return file_exists($this->absolute($path));
    }

    public function delete(string $path): bool
    {
        $full = $this->absolute($path);

        if (!file_exists($full)) {
            return true;
        }

        return @unlink($full) || !file_exists($full);
    }

    public function url(string $path): string
    {
        return $this->urlPrefix . '/' . ltrim(str_replace('\\', '/', $path), '/');
    }

    public function readStream(string $path)
    {
        $full = $this->absolute($path);

        if (!is_file($full) || !is_readable($full)) {
            return null;
        }

        $handle = @fopen($full, 'rb');

        return $handle === false ? null : $handle;
    }

    public function writeStream(string $path, $resource): bool
    {
        $full = $this->absolute($path);

        if (!$this->ensureDir(dirname($full))) {
            return false;
        }

        $out = @fopen($full, 'wb');
        if ($out === false) {
            return false;
        }

        try {
            $bytes = stream_copy_to_stream($resource, $out);
        } catch (Throwable) {
            $bytes = false;
        } finally {
            fclose($out);
        }

        return $bytes !== false;
    }

    public function size(string $path): ?int
    {
        $full = $this->absolute($path);
        $size = is_file($full) ? @filesize($full) : false;

        return $size === false ? null : $size;
    }

    public function lastModified(string $path): ?int
    {
        $full = $this->absolute($path);
        $mtime = is_file($full) ? @filemtime($full) : false;

        return $mtime === false ? null : $mtime;
    }

    public function files(string $dir): array
    {
        $full = trim($dir, '/') === '' ? $this->root : $this->absolute($dir);
        $files = [];
        foreach (is_dir($full) ? ( scandir($full) ?: [] ) : [] as $entry) {
            $file = $full . '/' . $entry;
            if (is_file($file)) {
                $files[] = ['name' => $entry, 'size' => (int) filesize($file), 'mtime' => (int) filemtime($file)];
            }
        }

        return $files;
    }

    public function temporaryUrl(string $path, int $seconds, ?string $downloadName = null): ?string
    {
        return null;
    }

    public function deleteDirectory(string $path): bool
    {
        $full = $this->absolute($path);
        if (is_link($full) || !is_dir($full)) {
            return !file_exists($full);
        }

        $entries = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($full, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($entries as $entry) {
            // A link is removed as a link: what it points at is not ours.
            $entry->isDir() && !$entry->isLink() ? @rmdir($entry->getPathname()) : @unlink($entry->getPathname());
        }

        return @rmdir($full) || !is_dir($full);
    }

    /**
     * True when $path exists and, with every link followed, still lies under the root.
     */
    public function contains(string $path): bool
    {
        $root = realpath($this->root);
        $real = realpath($this->absolute($path));

        return $root !== false && $real !== false && str_starts_with($real, rtrim($root, '/\\') . DIRECTORY_SEPARATOR);
    }

    private function absolute(string $path): string
    {
        $clean = str_replace('\\', '/', $path);
        $clean = ltrim($clean, '/');

        if ($clean === '' || str_contains($clean, "\0")) {
            throw new \InvalidArgumentException('Invalid storage path.');
        }

        $segments = [];
        foreach (explode('/', $clean) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }
            if ($segment === '..') {
                throw new \InvalidArgumentException('Path traversal is not allowed.');
            }
            $segments[] = $segment;
        }

        return $this->root . '/' . implode('/', $segments);
    }

    private function ensureDir(string $dir): bool
    {
        if (is_dir($dir)) {
            return true;
        }

        return @mkdir($dir, 0o775, true) || is_dir($dir);
    }
}
