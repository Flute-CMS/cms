<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Sections\Catalog;

use Flute\Core\Modules\Sections\Fields\Field;
use Flute\Core\Modules\Sections\Recipe\AxisSchema;
use Flute\Core\Modules\Sections\Sections\BlockModel;

/**
 * Heading primitive: without it a column can hold no text at all.
 */
final class HeadingSection extends BuiltinSection
{
    protected const ICON = 'tb.outline.heading';

    protected const CATEGORY = 'content';

    public static function key(): string
    {
        return 'ui.heading';
    }

    public static function starter(): array
    {
        return ['text' => self::starterText('heading.text')];
    }

    public static function fields(): array
    {
        return [
            Field::text('text')->required()->max(160)->default('Heading'),
            Field::select('level')->options(['h2' => 'h2', 'h3' => 'h3', 'h4' => 'h4'])->default('h2'),
        ];
    }

    public static function axes(): array
    {
        return AxisSchema::only(AxisSchema::ALIGN, AxisSchema::TITLE_SCALE, AxisSchema::RHYTHM);
    }

    public static function model(array $settings, array $data): array
    {
        $level = $settings['level'] ?? 'h2';
        $level = in_array($level, ['h2', 'h3', 'h4'], true) ? $level : 'h2';

        return BlockModel::flatten([
            'is_h2' => $level === 'h2',
            'is_h3' => $level === 'h3',
            'is_h4' => $level === 'h4',
        ] + $settings);
    }
}
