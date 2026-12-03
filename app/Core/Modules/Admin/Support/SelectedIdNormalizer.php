<?php

declare(strict_types = 1);

namespace Flute\Admin\Support;

/**
 * Strict bulk-action id contract: scalar, /^[1-9][0-9]*$/ after trimming, de-duplicated, re-indexed; anything else is dropped.
 * @see \Flute\Admin\Packages\Pages\Handlers\BulkDeletePagesAction (original home of this rule)
 */
final class SelectedIdNormalizer
{
    /**
     * @return list<int>
     */
    public static function normalize(mixed $selected): array
    {
        if (!is_array($selected)) {
            return [];
        }

        $ids = [];
        foreach ($selected as $id) {
            if (!is_scalar($id)) {
                continue;
            }

            $id = trim((string) $id);
            if (preg_match('/^[1-9][0-9]*$/', $id) !== 1) {
                continue;
            }

            $ids[] = (int) $id;
        }

        return array_values(array_unique($ids));
    }
}
