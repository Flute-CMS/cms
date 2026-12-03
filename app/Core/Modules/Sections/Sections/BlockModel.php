<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Sections;

/** What a logic-less template can read: scalars and lists of scalar rows (rows may hold one more list level). */
final class BlockModel
{
    public static function flatten(array $values, int $depth = 0): array
    {
        $out = [];

        foreach ($values as $key => $value) {
            if (is_bool($value)) {
                $out[$key] = $value ? '1' : '';
            } elseif (is_scalar($value)) {
                $out[$key] = $value;
            } elseif (is_array($value) && array_is_list($value) && $depth < 2) {
                $rows = array_values(array_filter($value, 'is_array'));
                $out[$key] = array_map(static fn(array $row): array => self::flatten($row, $depth + 1), $rows);
            }
        }

        return $out;
    }
}
