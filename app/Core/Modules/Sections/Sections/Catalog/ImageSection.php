<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Sections\Catalog;

use Flute\Core\Modules\Sections\Fields\Field;
use Flute\Core\Modules\Sections\Recipe\AxisSchema;
use Flute\Core\Modules\Sections\Sections\BlockModel;

/**
 * Image primitive. Only stored assets, no hotlinks (SettingsValidator).
 */
final class ImageSection extends BuiltinSection
{
    protected const ICON = 'sl.linear.gallery';

    protected const CATEGORY = 'content';

    public static function key(): string
    {
        return 'ui.image';
    }

    public static function starter(): array
    {
        return ['image' => self::STARTER_IMAGE];
    }

    public static function fields(): array
    {
        return [
            Field::image('image'),
            Field::text('alt')->max(160),
            Field::link('href'),
            Field::select('ratio')
                ->options(['auto' => 'auto', '16-9' => '16:9', '4-3' => '4:3', '1-1' => '1:1', '3-4' => '3:4'])
                ->default('auto'),
            Field::select('fit')->options(['cover' => 'cover', 'contain' => 'contain'])->default('cover'),
        ];
    }

    public static function axes(): array
    {
        return AxisSchema::only(AxisSchema::ALIGN, AxisSchema::RADIUS, AxisSchema::WIDTH, AxisSchema::EFFECT);
    }

    public static function model(array $settings, array $data): array
    {
        $ratio = $settings['ratio'] ?? 'auto';

        return BlockModel::flatten([
            'image_url' => self::imageUrl($settings['image'] ?? ''),
            'focus_class' => self::focusClass($settings['image'] ?? ''),
            'ratio' => in_array($ratio, ['auto', '16-9', '4-3', '1-1', '3-4'], true) ? $ratio : 'auto',
            'fit' => ( $settings['fit'] ?? 'cover' ) === 'contain' ? 'contain' : 'cover',
            'empty_label' => __('sections.catalog.ui_image.empty'),
        ] + $settings);
    }
}
