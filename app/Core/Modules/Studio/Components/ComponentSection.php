<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Components;

use Flute\Core\Modules\Sections\Fields\Field;
use Flute\Core\Modules\Sections\Recipe\AxisSchema;
use Flute\Core\Modules\Sections\Sections\DataPolicy;
use Flute\Core\Modules\Sections\Sections\Section;
use Flute\Core\Modules\Sections\Sections\SectionContext;
use Flute\Core\Modules\Sections\Sections\SectionMeta;

/**
 * One block type for every authored component: `component` names the definition, the rest are fixed slots its markup fills.
 */
final class ComponentSection extends Section
{
    public const KEY = 'studio.component';

    public const ITEMS_MAX = 12;

    /** Settings that reach the markup as a CSS variable on the block: setting => [variable, unit]. */
    public const VARIABLES = [
        'accent' => ['--accent', ''],
        'overlay' => ['--overlay', ''],
        'overlay_strength' => ['--overlay-strength', '%'],
        'height' => ['--min-height', 'px'],
        'columns' => ['--columns', ''],
    ];

    /** Settings that reach the markup as `data-<name>` on the block (the component's CSS styles each value). */
    public const VARIANTS = ['align', 'style'];

    /** The same variants on the component's own root element (`.hero[data-align="left"]`). */
    public const VARIANT_ATTRIBUTES = ['data-align', 'data-style'];

    /** @var list<string>|null */
    private static ?array $rowSlots = null;

    /** @var list<string>|null */
    private static ?array $slots = null;

    /**
     * ponytail: one fixed typed pool for every component (the validator and the translations read a static
     * schema); a component declares the ones it uses. A per-component schema needs a seam in Sections.
     *
     * @return array<Field>
     */
    public static function fields(): array
    {
        $row = [
            Field::text('title')->max(200),
            Field::textarea('text')->max(1000),
            Field::text('badge')->max(60),
            Field::text('meta')->max(120),
            Field::text('date')->max(60),
            Field::text('price')->max(60),
            Field::text('button')->max(60),
            Field::link('link'),
            Field::image('image'),
            Field::icon('icon'),
        ];

        return self::labelled([
            Field::text('component')->max(40)->literal(),
            Field::text('title')->max(200),
            Field::text('subtitle')->max(200),
            Field::textarea('text')->max(2000),
            Field::richtext('body')->max(6000),
            Field::text('badge')->max(60),
            Field::text('meta')->max(120),
            Field::text('date')->max(60),
            Field::text('price')->max(60),
            Field::text('button')->max(60),
            Field::link('link'),
            Field::toggle('show_button')->default('1'),
            Field::text('button2')->max(60),
            Field::link('link2'),
            Field::toggle('show_button2')->default('1'),
            Field::image('image'),
            Field::text('alt')->max(200),
            Field::toggle('show_image')->default('1'),
            Field::icon('icon'),
            Field::toggle('show_badge')->default('1'),
            Field::toggle('show_meta')->default('1'),
            Field::toggle('show_date')->default('1'),
            Field::image('background'),
            Field::color('overlay'),
            Field::number('overlay_strength')->range(0, 100),
            Field::number('height')->range(120, 1200),
            Field::color('accent'),
            Field::select('align')->options(['left' => 'left', 'center' => 'center', 'right' => 'right']),
            // the options are the component's own (ComponentFields): a plain word here
            Field::text('style')->max(24)->literal(),
            Field::number('columns')->range(1, 6),
            Field::repeater('items')->max(self::ITEMS_MAX)->fields(self::labelled($row)),
            Field::repeater('items2')->max(self::ITEMS_MAX)->fields(self::labelled($row)),
            // `servers game=730 limit=6`: {{#items}} iterates live rows (Data\ComponentSources); items = the fallback
            Field::text('source')->max(400)->literal(),
            Field::number('limit')->range(1, self::ITEMS_MAX),
        ]);
    }

    /** @return list<string> what a repeater row may hold */
    public static function rowSlots(): array
    {
        if (self::$rowSlots !== null) {
            return self::$rowSlots;
        }

        foreach (self::fields() as $field) {
            if ($field->key() === 'items') {
                return self::$rowSlots = array_values(array_map(
                    static fn(Field $sub): string => $sub->key(),
                    $field->subFields(),
                ));
            }
        }

        return self::$rowSlots = [];
    }

    /**
     * @param list<Field> $fields
     * @return list<Field>
     */
    private static function labelled(array $fields): array
    {
        return array_map(static fn(Field $field): Field => $field->label(
            'studio.components.slots.' . $field->key(),
        ), $fields);
    }

    /** @return list<string> every slot a component may declare (all fields but `component`) */
    public static function slots(): array
    {
        if (self::$slots !== null) {
            return self::$slots;
        }

        $out = [];

        foreach (self::fields() as $field) {
            if ($field->key() !== 'component') {
                $out[] = $field->key();
            }
        }

        return self::$slots = $out;
    }

    public static function key(): string
    {
        return self::KEY;
    }

    public static function meta(): SectionMeta
    {
        return new SectionMeta(
            label: 'studio.components.label',
            icon: 'tb.outline.puzzle',
            category: 'components',
            dataPolicy: DataPolicy::none(),
        );
    }

    public static function view(): string
    {
        return 'studio::components.component';
    }

    public static function axes(): array
    {
        return AxisSchema::without(AxisSchema::MEDIA);
    }

    /** An editing render (canvas, the editor's wire re-render, palette) reads the draft layer — the wire request carries no `?studio=`. */
    public function data(array $settings, SectionContext $ctx): array
    {
        $store = self::store();

        return ['html' => $store->render($settings, $ctx->isPreview() ? $store->drafts() : null)];
    }

    public static function placeholderData(array $settings): array
    {
        return ['html' => self::store()->render($settings)];
    }

    private static function store(): ComponentStore
    {
        /** @var ComponentStore $store */
        $store = app(ComponentStore::class);

        return $store;
    }
}
