<?php

declare(strict_types = 1);

namespace Flute\Core\Support\Media;

use Flute\Core\Cache\SWRQueue;
use Flute\Core\Storage\PublicFiles;
use GdImage;
use Throwable;

/**
 * Only files under `public/assets/` and only the fixed widths are ever written, so no request can make the server
 * resize anything else. A copy's name carries the original's mtime, so an edited original gets new copies.
 */
final class ImageVariants
{
    public const WIDTHS = [160, 360, 720, 1080, 1600];

    public const DIR = 'assets/img/cache/sizes/';

    private const EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp'];

    private const FORMATS = ['avif', 'webp'];

    public static ?string $public = null;

    public static ?PublicFiles $files = null;

    /**
     * null = ask GD.
     *
     * @var ?list<string>
     */
    public static ?array $formats = null;

    /** @var array<string, ?array{0: int, 1: int, 2: int}> width, height, mtime per source path, for one request */
    private static array $facts = [];

    /**
     * Null when `$src` is not a picture of this site's `assets/` (another host, the cache itself, a missing file).
     *
     * @return ?array{src: string, width: int, height: int, srcset: array<string, string>}
     */
    public static function of(string $src): ?array
    {
        $path = self::path($src);
        $facts = $path === null ? null : self::facts($path);
        if ($path === null || $facts === null) {
            return null;
        }

        [$width, $height, $mtime] = $facts;
        $remote = !is_file(self::root() . $path);
        $picture = ['src' => self::url($path, $mtime, $remote), 'width' => $width, 'height' => $height, 'srcset' => []];
        $targets = self::targets($width);
        $ready = $remote ? self::ready($path, $mtime) : null;
        if (
            $targets === []
            || self::formats() === []
            || ( $remote ? $ready === [] : is_file(self::file($path, $mtime, 0, 'fail')) )
        ) {
            return $picture;
        }

        foreach (self::formats() as $format) {
            $set = [];
            foreach ($targets as $target) {
                $file = self::name($path, $mtime, $target, $format);
                if ($remote ? !in_array($file, $ready ?? [], true) : !is_file(self::root() . $file)) {
                    if (!$remote || $ready === null) {
                        SWRQueue::queue('image-variants:' . $path, static fn() => self::make($path));
                    }

                    return $picture;
                }
                $set[] = self::url($file, $mtime, $remote) . ' ' . $target . 'w';
            }
            $picture['srcset']['image/' . $format] = implode(', ', $set);
        }

        return $picture;
    }

