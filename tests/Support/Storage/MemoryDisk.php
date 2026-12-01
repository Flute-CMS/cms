<?php

declare(strict_types = 1);

namespace Flute\Tests\Support\Storage;

use Flute\Core\Storage\Contracts\StorageDisk;

final class MemoryDisk implements StorageDisk
{
    /** @var array<string, array{0: string, 1: int}> contents, mtime */
    public array $files = [];

    public function __construct(
        private readonly string $base = 'https://bucket.test',
    ) {
    }

    public function put(string $path, string $contents): bool
    {
        $this->files[ltrim($path, '/')] = [$contents, time()];

        return true;
    }

    public function get(string $path): ?string
    {
        return $this->files[ltrim($path, '/')][0] ?? null;
    }

    public function exists(string $path): bool
    {
        return isset($this->files[ltrim($path, '/')]);
    }

    public function delete(string $path): bool
    {
        unset($this->files[ltrim($path, '/')]);

        return true;
    }

    public function url(string $path): string
    {
        return $this->base . '/' . ltrim($path, '/');
    }

    public function readStream(string $path)
    {
        $contents = $this->get($path);
        if ($contents === null) {
            return null;
        }
        $stream = fopen('php://memory', 'r+b');
        fwrite($stream, $contents);
        rewind($stream);

        return $stream;
    }

    public function writeStream(string $path, $resource): bool
    {
        return $this->put($path, (string) stream_get_contents($resource));
    }

    public function size(string $path): ?int
    {
        $contents = $this->get($path);

        return $contents === null ? null : strlen($contents);
    }

    public function lastModified(string $path): ?int
    {
        return $this->files[ltrim($path, '/')][1] ?? null;
    }

    public function files(string $dir): array
    {
        $dir = trim($dir, '/') . '/';
        $files = [];
        foreach ($this->files as $path => [$contents, $mtime]) {
            if (str_starts_with($path, $dir) && !str_contains(substr($path, strlen($dir)), '/')) {
                $files[] = ['name' => basename($path), 'size' => strlen($contents), 'mtime' => $mtime];
            }
        }

        return $files;
    }

    public function temporaryUrl(string $path, int $seconds, ?string $downloadName = null): ?string
    {
        $name = $downloadName === null ? '' : '&name=' . rawurlencode($downloadName);

        return $this->exists($path) ? $this->url($path) . '?signed=' . $seconds . $name : null;
    }

    public function deleteDirectory(string $path): bool
    {
        $dir = trim($path, '/') . '/';
        foreach (array_keys($this->files) as $file) {
            if (str_starts_with($file, $dir)) {
                unset($this->files[$file]);
            }
        }

        return true;
    }
}
