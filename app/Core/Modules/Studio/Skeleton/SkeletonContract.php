<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Skeleton;

/**
 * Where a cleaned site template places the theme's parts, and whether the theme can live with that placement:
 * every `requires` group met, nothing placed twice, a part never next to the raw zone it already renders, ids unique.
 */
final class SkeletonContract
{
    private const DRAWING = '#<svg\b.*?</svg>#is';

    /**
     * `{{&name}}` as ComponentMarkup::clean leaves it in text, `&amp;` kept for names it does not restore.
     * Part names may carry `:` `.` `-`, which the template fill does not take.
     */
    public const PART = '/\{\{&(?:amp;)?\s*([a-z][a-z0-9_:.\-]*)\s*\}\}/';

    /** A start/end tag with its quoted attribute values, so a sigil inside a value is never taken as placed. */
    private const TAG = '/<(?:[^>"\']|"[^"]*"|\'[^\']*\')*>/';

    /** @return list<string> placed part names in document order (from {{&…}} in text positions of the CLEANED template) */
    public static function placed(string $clean): array
    {
        $text = (string) preg_replace(self::TAG, ' ', $clean);
        preg_match_all(self::PART, $text, $m);

        return array_values(array_map('strval', $m[1]));
    }

    /** null = ok, else a SkeletonRefused naming the first problem */
    public static function problem(string $clean, SkeletonSpec $spec): ?SkeletonRefused
    {
        // A form is sent to its block's address; the site template is no block.
        if (stripos($clean, '<form') !== false) {
            return new SkeletonRefused('a form works only inside a block', 'form');
        }

        $placeable = $spec->placeable();
        $placed = array_values(array_filter(self::placed($clean), static fn(string $name): bool => in_array(
            $name,
            $placeable,
            true,
        )));

        foreach (array_count_values($placed) as $name => $count) {
            if ($count > 1) {
                return new SkeletonRefused('part placed twice: ' . $name, 'twice', ['part' => (string) $name]);
            }
        }

        $conflict = self::conflict($placed, $spec);

        if ($conflict !== null) {
            [$part, $zone] = $conflict;

            return new SkeletonRefused(
                'part ' . $part . ' already renders zone ' . $zone . '; place one of them',
                'zone_conflict',
                ['part' => $part, 'zone' => $zone],
            );
        }

        $ids = self::ids((string) preg_replace(self::DRAWING, '', $clean));

        // Only ids the theme JS binds to: `id="main"` or `id="modals"` would shadow the theme's own element.
        foreach ($ids as $id) {
            if (!in_array($id, $spec->ids, true)) {
                return new SkeletonRefused('id not allowed by the theme: #' . $id, 'bad_id', ['id' => $id]);
            }
        }

        // A drawing names its own gradients and clips; it may not stand in for an element the theme binds to.
        preg_match_all(self::DRAWING, $clean, $drawings);

        foreach (self::ids(implode('', $drawings[0])) as $id) {
            if (in_array($id, $spec->ids, true)) {
                return new SkeletonRefused('id not allowed by the theme: #' . $id, 'bad_id', ['id' => $id]);
            }
        }

        foreach (array_count_values($ids) as $id => $count) {
            if ($count > 1) {
                return new SkeletonRefused('id used twice: #' . $id, 'twice', ['part' => '#' . $id]);
            }
        }

        $present = [
            ...$placed,
            ...self::kept($placed, $spec, $clean),
            ...array_map(static fn(string $id): string => '#' . $id, $ids),
        ];

        foreach ($spec->requires as $group) {
            if (array_intersect($group, $present) === []) {
                $text = implode(' | ', $group);

                return new SkeletonRefused('template must place ' . $text, 'requires', ['group' => $text]);
            }
        }

        return null;
    }

    /**
     * Theme parts to append: keep=true, not placed, none of their zones placed raw, and not stood in
     * for by the template's own element (an `#id` from a `requires` group naming the part) — appending
     * it then would print that id twice.
     *
     * @param list<string> $placed
     * @return list<string>
     */
    public static function kept(array $placed, SkeletonSpec $spec, string $clean = ''): array
    {
        $kept = [];
        $own = array_map(static fn(string $id): string => '#' . $id, self::ids($clean));

        foreach ($spec->parts as $name => $part) {
            if (
                !$part['keep']
                || in_array($name, $placed, true)
                || self::zonePlaced($part['zones'], $placed)
                || self::replaced((string) $name, $own, $spec)
            ) {
                continue;
            }

            $kept[] = (string) $name;
        }

        return $kept;
    }

    /**
     * @param list<string> $placed
     * @return array{0: string, 1: string}|null the part and the zone it clashes on
     */
    private static function conflict(array $placed, SkeletonSpec $spec): ?array
    {
        foreach ($placed as $name) {
            if (preg_match('/^zone:([^:]+)$/', $name, $m) === 1) {
                foreach (SkeletonSpec::REGIONS as $region) {
                    if (in_array($name . ':' . $region, $placed, true)) {
                        return [$name . ':' . $region, $m[1]];
                    }
                }
            }

            foreach ($spec->parts[$name]['zones'] ?? [] as $zone) {
                if (self::zonePlaced([$zone], $placed)) {
                    return [$name, $zone];
                }
            }
        }

        return null;
    }

    /**
     * @param list<string> $zones
     * @param list<string> $placed
     */
    private static function zonePlaced(array $zones, array $placed): bool
    {
        foreach ($placed as $name) {
            foreach ($zones as $zone) {
                if ($name === 'zone:' . $zone || str_starts_with($name, 'zone:' . $zone . ':')) {
                    return true;
                }
            }
        }

        return false;
    }

    /** @param list<string> $own `#id`s the template writes itself */
    private static function replaced(string $part, array $own, SkeletonSpec $spec): bool
    {
        foreach ($spec->requires as $group) {
            if (in_array($part, $group, true) && array_intersect($group, $own) !== []) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    private static function ids(string $clean): array
    {
        preg_match_all('/<[a-z][a-z0-9]*\b[^>]*?\sid="([^"]*)"/i', $clean, $m);

        return array_values(array_map(static fn(string $id): string => html_entity_decode($id), $m[1]));
    }
}
