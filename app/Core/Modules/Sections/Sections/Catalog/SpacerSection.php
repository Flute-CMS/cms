<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Sections\Catalog;

use Flute\Core\Modules\Sections\Fields\Field;

/**
 * Deliberate empty space — the alternative is custom CSS for one gap.
 */
final class SpacerSection extends BuiltinSection
{
    protected const ICON = 'sl.linear.align-vertical-spacing';

    protected const CATEGORY = 'content';

    public static function key(): string
    {
        return 'ui.spacer';
    }

    public static function fields(): array
    {
        return [
            Field::select('size')->options(['s' => 's', 'm' => 'm', 'l' => 'l', 'xl' => 'xl'])->default('m'),
        ];
    }

    public static function axes(): array
    {
        return [];
    }
}
