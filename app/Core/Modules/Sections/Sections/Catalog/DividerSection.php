<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Sections\Catalog;

use Flute\Core\Modules\Sections\Recipe\AxisSchema;

/**
 * Separator between groups of nodes.
 */
final class DividerSection extends BuiltinSection
{
    protected const ICON = 'sl.linear.routing';

    protected const CATEGORY = 'content';

    public static function key(): string
    {
        return 'ui.divider';
    }

    public static function axes(): array
    {
        return AxisSchema::only(AxisSchema::WIDTH, AxisSchema::RHYTHM, AxisSchema::DIVIDER);
    }
}
