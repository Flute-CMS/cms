<?php

declare(strict_types = 1);

namespace Flute\Tests\Support\Sections;

use Flute\Core\Modules\Sections\Fields\Field;
use Flute\Core\Modules\Sections\Sections\DataPolicy;
use Flute\Core\Modules\Sections\Sections\Section;
use Flute\Core\Modules\Sections\Sections\SectionMeta;

final class ShellProbeSection extends Section
{
    public static function key(): string
    {
        return 'probe.shell';
    }

    public static function meta(): SectionMeta
    {
        return new SectionMeta('x', 'x', SectionMeta::SHELL, DataPolicy::none());
    }

    public static function fields(): array
    {
        return [Field::text('title')->default('Hi'), Field::text('region'), Field::text('show')];
    }

    public static function axes(): array
    {
        return [];
    }

    public static function view(): string
    {
        return 'sectest::probe';
    }

    /** `title=hide` → nothing to show for this visitor. */
    public static function shown(array $settings, string $variant): bool
    {
        return ( $settings['title'] ?? '' ) !== 'hide';
    }
}
