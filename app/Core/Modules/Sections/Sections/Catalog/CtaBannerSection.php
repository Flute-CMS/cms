<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Sections\Catalog;

use Flute\Core\Modules\Sections\Fields\Field;
use Flute\Core\Modules\Sections\Recipe\AxisSchema;
use Flute\Core\Modules\Sections\Sections\BlockModel;
use Flute\Core\Modules\Sections\Sections\DataPolicy;
use Flute\Core\Modules\Sections\Sections\Section;
use Flute\Core\Modules\Sections\Sections\SectionMeta;

final class CtaBannerSection extends Section
{
    use DefaultTemplate;

    public static function key(): string
    {
        return 'cta-banner';
    }

    public static function meta(): SectionMeta
    {
        return new SectionMeta(
            label: 'sections.catalog.cta_banner.label',
            icon: 'tb.outline.speakerphone',
            category: 'content',
            dataPolicy: DataPolicy::none(),
        );
    }

    public static function starter(): array
    {
        return [
            'title' => self::starterText('cta_banner.title'),
            'subtitle' => self::starterText('cta_banner.subtitle'),
            'cta_label' => self::starterText('cta_banner.cta'),
            'cta_url' => '/',
        ];
    }

    public static function fields(): array
    {
        return [
            Field::text('eyebrow')->max(40),
            Field::text('title')->required()->max(120)->default('Join our community'),
            Field::textarea('subtitle')->max(300),
            Field::text('cta_label')->max(40),
            Field::link('cta_url'),
            Field::toggle('accent')->default('1'),
            Field::color('bg_color'),
        ];
    }

    public static function variants(): array
    {
        return ['default', 'split'];
    }

    public static function axes(): array
    {
        return AxisSchema::without(AxisSchema::MEDIA);
    }

    public static function view(): string
    {
        return 'sections::sections.cta-banner';
    }

    public static function model(array $settings, array $data): array
    {
        $color = is_string($settings['bg_color'] ?? null) ? $settings['bg_color'] : '';
        $custom = preg_match('/^#(?:[0-9a-f]{3}|[0-9a-f]{6})$/i', $color) === 1;

        return BlockModel::flatten(
            self::headModel($settings)
            + [
                'accent_class' => !empty($settings['accent']) && !$custom ? 'is-accent' : '',
                'has_cta' => !empty($settings['cta_label']) && !empty($settings['cta_url']),
            ]
            + $settings,
        );
    }
}
