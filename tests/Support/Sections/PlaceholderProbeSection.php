<?php

namespace Flute\Tests\Support\Sections;

use Flute\Core\Modules\Sections\Fields\Field;
use Flute\Core\Modules\Sections\Sections\DataPolicy;
use Flute\Core\Modules\Sections\Sections\Section;
use Flute\Core\Modules\Sections\Sections\SectionContext;
use Flute\Core\Modules\Sections\Sections\SectionMeta;

/** Probe-секция с editorMode=placeholder: превью рендерит sample-данные. */
final class PlaceholderProbeSection extends Section
{
    public static int $calls = 0;

    public static function key(): string
    {
        return 'placeholder-probe';
    }

    public static function meta(): SectionMeta
    {
        return new SectionMeta(
            'x',
            'x',
            'content',
            new DataPolicy(editorMode: DataPolicy::EDITOR_PLACEHOLDER, ttl: 60),
        );
    }

    public static function fields(): array
    {
        return [Field::text('title')];
    }

    public static function view(): string
    {
        return 'sectest::probe';
    }

    public static function placeholderData(array $settings): array
    {
        return ['marker' => 'placeholder-xyz'];
    }

    public function data(array $settings, SectionContext $ctx): array
    {
        self::$calls++;

        return ['marker' => 'real-live'];
    }
}
