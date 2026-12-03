<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Sections\Catalog;

use Flute\Core\Modules\Sections\Fields\Field;
use Flute\Core\Modules\Sections\Recipe\AxisSchema;

/**
 * One number with a caption: online players, servers, days of uptime.
 */
final class StatSection extends BuiltinSection
{
    protected const ICON = 'sl.linear.chart-2';

    protected const CATEGORY = 'content';

    public static function key(): string
    {
        return 'ui.stat';
    }

    public static function fields(): array
    {
        return [
            Field::text('value')->required()->max(24)->default('—'),
            Field::text('label')->max(60),
            Field::icon('icon'),
        ];
    }

    public static function variants(): array
    {
        return ['default', 'tile', 'strip'];
    }

    public static function axes(): array
    {
        return AxisSchema::only(AxisSchema::ALIGN, AxisSchema::SURFACE, AxisSchema::RADIUS);
    }
}
