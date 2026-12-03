<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Sections\Catalog;

use Flute\Core\Modules\Sections\Fields\Field;
use Flute\Core\Modules\Sections\Recipe\AxisSchema;
use Flute\Core\Modules\Sections\Sections\BlockModel;

/**
 * Call-to-action buttons.
 */
final class ButtonGroupSection extends BuiltinSection
{
    protected const ICON = 'sl.linear.cursor';

    protected const CATEGORY = 'content';

    public static function key(): string
    {
        return 'ui.button-group';
    }

    public static function starter(): array
    {
        return [
            'buttons' => [
                ['label' => self::starterText('buttons.primary'), 'href' => '/', 'style' => 'primary', 'icon' => ''],
                [
                    'label' => self::starterText('buttons.secondary'),
                    'href' => '/',
                    'style' => 'secondary',
                    'icon' => '',
                ],
            ],
        ];
    }

    public static function fields(): array
    {
        return [
            Field::repeater('buttons')
                ->item('sections.studio.rows.button')
                ->max(4)
                ->fields([
                    Field::text('label')->required()->max(40),
                    Field::link('href')->required(),
                    Field::select('style')
                        ->options(['primary' => 'primary', 'secondary' => 'secondary', 'ghost' => 'ghost'])
                        ->default('primary'),
                    Field::icon('icon'),
                ]),
        ];
    }

    public static function axes(): array
    {
        return AxisSchema::only(AxisSchema::ALIGN, AxisSchema::RHYTHM);
    }

    public static function model(array $settings, array $data): array
    {
        $buttons = [];

        foreach (is_array($settings['buttons'] ?? null) ? $settings['buttons'] : [] as $button) {
            if (is_array($button)) {
                $style = $button['style'] ?? 'primary';
                $buttons[] = [
                    'label' => is_scalar($button['label'] ?? null) ? (string) $button['label'] : '',
                    'href' => is_string($button['href'] ?? null) ? $button['href'] : '#',
                    'style' => in_array($style, ['primary', 'secondary', 'ghost'], true) ? $style : 'primary',
                    'icon' => is_string($button['icon'] ?? null) ? $button['icon'] : '',
                ];
            }
        }

        return BlockModel::flatten([
            'buttons' => $buttons,
            'has_buttons' => $buttons !== [],
            'empty_label' => __('sections.catalog.ui_button_group.empty'),
        ] + $settings);
    }
}
