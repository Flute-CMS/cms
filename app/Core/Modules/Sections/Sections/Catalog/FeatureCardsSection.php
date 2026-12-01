<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Sections\Catalog;

use Flute\Core\Modules\Sections\Fields\Field;
use Flute\Core\Modules\Sections\Recipe\AxisSchema;
use Flute\Core\Modules\Sections\Sections\BlockModel;
use Flute\Core\Modules\Sections\Sections\DataPolicy;
use Flute\Core\Modules\Sections\Sections\Section;
use Flute\Core\Modules\Sections\Sections\SectionMeta;

final class FeatureCardsSection extends Section
{
    use DefaultTemplate;

    public static function key(): string
    {
        return 'feature-cards';
    }

    public static function meta(): SectionMeta
    {
        return new SectionMeta(
            label: 'sections.catalog.feature_cards.label',
            icon: 'sl.linear.widget',
            category: 'content',
            dataPolicy: DataPolicy::none(),
        );
    }

    public static function starter(): array
    {
        return [
            'title' => self::starterText('feature_cards.title'),
            'cards' => [
                [
                    'icon' => 'sl.linear.bolt',
                    'title' => self::starterText('feature_cards.card_1'),
                    'text' => self::starterText('feature_cards.card_1_text'),
                    'image' => '',
                    'link' => '',
                ],
                [
                    'icon' => 'sl.linear.users-group-rounded',
                    'title' => self::starterText('feature_cards.card_2'),
                    'text' => self::starterText('feature_cards.card_2_text'),
                    'image' => '',
                    'link' => '',
                ],
                [
                    'icon' => 'sl.linear.shield-check',
                    'title' => self::starterText('feature_cards.card_3'),
                    'text' => self::starterText('feature_cards.card_3_text'),
                    'image' => '',
                    'link' => '',
                ],
            ],
        ];
    }

    public static function fields(): array
    {
        return [
            Field::text('eyebrow')->max(40),
            Field::text('title')->max(80)->default('Features'),
            Field::textarea('subtitle')->max(200),
            Field::select('columns')->options(['2' => '2', '3' => '3', '4' => '4'])->default('3'),
            Field::repeater('cards')
                ->item('sections.studio.rows.card')
                ->max(12)
                ->fields([
                    Field::icon('icon'),
                    Field::text('title')->required()->max(60),
                    Field::textarea('text')->max(200),
                    // A picture turns the card into an art card (the picture fills it).
                    Field::image('image'),
                    Field::link('link'),
                ]),
        ];
    }

    public static function variants(): array
    {
        return ['default', 'compact', 'carousel', 'steps'];
    }

    public static function axes(): array
    {
        return AxisSchema::without(AxisSchema::MEDIA);
    }

    public static function view(): string
    {
        return 'sections::sections.feature-cards';
    }

    public static function model(array $settings, array $data): array
    {
        $cards = [];

        foreach (is_array($settings['cards'] ?? null) ? $settings['cards'] : [] as $card) {
            if (!is_array($card)) {
                continue;
            }

            $image = is_string($card['image'] ?? null) ? trim($card['image']) : '';
            $icon = is_string($card['icon'] ?? null) ? $card['icon'] : '';
            // every key set: a missing one would read the section's own value of the same name
            $cards[] = [
                'title' => is_scalar($card['title'] ?? null) ? (string) $card['title'] : '',
                'text' => is_scalar($card['text'] ?? null) ? (string) $card['text'] : '',
                'link' => is_string($card['link'] ?? null) ? trim($card['link']) : '',
                'icon' => $image === '' ? $icon : '',
                'image_url' => self::imageUrl($image),
                'focus_class' => self::focusClass($image),
                'art_class' => $image === '' ? '' : 'fs-feature-cards__card--art',
            ];
        }

        $columns = $settings['columns'] ?? '3';
        $columns = in_array($columns, ['2', '3', '4'], true) ? $columns : '3';

        return BlockModel::flatten(
            self::headModel($settings)
            + [
                'columns' => $columns,
                'cards' => $cards,
                'has_cards' => $cards !== [],
                'scroll_prev_label' => __('sections.catalog.scroll_prev'),
                'scroll_next_label' => __('sections.catalog.scroll_next'),
            ]
            + $settings,
        );
    }
}
