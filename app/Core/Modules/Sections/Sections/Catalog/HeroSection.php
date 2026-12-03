<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Sections\Catalog;

use Flute\Core\Modules\Sections\Fields\Field;
use Flute\Core\Modules\Sections\Sections\BlockContract;
use Flute\Core\Modules\Sections\Sections\BlockModel;
use Flute\Core\Modules\Sections\Sections\DataPolicy;
use Flute\Core\Modules\Sections\Sections\Section;
use Flute\Core\Modules\Sections\Sections\SectionContext;
use Flute\Core\Modules\Sections\Sections\SectionMeta;
use Flute\Core\Modules\Sections\Support\ServerLine;

final class HeroSection extends Section
{
    use DefaultTemplate;

    public static function key(): string
    {
        return 'hero';
    }

    public static function meta(): SectionMeta
    {
        return new SectionMeta(
            label: 'sections.catalog.hero.label',
            icon: 'sl.linear.presentation-graph',
            category: 'content',
            // Live only with a server chosen; a hero without one asks nothing.
            dataPolicy: new DataPolicy(
                editorMode: DataPolicy::EDITOR_PLACEHOLDER,
                ttl: 60,
                errorTtl: 5,
                cacheEmpty: false,
                failSoft: true,
            ),
        );
    }

    public static function starter(): array
    {
        return [
            'eyebrow' => self::starterText('hero.eyebrow'),
            'title' => self::starterText('hero.title'),
            'subtitle' => self::starterText('hero.subtitle'),
            'cta_label' => self::starterText('hero.cta'),
            'cta_url' => '/',
            'cta2_label' => self::starterText('hero.cta2'),
            'cta2_url' => '/',
        ];
    }

    public static function fields(): array
    {
        return [
            Field::text('eyebrow')->max(40),
            Field::text('title')->required()->max(120)->default('Hero'),
            Field::textarea('subtitle')->max(300),
            Field::text('cta_label')->max(40),
            Field::link('cta_url'),
            Field::text('cta2_label')->max(40)->label('sections.catalog.hero.cta2_label'),
            Field::link('cta2_url')->label('sections.catalog.hero.cta2_url'),
            Field::repeater('stats')
                ->item('sections.studio.rows.stat')
                ->max(4)
                ->label('sections.catalog.hero.stats')
                ->fields([
                    Field::text('value')->max(16)->label('sections.catalog.hero.stat_value'),
                    Field::text('label')->max(40)->label('sections.catalog.hero.stat_label'),
                ]),
            Field::image('image'),
            Field::server('server')->label('sections.catalog.hero.server'),
        ];
    }

    public static function variants(): array
    {
        return ['default', 'cinematic'];
    }

    public static function view(): string
    {
        return 'sections::sections.hero';
    }

    /** The server line carries the kit's copy button and choice of address. */
    public static function contract(): BlockContract
    {
        $base = self::defaultContract();

        return new BlockContract($base->ids, $base->hooks, [...$base->optional, 'id', ...ServerLine::CONNECT_HOOKS]);
    }

    public static function parts(array $settings, array $data, array $children): array
    {
        return ['connect_script' => ServerLine::script(is_array($data['server'] ?? null) ? $data['server'] : null)];
    }

    public static function placeholderData(array $settings): array
    {
        return [];
    }

    /** The chosen server: name, online, players and the way in. */
    public function data(array $settings, SectionContext $ctx): array
    {
        $id = (int) ( $settings['server'] ?? 0 );
        $server = $id > 0 ? ServerLine::load($id) : null;

        return $server === null ? [] : ['server' => $server];
    }

    public static function model(array $settings, array $data): array
    {
        $server = is_array($data['server'] ?? null) ? ServerLine::model($data['server']) : null;
        $stats = self::stats($settings);

        return BlockModel::flatten(
            self::headModel($settings)
            + [
                'image_url' => self::imageUrl($settings['image'] ?? ''),
                'focus_class' => self::focusClass($settings['image'] ?? ''),
                'has_cta' => !empty($settings['cta_label']) && !empty($settings['cta_url']),
                'has_cta2' => !empty($settings['cta2_label']) && !empty($settings['cta2_url']),
                'has_actions' =>
                    !empty($settings['cta_label']) && !empty($settings['cta_url'])
                        || !empty($settings['cta2_label']) && !empty($settings['cta2_url']),
                'stats' => $stats,
                'has_stats' => $stats !== [],
                'has_server' => is_array($server),
                'hero_server' => is_array($server) ? [$server] : [],
                'online_label' => __('sections.catalog.hero.online'),
            ]
            + $settings,
        );
    }

    /**
     * The figures beside the heading; a row without a value is dropped.
     *
     * @return list<array{value: string, label: string}>
     */
    public static function stats(array $settings): array
    {
        $out = [];

        foreach (is_array($settings['stats'] ?? null) ? $settings['stats'] : [] as $stat) {
            $value = is_array($stat) && is_scalar($stat['value'] ?? null) ? trim((string) $stat['value']) : '';

            if ($value !== '') {
                $out[] = [
                    'value' => $value,
                    'label' => is_scalar($stat['label'] ?? null) ? trim((string) $stat['label']) : '',
                ];
            }
        }

        return $out;
    }
}
