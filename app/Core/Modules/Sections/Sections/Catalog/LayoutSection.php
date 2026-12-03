<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Sections\Catalog;

use Flute\Core\Modules\Sections\Fields\Field;

/**
 * Semantic wrapper: background, width and rhythm for a group of nodes.
 */
final class LayoutSection extends BuiltinSection
{
    protected const ICON = 'tb.outline.layout-rows';

    protected const CATEGORY = 'layout';

    public static function key(): string
    {
        return 'layout.section';
    }

    public static function fields(): array
    {
        return [
            Field::text('eyebrow')->max(40),
            Field::text('title')->max(120),
            Field::textarea('subtitle')->max(300),
            Field::text('anchor')->max(40)->literal(),
            Field::image('image'),
        ];
    }

    public static function accepts(): array
    {
        return ['*'];
    }

    public static function maxChildren(): ?int
    {
        return 12;
    }
}
