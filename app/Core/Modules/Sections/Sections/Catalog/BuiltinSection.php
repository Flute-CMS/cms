<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Sections\Catalog;

use Flute\Core\Modules\Sections\Sections\DataPolicy;
use Flute\Core\Modules\Sections\Sections\Section;
use Flute\Core\Modules\Sections\Sections\SectionMeta;

/**
 * Shared scaffolding for the built-in catalog: label key, view name
 * and data policy all follow from key(), so a container or a primitive declares
 * only what actually makes it different.
 */
abstract class BuiltinSection extends Section
{
    use DefaultTemplate;

    protected const ICON = 'tb.outline.square';

    protected const CATEGORY = 'layout';

    public static function meta(): SectionMeta
    {
        return new SectionMeta(
            label: 'sections.catalog.' . self::slug('_') . '.label',
            icon: static::ICON,
            category: static::CATEGORY,
            dataPolicy: DataPolicy::none(),
        );
    }

    public static function fields(): array
    {
        return [];
    }

    public static function view(): string
    {
        return 'sections::sections.' . self::slug('-');
    }

    private static function slug(string $separator): string
    {
        return str_replace(['.', '-', '_'], $separator, static::key());
    }
}
