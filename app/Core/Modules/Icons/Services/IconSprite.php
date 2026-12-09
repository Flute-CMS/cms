<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Icons\Services;

use Throwable;

/**
 * Icons drawn as `<svg …><use href="sprite.svg?v=…#id"/></svg>`: the shapes live once in a versioned file the
 * browser keeps, not in every copy on every page (a rules page carried 412 of them, half its gzipped HTML).
 *
 * The sprite holds every icon the site has drawn, one file for the site and one for the admin. It only grows: a
 * page drawn against an older version still finds its symbols in the newer file, so the version in a cached page,
 * a morphed fragment or a worker's memo never points at a missing shape.
 */
final class IconSprite
{
    // Not assets/icons/: archives up to 2.0.2 shipped a sprite and its .br there, which the server kept sending.
    private const DIR = 'assets/sprites/';

    /** @var array<string, array{version: string, ids: array<string, true>}> */
    private static array $loaded = [];

    /** The sprite this request draws into. */
    public static function context(): string
    {
        return function_exists('is_admin_path') && is_admin_path() ? 'admin' : 'main';
    }

    /**
     * The same icon, its shape moved to the sprite. Markup it cannot split (no root `<svg>`, already a `<use>`)
     * is returned as it came.
     */
    public static function reference(string $svg): string
    {
        if (
            preg_match('/^\s*(<svg\b[^>]*>)(.*)<\/svg>\s*$/is', $svg, $parts) !== 1
            || stripos($parts[2], '<use') !== false
        ) {
            return $svg;
        }

        $viewBox = preg_match('/\bviewBox="([^"]*)"/i', $parts[1], $box) === 1 ? $box[1] : '';
        $inner = trim($parts[2]);
        if ($inner === '') {
            return $svg;
        }

        $context = self::context();
        $id = 'i' . substr(md5($viewBox . "\0" . $inner), 0, 12);

        try {
            $version = self::ensure($context, $id, $viewBox, $inner);
        } catch (Throwable) {
            return $svg;
        }

        $href = url(self::DIR . $context . '.svg') . '?v=' . $version . '#' . $id;

        return $parts[1] . '<use href="' . htmlspecialchars($href, ENT_QUOTES) . '"/></svg>';
    }

    /** @return string version of a sprite that holds `$id` */
    private static function ensure(string $context, string $id, string $viewBox, string $inner): string
    {
        $state = self::$loaded[$context] ??= self::read($context);
        if (isset($state['ids'][$id])) {
            return $state['version'];
        }

        // Another process may have added it already, or adds others now: merge under one lock.
        $registry = self::registryFile($context);
        @mkdir(dirname($registry), 0o775, true);
        $lock = fopen($registry . '.lock', 'c');
        if ($lock === false || !flock($lock, LOCK_EX)) {
            throw new \RuntimeException('Icon sprite is locked');
        }

        try {
            $symbols = self::symbols($context);
            $symbols[$id] ??= ['viewBox' => $viewBox, 'inner' => $inner];

            $sprite = self::compose($symbols);
            $file = self::spriteFile($context);
            @mkdir(dirname($file), 0o775, true);
            self::write($file, $sprite);
            \Flute\Core\Template\Precompressed::write($file, $sprite);
            self::write($registry, (string) json_encode($symbols, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            foreach (['', '.br'] as $suffix) {
                @unlink(BASE_PATH . 'public/assets/icons/sprite-' . $context . '.svg' . $suffix);
            }
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }

        return ( self::$loaded[$context] = self::read($context) )['version'];
    }

    /** @return array{version: string, ids: array<string, true>} */
    private static function read(string $context): array
    {
        $symbols = self::symbols($context);
        $file = self::spriteFile($context);
        clearstatcache(true, $file);

        // A deploy puts the sprite it ships over the grown one while the registry stays; the next icon rebuilds it.
        $sprite = self::compose($symbols);
        if (@filesize($file) !== strlen($sprite)) {
            return ['version' => '', 'ids' => []];
        }

        // The URL is cached for a year: it follows the file's bytes, so a browser that kept other bytes under it asks again.
        return [
            'version' => substr(md5($sprite), 0, 12),
            'ids' => array_fill_keys(array_keys($symbols), true),
        ];
    }

    /** @return array<string, array{viewBox: string, inner: string}> */
    private static function symbols(string $context): array
    {
        $raw = @file_get_contents(self::registryFile($context));
        $symbols = is_string($raw) ? json_decode($raw, true) : null;

        return is_array($symbols) ? $symbols : [];
    }

    /** @param array<string, array{viewBox: string, inner: string}> $symbols */
    private static function compose(array $symbols): string
    {
        $sprite = '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink">';
        foreach ($symbols as $key => $symbol) {
            $sprite .=
                '<symbol id="'
                . $key
                . '"'
                . (
                    $symbol['viewBox'] !== ''
                        ? ' viewBox="' . htmlspecialchars($symbol['viewBox'], ENT_QUOTES) . '"'
                        : ''
                )
                . '>'
                . $symbol['inner']
                . '</symbol>';
        }

        return $sprite . '</svg>';
    }

    private static function spriteFile(string $context): string
    {
        return BASE_PATH . 'public/' . self::DIR . $context . '.svg';
    }

    private static function registryFile(string $context): string
    {
        return BASE_PATH . 'storage/app/icon-sprite/sprite-' . $context . '.json';
    }

    private static function write(string $file, string $content): void
    {
        $tmp = $file . '.' . getmypid() . '.tmp';
        if (@file_put_contents($tmp, $content) === false || !@rename($tmp, $file)) {
            @unlink($tmp);

            throw new \RuntimeException('Cannot write ' . $file);
        }
    }
}
