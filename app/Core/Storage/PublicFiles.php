<?php

declare(strict_types = 1);

namespace Flute\Core\Storage;

use Flute\Core\Storage\Contracts\StorageDisk;
use Flute\Core\Support\Media\ImageFile;
use Throwable;

/**
 * A file found in `public/` is served from there, anything else from the remote default disk: uploads made before
 * the switch stay where they are.
 */
final class PublicFiles
{
    public const PREFIXES = ['assets/uploads/', 'assets/img/cache/sizes/'];

    private const FACTS_TTL = 2_592_000;

    private const MISSING_TTL = 300;

    /** @var array<string, mixed> */
    private array $memo = [];

    public function __construct(
        private readonly StorageManager $storage,
        private readonly string $public,
    ) {
    }

    public static function address(string $path): ?string
    {
        if (!self::isPublic(explode('?', $path, 2)[0]) || !function_exists('app')) {
            return null;
        }

        try {
            return app(self::class)->url($path);
        } catch (Throwable) {
            return null;
        }
    }

    public static function relative(string $src): ?string
    {
        $bases = [function_exists('config') ? rtrim((string) config('app.url'), '/') . '/' : '', self::root()];
        $bases = [...array_filter($bases, static fn(string $base): bool => $base !== '/' && $base !== ''), '/', ''];
        $src = trim($src);
        foreach ($bases as $base) {
            if (str_starts_with($src, $base)) {
                $path = substr($src, strlen($base));

                return self::isPublic(explode('?', $path, 2)[0]) ? $path : null;
            }
        }

        return null;
    }

    private static function root(): string
    {
        try {
            return function_exists('app') ? substr(app(self::class)->base(), 0, -strlen('assets/')) : '';
        } catch (Throwable) {
            return '';
        }
    }

    public static function isPublic(string $path): bool
    {
        $path = ltrim($path, '/');
        foreach (self::PREFIXES as $prefix) {
            if (str_starts_with($path, $prefix)) {
                return !str_contains($path, '..') && !str_contains($path, "\0");
            }
        }

        return false;
    }

    public function remote(): ?StorageDisk
    {
        return $this->storage->getDefaultDiskName() === 'local' ? null : $this->storage->default();
    }

    public function isLocal(string $path): bool
    {
        return is_file($this->public . ltrim($path, '/'));
    }

    public function url(string $path): ?string
    {
        [$key, $query] = array_pad(explode('?', ltrim($path, '/'), 2), 2, null);
        $disk = $this->remote();
        if ($disk === null || !self::isPublic($key) || $this->isLocal($key)) {
            return null;
        }

        return $disk->url($key) . ( $query === null ? '' : '?' . $query );
    }

    public function base(): string
    {
        $disk = $this->remote();

        return $disk === null ? '' : rtrim($disk->url('assets'), '/') . '/';
    }

    /** False leaves `$file` in place, so it is served from `public/`. */
    public function publish(string $path, string $file): bool
    {
        $disk = $this->remote();
        $stream = $disk === null || !self::isPublic($path) ? false : @fopen($file, 'rb');
        if ($disk === null || $stream === false) {
            return false;
        }

        try {
            $written = $disk->writeStream($path, $stream);
        } catch (Throwable) {
            $written = false;
        } finally {
            fclose($stream);
        }
        if (!$written) {
            return false;
        }

        $this->remember($path, self::measure($file, $path, time()));
        @unlink($file);

        return true;
    }

    public function exists(string $path): bool
    {
        return self::isPublic($path) && ( $this->remote()?->exists($path) ?? false );
    }

    public function delete(string $path): void
    {
        if (self::isPublic($path)) {
            $this->remote()?->delete($path);
            $this->forget($path);
        }
    }

    public function move(string $from, string $to): bool
    {
        $copy = $this->download($from);
        if ($copy === null) {
            return false;
        }

        try {
            if (!$this->publish($to, $copy)) {
                return false;
            }
        } finally {
            @unlink($copy);
        }
        $this->delete($from);

        return true;
    }

    /** The caller deletes the temp copy. */
    public function download(string $path): ?string
    {
        $stream = self::isPublic($path) ? $this->remote()?->readStream($path) : null;
        if (!is_resource($stream)) {
            return null;
        }

        $copy = tempnam(sys_get_temp_dir(), 'flute-pub');
        $out = $copy === false ? false : fopen($copy, 'wb');
        $copied = $out !== false && stream_copy_to_stream($stream, $out) !== false;
        fclose($stream);
        if ($out !== false) {
            fclose($out);
        }
        if (!$copied) {
            @unlink((string) $copy);

            return null;
        }

        return (string) $copy;
    }

    /** @return list<array{name: string, size: int, mtime: int}> */
    public function files(string $dir): array
    {
        return $this->remote()?->files($dir) ?? [];
    }

    /** @return ?array{width: int, height: int, size: int, mtime: int} */
    public function facts(string $path): ?array
    {
        $disk = $this->remote();
        if ($disk === null || !self::isPublic($path)) {
            return null;
        }
        $facts = $this->recall('public-files.' . sha1($path));
        if (!is_array($facts)) {
            $facts = $this->measureRemote($disk, $path);
        }
        foreach (['width', 'height', 'size', 'mtime'] as $field) {
            if (!is_int($facts[$field] ?? null)) {
                return null;
            }
        }

        return [
            'width' => $facts['width'],
            'height' => $facts['height'],
            'size' => $facts['size'],
            'mtime' => $facts['mtime'],
        ];
    }

    public function forget(string $path): void
    {
        $key = 'public-files.' . sha1($path);
        unset($this->memo[$key]);
        if (function_exists('cache')) {
            cache()->delete($key);
        }
    }

    public function recall(string $key): mixed
    {
        if (!array_key_exists($key, $this->memo)) {
            $this->memo[$key] = function_exists('cache') ? cache()->get($key) : null;
        }

        return $this->memo[$key];
    }

    public function keep(string $key, mixed $value, int $ttl = self::FACTS_TTL): void
    {
        $this->memo[$key] = $value;
        if (function_exists('cache')) {
            cache()->set($key, $value, $ttl);
        }
    }

    /** @return array{width: int, height: int, size: int, mtime: int}|array{} */
    private function measureRemote(StorageDisk $disk, string $path): array
    {
        $copy = $this->download($path);
        $facts = $copy === null ? [] : self::measure($copy, $path, $disk->lastModified($path) ?? time());
        if ($copy !== null) {
            @unlink($copy);
        }
        $this->remember($path, $facts);

        return $facts;
    }

    /** @param array{width: int, height: int, size: int, mtime: int}|array{} $facts */
    private function remember(string $path, array $facts): void
    {
        $this->keep('public-files.' . sha1($path), $facts, $facts === [] ? self::MISSING_TTL : self::FACTS_TTL);
    }

    /** @return array{width: int, height: int, size: int, mtime: int} */
    private static function measure(string $file, string $path, int $mtime): array
    {
        [$width, $height] = ImageFile::size($file, strtolower(pathinfo($path, PATHINFO_EXTENSION)));

        return ['width' => $width, 'height' => $height, 'size' => (int) @filesize($file), 'mtime' => $mtime];
    }
}
