<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Sections\Catalog;

use Flute\Core\Modules\Sections\Fields\Field;
use Flute\Core\Modules\Sections\Recipe\AxisSchema;

/**
 * Columns container. Ratio lives in settings, not next to the
 * children — a container is a block like any other.
 */
final class RowSection extends BuiltinSection
{
    public const RATIOS = ['even', '60-40', '40-60', '70-30', '30-70'];

    protected const ICON = 'tb.outline.layout-columns';

    protected const CATEGORY = 'layout';

    public static function key(): string
    {
        return 'layout.row';
    }

    public static function fields(): array
    {
        return [
            Field::select('ratio')->options(self::ratioOptions())->default(self::RATIOS[0]),
            Field::select('gap')->options(['none' => 'none', 'sm' => 'sm', 'md' => 'md', 'lg' => 'lg'])->default('md'),
            Field::select('align')
                ->options(['start' => 'start', 'center' => 'center', 'stretch' => 'stretch'])
                ->default('stretch'),
            Field::select('mobile')->options(['stack' => 'stack', 'scroll' => 'scroll'])->default('stack'),
        ];
    }

    public static function accepts(): array
    {
        return ['*'];
    }

    public static function maxChildren(): ?int
    {
        return 4;
    }

    public static function axes(): array
    {
        return AxisSchema::without(AxisSchema::MEDIA, AxisSchema::TITLE_SCALE);
    }

    /** @return array<string, string> */
    private static function ratioOptions(): array
    {
        return array_combine(self::RATIOS, self::RATIOS);
    }
}
