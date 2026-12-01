<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Sections\Catalog;

use Flute\Core\Modules\Sections\Fields\Field;
use Flute\Core\Modules\Sections\Recipe\AxisSchema;

/**
 * Auto-fit card grid: column count follows the container width, not the viewport.
 */
final class GridSection extends BuiltinSection
{
    protected const ICON = 'sl.linear.widget';

    protected const CATEGORY = 'layout';

    public static function key(): string
    {
        return 'layout.grid';
    }

    public static function fields(): array
    {
        return [
            Field::select('min')
                ->options(['14' => '14rem', '18' => '18rem', '22' => '22rem', '26' => '26rem'])
                ->default('18'),
            Field::select('gap')->options(['none' => 'none', 'sm' => 'sm', 'md' => 'md', 'lg' => 'lg'])->default('md'),
        ];
    }

    public static function accepts(): array
    {
        return ['*'];
    }

    public static function maxChildren(): ?int
    {
        return 24;
    }

    public static function axes(): array
    {
        return AxisSchema::without(AxisSchema::MEDIA, AxisSchema::TITLE_SCALE);
    }
}
