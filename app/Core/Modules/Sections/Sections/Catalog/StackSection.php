<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Sections\Catalog;

use Flute\Core\Modules\Sections\Fields\Field;
use Flute\Core\Modules\Sections\Recipe\AxisSchema;

/**
 * Vertical stack: the usual content of a row column.
 */
final class StackSection extends BuiltinSection
{
    protected const ICON = 'sl.linear.widget-add';

    protected const CATEGORY = 'layout';

    public static function key(): string
    {
        return 'layout.stack';
    }

    public static function fields(): array
    {
        return [
            Field::select('gap')->options(['none' => 'none', 'sm' => 'sm', 'md' => 'md', 'lg' => 'lg'])->default('md'),
            Field::select('align')
                ->options(['start' => 'start', 'center' => 'center', 'stretch' => 'stretch'])
                ->default('stretch'),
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

    public static function axes(): array
    {
        return AxisSchema::without(AxisSchema::MEDIA, AxisSchema::TITLE_SCALE);
    }
}
