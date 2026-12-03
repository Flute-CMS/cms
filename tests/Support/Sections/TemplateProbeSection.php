<?php

declare(strict_types = 1);

namespace Flute\Tests\Support\Sections;

use Flute\Core\Modules\Sections\Fields\Field;
use Flute\Core\Modules\Sections\Sections\BlockContract;
use Flute\Core\Modules\Sections\Sections\DataPolicy;
use Flute\Core\Modules\Sections\Sections\Section;
use Flute\Core\Modules\Sections\Sections\SectionMeta;

final class TemplateProbeSection extends Section
{
    public static int $modelCalls = 0;

    public static function model(array $settings, array $data): array
    {
        self::$modelCalls++;

        return parent::model($settings, $data);
    }

    public static function key(): string
    {
        return 'probe.tpl';
    }

    public static function meta(): SectionMeta
    {
        return new SectionMeta('x', 'x', 'content', new DataPolicy());
    }

    public static function fields(): array
    {
        return [Field::text('title')->default('Hi')];
    }

    public static function view(): string
    {
        return 'sectest::probe';
    }

    public static function contract(): BlockContract
    {
        return new BlockContract(hooks: ['data-probe']);
    }
}
