<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Sections\Catalog;

use Flute\Core\Modules\Sections\Fields\Field;

/** Pictures in a grid or a strip; a click opens the kit viewer, one group per block. */
final class GallerySection extends BuiltinSection
{
    protected const ICON = 'sl.linear.album';

    protected const CATEGORY = 'content';

    public static function key(): string
    {
        return 'gallery';
    }

    public static function starter(): array
    {
        return [
            'title' => self::starterText('gallery.title'),
            'images' => array_fill(0, 3, ['image' => self::STARTER_IMAGE, 'alt' => '', 'caption' => '']),
        ];
    }

    public static function fields(): array
    {
        return [
            Field::text('title')->max(80),
            Field::textarea('subtitle')->max(200),
            Field::repeater('images')
                ->item('sections.studio.rows.image')
                ->max(50)
                ->fields([
                    Field::image('image')->required(),
                    Field::text('alt')->max(120),
                    Field::text('caption')->max(120),
                ]),
            // How many show before «Show all»; 0 = every picture at once.
            Field::number('visible')->range(0, 50)->default('8')->label('sections.catalog.gallery.visible'),
        ];
    }

    public static function variants(): array
    {
        return ['default', 'strip'];
    }
}
