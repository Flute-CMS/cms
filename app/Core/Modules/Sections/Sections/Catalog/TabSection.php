<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Sections\Catalog;

use Flute\Core\Modules\Sections\Fields\Field;
use Flute\Core\Modules\Sections\Recipe\AxisSchema;

/**
 * One tab. Only layout.tabs may hold it; the palette does not offer it standalone.
 */
final class TabSection extends BuiltinSection
{
    protected const ICON = 'sl.linear.file';

    protected const CATEGORY = 'layout';

    public static function key(): string
    {
        return 'layout.tab';
    }

    public static function fields(): array
    {
        return [
            Field::text('label')->max(60),
            Field::icon('icon'),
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
