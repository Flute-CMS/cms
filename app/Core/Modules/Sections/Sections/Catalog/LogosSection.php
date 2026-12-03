<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Sections\Catalog;

use Flute\Core\Modules\Sections\Fields\Field;

/** Partner marks in a calm row, each one a link when it has one. */
final class LogosSection extends BuiltinSection
{
    protected const ICON = 'sl.linear.hand-shake';

    protected const CATEGORY = 'content';

    public static function key(): string
    {
        return 'logos';
    }

    public static function starter(): array
    {
        return [
            'title' => self::starterText('logos.title'),
            'items' => array_fill(0, 4, [
                'image' => self::STARTER_IMAGE,
                'name' => self::starterText('logos.partner'),
                'link' => '',
            ]),
        ];
    }

    public static function fields(): array
    {
        return [
            Field::text('title')->max(80),
            Field::repeater('items')
                ->item('sections.studio.rows.logo')
                ->max(24)
                ->fields([
                    Field::image('image')->required(),
                    Field::text('name')->required()->max(60)->label('sections.catalog.logos.name'),
                    Field::link('link'),
                ]),
        ];
    }
}
