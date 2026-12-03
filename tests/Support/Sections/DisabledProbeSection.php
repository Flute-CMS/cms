<?php

namespace Flute\Tests\Support\Sections;

use Flute\Core\Modules\Sections\Fields\Field;
use Flute\Core\Modules\Sections\Sections\DataPolicy;
use Flute\Core\Modules\Sections\Sections\Section;
use Flute\Core\Modules\Sections\Sections\SectionContext;
use Flute\Core\Modules\Sections\Sections\SectionMeta;

/** Probe-секция с editorMode=disabled: превью без данных вообще. */
final class DisabledProbeSection extends Section
{
    public static int $calls = 0;

    public static function key(): string
    {
        return 'disabled-probe';
    }

    public static function meta(): SectionMeta
    {
        return new SectionMeta('x', 'x', 'content', new DataPolicy(editorMode: DataPolicy::EDITOR_DISABLED, ttl: 60));
    }

    public static function fields(): array
    {
        return [Field::text('title')];
    }

    public static function view(): string
    {
        return 'sectest::probe';
    }

    public function data(array $settings, SectionContext $ctx): array
    {
        self::$calls++;

        return ['marker' => 'real-live'];
    }
}
