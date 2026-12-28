<?php

declare(strict_types = 1);

namespace Flute\Core\Services;

/**
 * Profile-effect layers: each layer is an animated image placed on a
 * 450px-wide reference card (x/y/w/h), stacked by `z`, shown at `start` ms for
 * `duration` ms; a `loop` layer repeats after `loop_delay` ms (0 = keeps looping).
 *
 * {@see parse()} validates a pack's `effect.json` layer list: files must be
 * relative paths inside the pack folder (one sub-folder at most, raster only) and
 * every number is clamped to sane bounds. Anything malformed rejects the whole
 * list — the effect then falls back to its single image.
 */
final class ProfileEffectLayers
{
    public const CARD_WIDTH = 450;

    private const MAX_LAYERS = 12;

    private const FILE = '#^[A-Za-z0-9][A-Za-z0-9_-]*(/[A-Za-z0-9_-]+)?\.(png|apng|webp|gif|jpe?g)$#';

    /** @var array<string, array{int, int}> */
    private const BOUNDS = [
        'start' => [0, 600_000],
        'duration' => [0, 600_000],
        'loop_delay' => [0, 600_000],
        'z' => [0, 10_000],
        'x' => [-2_000, 2_000],
        'y' => [-2_000, 2_000],
        'w' => [1, 2_000],
        'h' => [1, 4_000],
    ];

    /**
     * @param mixed  $raw     decoded `layers` array from effect.json
     * @param string $packRel pack folder relative to public/ (e.g. assets/img/effects)
     *
     * @return list<array{src: string, loop: bool, start: int, duration: int, loop_delay: int, z: int, x: int, y: int, w: int, h: int}>|null
     */
    public static function parse(mixed $raw, string $packRel): ?array
    {
        if (!is_array($raw) || $raw === [] || count($raw) > self::MAX_LAYERS || !array_is_list($raw)) {
            return null;
        }

        $out = [];
        foreach ($raw as $layer) {
            $file = is_array($layer) ? $layer['file'] ?? null : null;
            if (!is_string($file) || !preg_match(self::FILE, $file)) {
                return null;
            }

            foreach (array_keys(self::BOUNDS) as $key) {
                $value = $layer[$key] ?? null;
                if ($value !== null && !is_int($value) && !( is_float($value) && is_finite($value) )) {
                    return null;
                }
            }

            $out[] = [
                'src' => rtrim($packRel, '/') . '/' . $file,
                'loop' => (bool) ( $layer['loop'] ?? false ),
                'start' => self::bound($layer, 'start', 0),
                'duration' => self::bound($layer, 'duration', 0),
                'loop_delay' => self::bound($layer, 'loop_delay', 0),
                'z' => self::bound($layer, 'z', 100 + count($out)),
                'x' => self::bound($layer, 'x', 0),
                'y' => self::bound($layer, 'y', 0),
                'w' => self::bound($layer, 'w', self::CARD_WIDTH),
                'h' => self::bound($layer, 'h', 880),
            ];
        }

        usort($out, static fn(array $a, array $b): int => $a['z'] <=> $b['z']);

        return $out;
    }

    /** @param array<array-key, mixed> $layer */
    private static function bound(array $layer, string $key, int $default): int
    {
        [$min, $max] = self::BOUNDS[$key];

        return max($min, min($max, (int) ( $layer[$key] ?? $default )));
    }

    /**
     * Client spec: stored layers with asset URLs, or one looping layer for a
     * single-image effect.
     *
     * @param list<array<string, mixed>>|null $layers
     *
     * @return list<array<string, int|bool|string>>
     */
    public static function spec(?array $layers, string $imageUrl): array
    {
        if ($layers === null || $layers === []) {
            return [[
                'src' => $imageUrl,
                'loop' => true,
                'start' => 0,
                'duration' => 0,
                'loop_delay' => 0,
                'z' => 100,
                'x' => 0,
                'y' => 0,
                'w' => self::CARD_WIDTH,
            ]];
        }

        return array_map(static fn(array $l): array => [
            'src' => (string) asset((string) $l['src']),
            'loop' => (bool) $l['loop'],
            'start' => (int) $l['start'],
            'duration' => (int) $l['duration'],
            'loop_delay' => (int) $l['loop_delay'],
            'z' => (int) $l['z'],
            'x' => (int) $l['x'],
            'y' => (int) $l['y'],
            'w' => (int) $l['w'],
        ], $layers);
    }
}
