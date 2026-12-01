<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Frame;

use Cycle\Database\DatabaseInterface;
use Flute\Core\Modules\Studio\Site\SiteLayers;

/**
 * The shape of the `frame` layer: the site brand, shared, and one set of frame values per theme
 * (`{brand: {...}, by_theme: {<theme>: {<key>: value}}}`). A layer written before frames were kept per theme
 * holds the values flat: they are the frame of the theme that was active then.
 */
final class FrameLayer
{
    /** Not a legal frame key ({@see FrameSchema::parse()}), so it never collides with one a theme declares. */
    public const THEMES = 'by_theme';

    public static function legacy(array|string $layer): bool
    {
        return is_array($layer) && !array_key_exists(self::THEMES, $layer) && self::flat($layer) !== [];
    }

    /**
     * The values one theme saved; a legacy layer gives its flat values to `$active` only.
     *
     * @return array<string, mixed>
     */
    public static function slice(array|string $layer, string $theme, string $active): array
    {
        if (!is_array($layer)) {
            return [];
        }

        if (!array_key_exists(self::THEMES, $layer)) {
            return $theme === $active ? self::flat($layer) : [];
        }

        $themes = is_array($layer[self::THEMES]) ? $layer[self::THEMES] : [];

        return is_array($themes[$theme] ?? null) ? $themes[$theme] : [];
    }

    /** The layer in today's shape; a legacy layer's values become `$active`'s. */
    public static function upgrade(array|string $layer, string $active): array
    {
        if (!is_array($layer)) {
            return [];
        }

        if (array_key_exists(self::THEMES, $layer)) {
            return $layer;
        }

        $out = array_intersect_key($layer, [FrameSchema::BRAND => true]);
        $values = self::flat($layer);

        if ($values !== []) {
            $out[self::THEMES] = [$active => $values];
        }

        return $out;
    }

    /** @param array<string, mixed> $values an empty set drops the theme's own frame: its theme.json defaults apply again */
    public static function with(array|string $layer, string $theme, array $values, string $active): array
    {
        $layer = self::upgrade($layer, $active);
        $themes = is_array($layer[self::THEMES] ?? null) ? $layer[self::THEMES] : [];

        if ($values === []) {
            unset($themes[$theme]);
        } else {
            $themes[$theme] = $values;
        }

        unset($layer[self::THEMES]);

        return $themes === [] ? $layer : $layer + [self::THEMES => $themes];
    }

    /**
     * Every theme value as `<theme>:<key>` (a legacy layer's keys bare), for counting what changed.
     *
     * @return array<string, mixed>
     */
    public static function values(array $layer): array
    {
        if (!array_key_exists(self::THEMES, $layer)) {
            return self::flat($layer);
        }

        $out = [];

        // @mago-expect analysis:mixed-assignment — stored layer is untyped JSON
        foreach (is_array($layer[self::THEMES]) ? $layer[self::THEMES] : [] as $theme => $values) {
            // @mago-expect analysis:mixed-assignment — stored layer is untyped JSON
            foreach (is_array($values) ? $values : [] as $key => $value) {
                $out[$theme . ':' . $key] = $value;
            }
        }

        return $out;
    }

    /** @return list<string> the themes whose own frame differs between two layers (a legacy layer counts for `$active`) */
    public static function changed(array|string $a, array|string $b, string $active): array
    {
        $a = self::upgrade($a, $active)[self::THEMES] ?? [];
        $b = self::upgrade($b, $active)[self::THEMES] ?? [];
        $a = is_array($a) ? $a : [];
        $b = is_array($b) ? $b : [];
        $changed = [];

        foreach (array_keys($a + $b) as $theme) {
            if (( $a[$theme] ?? [] ) != ( $b[$theme] ?? [] )) {
                $changed[] = (string) $theme;
            }
        }

        return $changed;
    }

    /**
     * Rewrites a stored legacy `frame` row (draft and live copy) into today's shape; revisions stay, so nothing turns dirty.
     *
     * @return bool whether the row was rewritten
     * @mago-ignore analysis:invalid-method-access,mixed-method-access,mixed-assignment,non-existent-class-like
     */
    public static function migrate(DatabaseInterface $db, string $active): bool
    {
        $row = $db
            ->select('draft', 'published')
            ->from(SiteLayers::TABLE)
            ->where('layer', FrameEditor::LAYER)
            ->run()
            ->fetch();

        if (!is_array($row)) {
            return false;
        }

        $changes = [];

        foreach (['draft', 'published'] as $column) {
            $value = is_string($row[$column] ?? null) ? json_decode($row[$column], true) : null;

            if (is_array($value) && self::legacy($value)) {
                $changes[$column] = (string) json_encode(
                    self::upgrade($value, $active),
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
                );
            }
        }

        if ($changes !== []) {
            $db->update(SiteLayers::TABLE, $changes, ['layer' => FrameEditor::LAYER])->run();
        }

        return $changes !== [];
    }

    /** @return array<string, mixed> */
    private static function flat(array $layer): array
    {
        unset($layer[FrameSchema::BRAND], $layer[self::THEMES]);

        return $layer;
    }
}
