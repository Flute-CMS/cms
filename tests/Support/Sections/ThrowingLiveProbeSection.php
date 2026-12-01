<?php

namespace Flute\Tests\Support\Sections;

use Flute\Core\Modules\Sections\Fields\Field;
use Flute\Core\Modules\Sections\Sections\DataPolicy;
use Flute\Core\Modules\Sections\Sections\Section;
use Flute\Core\Modules\Sections\Sections\SectionContext;
use Flute\Core\Modules\Sections\Sections\SectionMeta;

/** Живая probe-секция, чей провайдер падает (ошибка кэшируется на errorTtl). */
final class ThrowingLiveProbeSection extends Section
{
    public static int $calls = 0;

    public static function key(): string
    {
        return 'throwing-live-probe';
    }

    public static function meta(): SectionMeta
    {
        return new SectionMeta('x', 'x', 'content', new DataPolicy(ttl: 60, errorTtl: 30, failSoft: true));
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

        throw new \RuntimeException('boom');
    }
}
