<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Sections;

use Flute\Core\Modules\Sections\Document\DocumentNormalizer;

/**
 * The document a zone starts from, shipped by whoever declared the zone (a theme's
 * `zones/<key>.json`). Normalized once like a stored document, so the public render
 * and the row Studio later persists agree; rendered as-is until Studio writes it.
 */
final class ZoneSeeds
{
    /** @var array<string, string> */
    private static array $files = [];

    /** @var array<string, array{0: int, 1: ?array}> mtime → normalized document */
    private static array $docs = [];

    public static function register(string $key, string $file): void
    {
        self::$files[$key] = $file;
        unset(self::$docs[$key]);
    }

    public static function of(string $key): ?array
    {
        $file = self::$files[$key] ?? null;

        if ($file === null) {
            return null;
        }

        // Long-running workers keep this cache: a theme update must still reach the zone.
        clearstatcache(true, $file);
        $stamp = is_file($file) ? (int) filemtime($file) : -1;

        if (( self::$docs[$key][0] ?? null ) !== $stamp) {
            self::$docs[$key] = [$stamp, self::load($key, $file)];
        }

        return self::$docs[$key][1];
    }

    /** A broken seed costs the zone its content, never the page or the editor. */
    private static function load(string $key, string $file): ?array
    {
        $doc = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

        try {
            if (!is_array($doc) || !is_array($doc['sections'] ?? null)) {
                throw new \UnexpectedValueException('not a section document');
            }

            return app(DocumentNormalizer::class)->normalizeZone($doc);
        } catch (\Throwable $e) {
            logs('sections')->warning('sections.zone_seed_invalid', ['key' => $key, 'error' => $e->getMessage()]);

            return null;
        }
    }
}