    public static function path(string $src): ?string
    {
        $path = (string) parse_url($src, PHP_URL_PATH);
        $remoteBase = self::remote()?->base() ?? '';
        if ($remoteBase !== '' && str_starts_with($src, $remoteBase)) {
            $path = 'assets/' . (string) parse_url(substr($src, strlen($remoteBase)), PHP_URL_PATH);
        } elseif (preg_match('#\A[a-z][a-z0-9+.-]*://#i', $src) === 1 || str_starts_with($src, '//')) {
            $base = function_exists('config') ? rtrim((string) config('app.url'), '/') : '';
            if ($base === '' || !str_starts_with(strtolower($src), strtolower($base) . '/')) {
                return null;
            }
            $path = (string) parse_url(substr($src, strlen($base)), PHP_URL_PATH);
        } elseif (function_exists('config')) {
            // A site in a sub-folder writes its root-relative URLs with that folder in front.
            $folder = rtrim((string) parse_url((string) config('app.url'), PHP_URL_PATH), '/');
            if ($folder !== '' && str_starts_with($path, $folder . '/')) {
                $path = substr($path, strlen($folder));
            }
        }

        $path = ltrim(rawurldecode($path), '/');
        if (
            preg_match('#\Aassets/[\w\-./$]+\z#', $path) !== 1
            || str_contains($path, '..')
            || str_starts_with($path, 'assets/img/cache/')
            || !in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), self::EXTENSIONS, true)
        ) {
            return null;
        }

        $real = realpath(self::root() . $path);
        $assets = realpath(self::root() . 'assets');
        if ($real === false) {
            return self::remote() !== null && str_starts_with($path, 'assets/uploads/') ? $path : null;
        }

        return $assets !== false && str_starts_with($real, $assets . DIRECTORY_SEPARATOR) && is_file($real)
            ? $path
            : null;
    }

    /** @return list<int> */
    public static function targets(int $width): array
    {
        if ($width <= self::WIDTHS[0]) {
            return [];
        }

        $targets = array_values(array_filter(self::WIDTHS, static fn(int $w) => $w < $width));
        $targets[] = min($width, self::WIDTHS[count(self::WIDTHS) - 1]);

        return array_values(array_unique($targets));
    }

    /** @return list<string> */
    public static function formats(): array
    {
        if (self::$formats !== null) {
            return self::$formats;
        }
        if (!function_exists('imagecreatefromstring') || !function_exists('imagescale')) {
            return self::$formats = [];
        }

        return self::$formats = array_values(array_filter(self::FORMATS, static fn(string $format) => function_exists('image'
        . $format)));
    }

    /**
     * A picture GD cannot read, one over the pixel limit or one turned by EXIF keeps a marker instead, so it is not
     * tried again until it changes. Paths are relative to `public/`.
     *
     * @return list<string>
     */
    public static function make(string $path): array
    {
        $path = self::path($path);
        $facts = $path === null ? null : self::facts($path);
        if ($path === null || $facts === null || self::formats() === []) {
            return [];
        }

        [$width, , $mtime] = $facts;
        $files = is_file(self::root() . $path) ? null : self::remote();
        $source = $files === null ? self::root() . $path : $files->download($path);
        $out = $files === null
            ? self::root()
            : sys_get_temp_dir() . '/flute-variants-' . bin2hex(random_bytes(6)) . '/';
        // Set before the decode and lifted after it: a decode that kills the process (memory) is not retried on every view.
        $marker = self::file($path, $mtime, 0, 'fail');
        if ($source === null) {
            return [];
        }
        $files === null ? self::touch($marker) : self::markReady($path, $mtime, []);
        // GD drops EXIF: a copy of a photo the camera marked as turned would show it on its side.
        $exif = function_exists('exif_read_data') && preg_match('/\.jpe?g\z/i', $path) === 1
            ? @exif_read_data($source)
            : false;
        $image = is_array($exif) && ( $exif['Orientation'] ?? 1 ) !== 1 || !ImagePixels::fits($source)
            ? false
            : @imagecreatefromstring((string) file_get_contents($source));
        if ($files !== null) {
            @unlink($source);
        }
        if (!$image instanceof GdImage) {
            return [];
        }

        imagepalettetotruecolor($image);
        $written = [];

        try {
            foreach (self::targets($width) as $target) {
                $scaled = null;
                foreach (self::formats() as $format) {
                    $name = self::name($path, $mtime, $target, $format);
                    if ($files === null && is_file(self::root() . $name)) {
                        continue;
                    }
                    $scaled ??= $target === imagesx($image) ? $image : imagescale($image, $target);
                    if (!$scaled instanceof GdImage) {
                        break;
                    }
                    $file = $files === null ? self::root() . $name : $out . basename($name);
                    if (self::write($scaled, $format, $file) && ( $files === null || $files->publish($name, $file) )) {
                        $written[] = $name;
                    }
                }
            }
        } catch (Throwable $e) {
            if (function_exists('logs')) {
                logs()->warning('Image variants of ' . $path . ': ' . $e->getMessage());
            }
        } finally {
            if ($files === null) {
                @unlink($marker);
            } else {
                self::markReady($path, $mtime, $written);
                @rmdir($out);
            }
        }

        return $written;
    }

    public static function delete(string $path): void
    {
        $path = self::path($path);
        $facts = $path === null ? null : self::facts($path);
        if ($path === null || $facts === null) {
            return;
        }

        [$width, , $mtime] = $facts;
        @unlink(self::file($path, $mtime, 0, 'fail'));
        foreach (self::targets($width) as $target) {
            foreach (self::FORMATS as $format) {
                $name = self::name($path, $mtime, $target, $format);
                @unlink(self::root() . $name);
                self::remote()?->delete($name);
            }
        }
        unset(self::$facts[$path]);
    }

    private static function write(GdImage $image, string $format, string $file): bool
    {
        $dir = dirname($file);
        if (!is_dir($dir) && !@mkdir($dir, 0o755, true) && !is_dir($dir)) {
            return false;
        }

        imagealphablending($image, false);
        imagesavealpha($image, true);
        // Written aside and moved in, so a page never names a half-written file.
        $tmp = $file . '.' . getmypid() . '.tmp';
        $ok = $format === 'avif' ? imageavif($image, $tmp, 50, 8) : imagewebp($image, $tmp, 80);
        if (!$ok || !is_file($tmp) || filesize($tmp) === 0 || !@rename($tmp, $file)) {
            @unlink($tmp);

            return false;
        }

        return true;
    }

    /** @return ?array{0: int, 1: int, 2: int} */
    private static function facts(string $path): ?array
    {
        if (array_key_exists($path, self::$facts)) {
            return self::$facts[$path];
        }
        $file = self::root() . $path;
        if (!is_file($file)) {
            $remote = self::remote()?->facts($path);

            return self::$facts[$path] =
                $remote === null || $remote['width'] < 1 || $remote['height'] < 1
                    ? null
                    : [$remote['width'], $remote['height'], $remote['mtime']];
        }
        $size = @getimagesize($file);
        $mtime = @filemtime($file);

        return self::$facts[$path] =
            $size === false || $mtime === false || $size[0] < 1 || $size[1] < 1
                ? null
                : [(int) $size[0], (int) $size[1], $mtime];
    }

    private static function name(string $path, int $mtime, int $width, string $format): string
    {
        return self::DIR . substr(sha1($path . '|' . $mtime), 0, 20) . '-' . $width . '.' . $format;
    }

    private static function file(string $path, int $mtime, int $width, string $format): string
    {
        return self::root() . self::name($path, $mtime, $width, $format);
    }

    private static function touch(string $file): void
    {
        $dir = dirname($file);
        if (is_dir($dir) || @mkdir($dir, 0o755, true)) {
            @touch($file);
        }
    }

    private static function url(string $path, int $mtime, bool $remote = false): string
    {
        $encoded = implode('/', array_map('rawurlencode', explode('/', $path)));
        $disk = $remote ? self::remote()?->remote() : null;
        if ($disk !== null) {
            return $disk->url($encoded) . '?v=' . $mtime;
        }
        $base = function_exists('config') ? rtrim((string) config('app.url'), '/') : '';

        return $base . '/' . $encoded . '?v=' . $mtime;
    }

    private static function remote(): ?PublicFiles
    {
        try {
            $files = self::$files ?? ( function_exists('app') ? app(PublicFiles::class) : null );
        } catch (\Throwable) {
            return null;
        }

        return $files?->remote() === null ? null : $files;
    }

    /** @return ?list<string> the copies written for a remote picture, null before the first try */
    private static function ready(string $path, int $mtime): ?array
    {
        $ready = self::remote()?->recall('image-variants.' . sha1($path . '|' . $mtime));

        return is_array($ready) ? array_values(array_filter($ready, 'is_string')) : null;
    }

    /** @param list<string> $written */
    private static function markReady(string $path, int $mtime, array $written): void
    {
        self::remote()?->keep('image-variants.' . sha1($path . '|' . $mtime), $written);
    }

    private static function root(): string
    {
        return rtrim(self::$public ?? BASE_PATH . 'public', '/\\') . '/';
    }

    public static function forget(): void
    {
        self::$facts = [];
    }
}
