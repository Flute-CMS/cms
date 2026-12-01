<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Sections\Catalog;

use Flute\Core\Modules\Sections\Fields\Field;

/**
 * Full-width slides that turn by themselves, the wait shown on the current mark; arrows, keys, drag, a pause,
 * marks as bars or as previews; still under reduced motion (layout.js).
 */
final class SliderSection extends BuiltinSection
{
    protected const ICON = 'tb.outline.slideshow';

    protected const CATEGORY = 'content';

    public const AUTOPLAY = ['0', '4', '6', '8', '12'];

    public const NAV = ['bars', 'thumbs'];

    public static function key(): string
    {
        return 'slider';
    }

    public static function starter(): array
    {
        return [
            'slides' => [
                [
                    'image' => self::STARTER_IMAGE,
                    'badge' => '',
                    'title' => self::starterText('slider.slide_1'),
                    'text' => self::starterText('slider.slide_1_text'),
                    'cta_label' => self::starterText('slider.cta'),
                    'cta_url' => '/',
                ],
                [
                    'image' => self::STARTER_IMAGE,
                    'badge' => '',
                    'title' => self::starterText('slider.slide_2'),
                    'text' => self::starterText('slider.slide_2_text'),
                    'cta_label' => self::starterText('slider.cta'),
                    'cta_url' => '/',
                ],
            ],
        ];
    }

    public static function fields(): array
    {
        return [
            Field::repeater('slides')
                ->item('sections.studio.rows.slide')
                ->max(12)
                ->fields([
                    Field::image('image')->required(),
                    Field::text('badge')->max(24)->label('sections.catalog.slider.badge'),
                    Field::text('title')->max(80),
                    Field::textarea('text')->max(200),
                    Field::text('cta_label')->max(40),
                    Field::link('cta_url'),
                ]),
            Field::select('autoplay')
                ->options(array_combine(self::AUTOPLAY, array_map(
                    static fn(string $s): string => 'sections.catalog.slider.autoplay_' . $s,
                    self::AUTOPLAY,
                )))
                ->default('6')
                ->label('sections.catalog.slider.autoplay'),
            Field::select('nav')
                ->options(array_combine(self::NAV, array_map(
                    static fn(string $s): string => 'sections.catalog.slider.nav_' . $s,
                    self::NAV,
                )))
                ->default('bars')
                ->label('sections.catalog.slider.nav'),
        ];
    }

    public static function variants(): array
    {
        return ['default', 'wide'];
    }
}
