<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Logs\Support;

use Flute\Core\Modules\Studio\Frame\FrameSchema;

/**
 * A Studio publish row names the themes whose header and footer it took live (`frame_themes` of its payload),
 * by title; a theme removed since keeps its key.
 */
final class PublishedFrames
{
    public const ACTION = 'studio.publish';

    /** @param array<string, mixed> $meta */
    public static function detail(string $action, array $meta): string
    {
        $keys = $action === self::ACTION && is_array($meta['frame_themes'] ?? null) ? $meta['frame_themes'] : [];
        $names = [];

        foreach ($keys as $key) {
            if (is_string($key) && $key !== '') {
                $names[] = app(FrameSchema::class)->name($key);
            }
        }

        return $names === [] ? '' : __('admin-journal.frame_themes', ['themes' => implode(', ', $names)]);
    }
}
