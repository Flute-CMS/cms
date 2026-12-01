<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Sections\Catalog;

use Flute\Core\Modules\Sections\Fields\Field;

/** Quotes of players: text, name, who they are, a face. */
final class TestimonialsSection extends BuiltinSection
{
    protected const ICON = 'tb.outline.quote';

    protected const CATEGORY = 'content';

    public static function key(): string
    {
        return 'testimonials';
    }

    public static function starter(): array
    {
        return [
            'title' => self::starterText('testimonials.title'),
            'items' => [
                [
                    'text' => self::starterText('testimonials.quote_1'),
                    'name' => self::starterText('testimonials.name_1'),
                    'caption' => '',
                    'image' => '',
                ],
                [
                    'text' => self::starterText('testimonials.quote_2'),
                    'name' => self::starterText('testimonials.name_2'),
                    'caption' => '',
                    'image' => '',
                ],
            ],
        ];
    }

    public static function fields(): array
    {
        return [
            Field::text('title')->max(80),
            Field::textarea('subtitle')->max(200),
            Field::repeater('items')->max(12)->fields([
                Field::textarea('text')->required()->max(600),
                Field::text('name')->max(60)->label('sections.catalog.testimonials.name'),
                Field::text('caption')->max(80)->label('sections.catalog.testimonials.caption'),
                Field::image('image')->label('sections.catalog.testimonials.avatar'),
            ]),
        ];
    }

    public static function variants(): array
    {
        return ['default', 'strip'];
    }
}
