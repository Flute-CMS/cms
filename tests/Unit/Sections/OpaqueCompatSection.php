<?php

namespace Flute\Tests\Unit\Sections;

use Flute\Core\Modules\Sections\Sections\DataPolicy;
use Flute\Core\Modules\Sections\Sections\Section;
use Flute\Core\Modules\Sections\Sections\SectionMeta;

/**
 * Opaque section: its settings belong to the converter and have no field schema; the normalizer keeps the payload as is.
 */
final class OpaqueCompatSection extends Section
{
    public static function key(): string
    {
        return 'legacy-widget';
    }

    public static function meta(): SectionMeta
    {
        return new SectionMeta('sections.legacy_widget', 'sl.linear.box', 'legacy', DataPolicy::none());
    }

    public static function fields(): array
    {
        return [];
    }

    public static function view(): string
    {
        return 'sections::sections.legacy-widget';
    }

    public static function opaqueSettings(): bool
    {
        return true;
    }
}
