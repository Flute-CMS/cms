<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Sections\Catalog;

use Flute\Core\Modules\Sections\Fields\Field;
use Flute\Core\Modules\Sections\Recipe\AxisSchema;

final class PanelSection extends BuiltinSection
{
    protected const ICON = 'sl.linear.alt-arrow-down';

    protected const CATEGORY = 'layout';

    public static function key(): string
    {
        return 'layout.panel';
    }

    public static function fields(): array
    {
        return [
            Field::text('label')->max(80),
            Field::toggle('open'),
        ];
    }

    public static function standalone(): bool
    {
        return false;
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
        return AxisSchema::only(AxisSchema::ALIGN);
    }
}
