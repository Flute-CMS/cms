<?php

declare(strict_types = 1);

namespace Flute\Core\Servers;

use Flute\Core\Support\IconPacks\IconPackManifest;

/**
 * The `pack.json` of a rank set: the shared icon-pack fields plus point
 * thresholds, the `numeric` style and its colour tiers. Anything off — a
 * colour that is not `#rrggbb`, points going down — refuses the whole manifest.
 */
final class RankPackManifest
{
    public const FILE = IconPackManifest::FILE;

    public const FORMATS = IconPackManifest::FORMATS;

    /** @return array<string, mixed>|null the manifest in its stored shape, null when refused */
    public static function parse(string $json): ?array
    {
        $raw = IconPackManifest::decode($json);

        if ($raw === null) {
            return null;
        }

        $style = $raw['style'] ?? 'images';
        $format = $raw['format'] ?? null;
        $name = IconPackManifest::text($raw['name'] ?? null);
        $floor = 0;
        $ranks = IconPackManifest::items($raw['ranks'] ?? [], is_string($format) ? $format : '', static function (
            array $rank,
            array $item,
        ) use (&$floor): ?array {
            $points = $rank['min_points'] ?? null;

            if ($points !== null && ( !is_int($points) || $points < $floor )) {
                return null;
            }

            $floor = $points ?? $floor;

            // `unranked`: a picture of having no rank yet (or no more), not a step of the ladder a site may show.
            return (
                $item
                + ['min_points' => $points]
                + ( ( $rank['unranked'] ?? false ) === true ? ['unranked' => true] : [] )
            );
        });
        $tiers = self::tiers($raw['tiers'] ?? []);
        $meta = IconPackManifest::meta($raw);

        if (
            $name === null
            || $ranks === null
            || $tiers === null
            || $meta === null
            || !in_array($style, ['images', 'numeric'], true)
            || ( $style === 'numeric' ? $tiers === [] : $ranks === [] || !IconPackManifest::isFormat($format) )
        ) {
            return null;
        }

        $out = ['name' => $name, 'style' => $style, 'ranks' => $ranks, 'tiers' => $tiers];

        if ($style === 'images') {
            $out['format'] = $format;
        }

        return $out + $meta;
    }

    /** @return list<array{from: int, to: int, color: string}>|null */
    private static function tiers(mixed $raw): ?array
    {
        if (!is_array($raw) || !array_is_list($raw) || count($raw) > IconPackManifest::MAX_ITEMS) {
            return null;
        }

        $out = [];

        foreach ($raw as $tier) {
            $from = $tier['from'] ?? null;
            $to = $tier['to'] ?? null;
            $color = $tier['color'] ?? null;

            if (
                !is_int($from)
                || !is_int($to)
                || $to < $from
                || !is_string($color)
                || preg_match('/^#[0-9a-fA-F]{6}$/', $color) !== 1
            ) {
                return null;
            }

            $out[] = ['from' => $from, 'to' => $to, 'color' => strtolower($color)];
        }

        return $out;
    }
}
