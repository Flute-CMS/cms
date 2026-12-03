<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Sections\Catalog;

use Flute\Core\Modules\Sections\Fields\Field;
use Flute\Core\Modules\Sections\Recipe\AxisSchema;
use Flute\Core\Modules\Sections\Sections\DataPolicy;
use Flute\Core\Modules\Sections\Sections\Section;
use Flute\Core\Modules\Sections\Sections\SectionMeta;

final class RichTextSection extends Section
{
    use DefaultTemplate;

    public static function key(): string
    {
        return 'rich-text';
    }

    public static function meta(): SectionMeta
    {
        return new SectionMeta(
            label: 'sections.catalog.rich_text.label',
            icon: 'sl.linear.document-text',
            category: 'content',
            dataPolicy: DataPolicy::none(),
        );
    }

    public static function starter(): array
    {
        return ['content' => self::starterText('rich_text.content')];
    }

    public static function fields(): array
    {
        return [
            Field::richtext('content')->required()->max(20000)->default('<p>Text</p>'),
        ];
    }

    public static function axes(): array
    {
        return AxisSchema::without(AxisSchema::MEDIA, AxisSchema::RADIUS, AxisSchema::TITLE_SCALE);
    }

    public static function view(): string
    {
        return 'sections::sections.rich-text';
    }

    /** Rich text is sanitized on write (SettingsValidator), so it is placed raw like the Blade view does. */
    public static function parts(array $settings, array $data, array $children): array
    {
        return ['content' => is_string($settings['content'] ?? null) ? $settings['content'] : ''];
    }
}
