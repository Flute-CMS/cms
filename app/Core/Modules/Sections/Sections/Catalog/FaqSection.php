<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Sections\Catalog;

use Flute\Core\Modules\Sections\Fields\Field;
use Flute\Core\Modules\Sections\Recipe\AxisSchema;
use Flute\Core\Modules\Sections\Sections\BlockModel;
use Flute\Core\Modules\Sections\Sections\DataPolicy;
use Flute\Core\Modules\Sections\Sections\Section;
use Flute\Core\Modules\Sections\Sections\SectionMeta;

final class FaqSection extends Section
{
    use DefaultTemplate;

    /** A short list is read at a glance: the search field appears from this many questions. */
    public const SEARCH_FROM = 6;

    public static function key(): string
    {
        return 'faq';
    }

    public static function meta(): SectionMeta
    {
        return new SectionMeta(
            label: 'sections.catalog.faq.label',
            icon: 'sl.linear.question-circle',
            category: 'content',
            dataPolicy: DataPolicy::none(),
        );
    }

    public static function starter(): array
    {
        return [
            'title' => self::starterText('faq.title'),
            'items' => [
                ['question' => self::starterText('faq.q1'), 'answer' => self::starterText('faq.a1')],
                ['question' => self::starterText('faq.q2'), 'answer' => self::starterText('faq.a2')],
                ['question' => self::starterText('faq.q3'), 'answer' => self::starterText('faq.a3')],
            ],
        ];
    }

    public static function fields(): array
    {
        return [
            Field::text('eyebrow')->max(40),
            Field::text('title')->max(80)->default('FAQ'),
            Field::textarea('subtitle')->max(200),
            Field::toggle('open_first')->default('1'),
            Field::toggle('search')->default('1')->label('sections.catalog.faq.search'),
            Field::repeater('items')
                ->item('sections.studio.rows.question')
                ->max(20)
                ->fields([
                    Field::text('question')->required()->max(200),
                    Field::textarea('answer')->required()->max(1000),
                ]),
        ];
    }

    public static function variants(): array
    {
        return ['default', 'compact'];
    }

    public static function axes(): array
    {
        return AxisSchema::without(AxisSchema::MEDIA);
    }

    public static function view(): string
    {
        return 'sections::sections.faq';
    }

    public static function model(array $settings, array $data): array
    {
        $items = [];

        foreach (is_array($settings['items'] ?? null) ? $settings['items'] : [] as $item) {
            if (is_array($item)) {
                $items[] = [
                    'question' => is_scalar($item['question'] ?? null) ? (string) $item['question'] : '',
                    'answer' => is_scalar($item['answer'] ?? null) ? (string) $item['answer'] : '',
                    'is_open' => $items === [] && !empty($settings['open_first']),
                ];
            }
        }

        return BlockModel::flatten(
            self::headModel($settings)
            + [
                'items' => $items,
                'has_items' => $items !== [],
                'has_search' => self::searchable($settings),
                'search_label' => __('sections.catalog.faq.search_placeholder'),
                'none_label' => __('sections.catalog.faq.none'),
            ]
            + $settings,
        );
    }

    /** @param array<string, mixed> $settings */
    public static function searchable(array $settings): bool
    {
        $items = is_array($settings['items'] ?? null) ? $settings['items'] : [];

        return count($items) >= self::SEARCH_FROM && !empty($settings['search'] ?? '1');
    }
}
