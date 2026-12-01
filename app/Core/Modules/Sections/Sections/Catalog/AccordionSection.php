<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Sections\Catalog;

use Flute\Core\Modules\Sections\Fields\Field;
use Flute\Core\Modules\Sections\Recipe\AxisSchema;

final class AccordionSection extends BuiltinSection
{
    protected const ICON = 'tb.outline.playlist-add';

    protected const CATEGORY = 'layout';

    public static function key(): string
    {
        return 'layout.accordion';
    }

    public static function fields(): array
    {
        return [
            Field::toggle('multiple'),
        ];
    }

    public static function accepts(): array
    {
        return ['layout.panel'];
    }

    public static function maxChildren(): ?int
    {
        return 12;
    }

    public static function axes(): array
    {
        return AxisSchema::only(AxisSchema::WIDTH, AxisSchema::RHYTHM, AxisSchema::SURFACE, AxisSchema::RADIUS);
    }
}
