<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Sections\Catalog;

use Flute\Core\Modules\Sections\Fields\Field;

/** Plans side by side: name, price as written, what is inside, a button; one may stand out. */
final class PricingSection extends BuiltinSection
{
    protected const ICON = 'sl.linear.tag';

    protected const CATEGORY = 'content';

    public static function key(): string
    {
        return 'pricing';
    }

    public static function starter(): array
    {
        return [
            'title' => self::starterText('pricing.title'),
            'plans' => [
                [
                    'name' => self::starterText('pricing.plan_1'),
                    'price' => self::starterText('pricing.plan_1_price'),
                    'period' => self::starterText('pricing.period'),
                    'features' => self::starterText('pricing.plan_1_features'),
                    'cta_label' => self::starterText('pricing.cta'),
                    'cta_url' => '/',
                    'featured' => '',
                ],
                [
                    'name' => self::starterText('pricing.plan_2'),
                    'price' => self::starterText('pricing.plan_2_price'),
                    'period' => self::starterText('pricing.period'),
                    'features' => self::starterText('pricing.plan_2_features'),
                    'cta_label' => self::starterText('pricing.cta'),
                    'cta_url' => '/',
                    'featured' => '1',
                ],
            ],
        ];
    }

    public static function fields(): array
    {
        return [
            Field::text('title')->max(80),
            Field::textarea('subtitle')->max(200),
            Field::repeater('plans')
                ->item('sections.studio.rows.plan')
                ->max(6)
                ->fields([
                    Field::text('name')->required()->max(40)->label('sections.catalog.pricing.name'),
                    Field::text('price')->max(20)->label('sections.catalog.pricing.price'),
                    Field::text('period')->max(20)->label('sections.catalog.pricing.period'),
                    // One line per point.
                    Field::textarea('features')->max(600)->label('sections.catalog.pricing.features'),
                    Field::text('cta_label')->max(40),
                    Field::link('cta_url'),
                    Field::toggle('featured')->label('sections.catalog.pricing.featured'),
                ]),
        ];
    }

    /** @return list<string> the plan's points, one per non-empty line */
    public static function points(mixed $features): array
    {
        $lines = preg_split('/\R/u', is_string($features) ? $features : '') ?: [];

        return array_values(array_filter(array_map('trim', $lines), static fn(string $line): bool => $line !== ''));
    }
}
