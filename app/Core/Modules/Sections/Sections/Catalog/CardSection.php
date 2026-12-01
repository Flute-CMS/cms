<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Sections\Catalog;

use Flute\Core\Modules\Sections\Fields\Field;
use Flute\Core\Modules\Sections\Recipe\AxisSchema;

/**
 * Surface: padding, radius and background around whatever is nested in it.
 */
final class CardSection extends BuiltinSection
{
    protected const ICON = 'sl.linear.layers-minimalistic';

    protected const CATEGORY = 'layout';

    public static function key(): string
    {
        return 'layout.card';
    }

    public static function fields(): array
    {
        return [
            Field::select('pad')->options(['sm' => 'sm', 'md' => 'md', 'lg' => 'lg'])->default('md'),
            Field::link('href'),
        ];
    }

    public static function accepts(): array
    {
        return ['*'];
    }

    public static function maxChildren(): ?int
    {
        return 8;
    }

    public static function axes(): array
    {
        return AxisSchema::only(AxisSchema::SURFACE, AxisSchema::RADIUS, AxisSchema::ALIGN, AxisSchema::EFFECT);
    }
}
