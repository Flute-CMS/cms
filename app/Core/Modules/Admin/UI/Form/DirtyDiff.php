<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Form;

/**
 * Server-side source of truth for dirty fields: the client _dirty[] hint is advisory and re-verified here.
 */
final class DirtyDiff
{
    /**
     * Keys present in only one side are also reported as dirty.
     *
     * @param array<string, mixed> $initial
     * @param array<string, mixed> $current
     * @return string[]
     */
    public static function between(array $initial, array $current): array
    {
        $initial = self::normalize($initial);
        $current = self::normalize($current);

        $dirty = [];

        foreach ($current as $key => $value) {
            if (!array_key_exists($key, $initial) || $initial[$key] !== $value) {
                $dirty[] = $key;
            }
        }

        foreach ($initial as $key => $value) {
            if (!array_key_exists($key, $current)) {
                $dirty[] = $key;
            }
        }

        sort($dirty);

        return array_values(array_unique($dirty));
    }

    /**
     * @param array<string, mixed> $current
     * @param string[]             $dirtyKeys
     * @return array<string, mixed>
     */
    public static function onlyDirty(array $current, array $dirtyKeys): array
    {
        $allowed = array_flip($dirtyKeys);

        return array_intersect_key($current, $allowed);
    }

    public static function isDirty(array $initial, array $current): bool
    {
        return self::between(self::stringKeyArray($initial), self::stringKeyArray($current)) !== [];
    }

    /**
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    private static function normalize(array $values): array
    {
        foreach ($values as $key => $value) {
            if (is_array($value)) {
                $values[$key] = self::normalize(self::stringKeyArray($value));
            } elseif (is_string($value)) {
                $values[$key] = trim($value);
            }
        }

        return $values;
    }

    /**
     * @param array<array-key, mixed> $values
     * @return array<string, mixed>
     */
    private static function stringKeyArray(array $values): array
    {
        $out = [];

        foreach ($values as $key => $value) {
            $out[(string) $key] = $value;
        }

        return $out;
    }
}
