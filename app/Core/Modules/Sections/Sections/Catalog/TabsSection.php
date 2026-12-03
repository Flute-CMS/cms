<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Sections\Catalog;

use Flute\Core\Modules\Sections\Recipe\AxisSchema;

/**
 * Tabs. Children are tabs and nothing else — the label belongs to the child.
 */
final class TabsSection extends BuiltinSection
{
    protected const ICON = 'sl.linear.window-frame';

    protected const CATEGORY = 'layout';

    public static function key(): string
    {
        return 'layout.tabs';
    }

    public static function accepts(): array
    {
        return ['layout.tab'];
    }

    public static function maxChildren(): ?int
    {
        return 8;
    }

    public static function variants(): array
    {
        return ['default', 'pill', 'card'];
    }

    public static function axes(): array
    {
        return AxisSchema::only(AxisSchema::WIDTH, AxisSchema::RHYTHM, AxisSchema::SURFACE, AxisSchema::RADIUS);
    }
}
