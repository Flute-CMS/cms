<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Sections\Catalog;

use Flute\Core\Modules\Sections\Fields\Field;
use Flute\Core\Modules\Sections\Recipe\AxisSchema;

/**
 * Rich text primitive; sanitized on write by SettingsValidator.
 */
final class TextSection extends BuiltinSection
{
    protected const ICON = 'tb.outline.align-left';

    protected const CATEGORY = 'content';

    public static function key(): string
    {
        return 'ui.text';
    }

    public static function fields(): array
    {
        return [
            Field::richtext('body')->max(6000),
        ];
    }

    public static function axes(): array
    {
        return AxisSchema::only(AxisSchema::ALIGN, AxisSchema::WIDTH, AxisSchema::RHYTHM);
    }

    /** Sanitized on write, so placed raw like the Blade view does. */
    public static function parts(array $settings, array $data, array $children): array
    {
        return ['body' => is_string($settings['body'] ?? null) ? $settings['body'] : ''];
    }
}
