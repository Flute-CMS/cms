<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Content;

use Flute\Core\Modules\Sections\Document\DocumentNormalizer;
use Flute\Core\Modules\Sections\Fields\Field;
use Flute\Core\Modules\Sections\Recipe\AxisSchema;
use Flute\Core\Modules\Sections\Sections\Catalog\HtmlSection;
use Flute\Core\Modules\Sections\Sections\SectionMeta;
use Flute\Core\Modules\Sections\Sections\SectionRegistry;
use Flute\Core\Modules\Studio\Components\ComponentSection;
use Flute\Core\Modules\Studio\Components\ComponentStore;
use Flute\Core\Modules\Studio\Presets\BlockPreset;
use Flute\Core\Modules\Studio\Presets\PresetRegistry;

final class BlockCatalog
{
    public const PLAIN = 'studio.content.preset_plain';

    /**
     * Building blocks another listed block already covers: still rendered and offered(), but out of the palette
     * and the AI listing (text → rich-text, accordion → faq, section/stack/grid/card → columns and feature cards).
     * An entry ending in `.` is a prefix.
     */
    private const UNLISTED = ['layout.', 'ui.'];

    /** Out of an unlisted prefix, back in the palette. */
    private const LISTED = [
        'layout.row',
        'ui.heading',
        'ui.image',
        'ui.button-group',
        'ui.divider',
        'ui.spacer',
        'ui.embed',
    ];

    /** Palette groups in display order: basics, core blocks, shipped looks, module kinds, the frame, the owner's own blocks. */
    public const GROUPS = ['basics', 'media', 'content', 'looks', 'game', 'community', 'modules', 'shell', 'saved'];

    /** Core blocks placed by hand, in the order the palette lists them; any other core block is `content`. */
    private const PLACED = [
        'hero' => 'basics',
        'ui.heading' => 'basics',
        'rich-text' => 'basics',
        'ui.image' => 'basics',
        'ui.button-group' => 'basics',
        'feature-cards' => 'basics',
        'cta-banner' => 'basics',
        'faq' => 'basics',
        'socials' => 'basics',
        'layout.row' => 'basics',
        'ui.divider' => 'basics',
        'ui.spacer' => 'basics',
        'slider' => 'media',
        'gallery' => 'media',
        'ui.embed' => 'media',
        'logos' => 'media',
    ];

    public function __construct(
        private readonly SectionRegistry $registry,
        private readonly PresetRegistry $presets,
    ) {
    }

    public function types(): array
    {
        $out = [];

        foreach ($this->registry->all() as $key => $class) {
            $out[(string) $key] = $this->type($class) + ['listed' => self::listed((string) $key)];
        }

        if (isset($out[ComponentSection::KEY])) {
            $out[ComponentSection::KEY]['components'] = array_map(static fn(array $component): array => array_column(
                $component['fields'],
                'label',
                'slot',
            ), self::components()->all());
        }

        return $out;
    }

    private static function components(): ComponentStore
    {
        /** @var ComponentStore $store */
        $store = app(ComponentStore::class);

        return $store;
    }

    /** One type's inspector description (fields, variants, axes), or null for an unknown type. */
    public function describe(string $type): ?array
    {
        $class = $this->registry->get($type);

        return $class === null ? null : $this->type($class);
    }

    /** @param bool $shell also the frame's own blocks, flagged `shell` (the editor offers them only in `shell.*` zones) */
    public function palette(bool $shell = false): array
    {
        $out = [];

        foreach ($this->registry->all() as $key => $class) {
            $frame = $class::meta()->category === SectionMeta::SHELL;

            if (!self::listed((string) $key) || !( $frame ? $shell && self::addable($class) : self::offered($class) )) {
                continue;
            }

            $meta = $class::meta();

            if ($key === ComponentSection::KEY) {
                // One row per authored component; `preset` names it for the `add` op.
                foreach (self::components()->all() as $slug => $component) {
                    $out[] = [
                        'type' => (string) $key,
                        'preset' => (string) $slug,
                        'label' => $component['label'],
                        'icon' => $meta->icon,
                        'category' => $meta->category,
                        'presets' => [],
                        'settings' => self::components()->settings((string) $slug) ?? [],
                    ];
                }

                continue;
            }

            $row = [
                'type' => (string) $key,
                'label' => __($meta->label),
                'icon' => $meta->icon,
                'category' => $meta->category,
                'presets' => $this->looks((string) $key, $class::axes()),
            ];

            if ($frame) {
                $row['shell'] = true;
            }

            $out[] = $row;
        }

        return $out;
    }

    /** @return list<string> the unlisted types as words (`layout.*` for a prefix), for the AI brief and tests */
    public static function unlisted(): array
    {
        return array_map(static function (string $entry): string {
            if (!str_ends_with($entry, '.')) {
                return $entry;
            }

            $kept = array_filter(self::LISTED, static fn(string $key): bool => str_starts_with($key, $entry));

            return $entry . '*' . ( $kept === [] ? '' : ' except ' . implode(', ', $kept) );
        }, self::UNLISTED);
    }

    public static function listed(string $key): bool
    {
        if (in_array($key, self::LISTED, true)) {
            return true;
        }

        foreach (self::UNLISTED as $entry) {
            if ($key === $entry || str_ends_with($entry, '.') && str_starts_with($key, $entry)) {
                return false;
            }
        }

        return true;
    }

    /**
     * The palette group of a row (one of GROUPS): what the owner made (a component, a saved look, a forked variant)
     * is «saved», a look shipped with the theme «looks», a module block goes by its own kind, never into the core ones.
     */
    public function group(string $type, string $preset = '', bool $fork = false): string
    {
        $class = $this->registry->get($type);
        $category = $class === null ? '' : $class::meta()->category;

        if ($preset !== '' && $type !== ComponentSection::KEY) {
            return $this->presets->block($preset)?->isUserDefined() === true ? 'saved' : 'looks';
        }

        return match (true) {
            $fork, $type === ComponentSection::KEY => 'saved',
            isset(self::PLACED[$type]) => self::PLACED[$type],
            $category === SectionMeta::SHELL => 'shell',
            $class !== null && str_starts_with($class, 'Flute\\Core\\') => 'content',
            in_array($category, ['game', 'community'], true) => $category,
            default => 'modules',
        };
    }

    /** Position inside the group: hand-placed blocks first, in PLACED order. */
    public static function rank(string $type): int
    {
        $at = array_search($type, array_keys(self::PLACED), true);

        return $at === false ? count(self::PLACED) : $at;
    }

    /** Other words a person may search for this block by (synonyms, ru/en/uk), or ''. */
    public static function keywords(string $type): string
    {
        $key = 'studio.palette.keywords.' . str_replace('.', '_', $type);
        $words = __($key);

        return $words === $key ? '' : $words;
    }

    /** @return array{page: int, zone: int, nodes: int, depth: int} what a document holds at most */
    public static function limits(): array
    {
        return [
            'page' => DocumentNormalizer::MAX_SECTIONS,
            'zone' => DocumentNormalizer::MAX_ZONE_SECTIONS,
            'nodes' => DocumentNormalizer::MAX_NODES,
            'depth' => DocumentNormalizer::MAX_DEPTH,
        ];
    }

    public static function offered(string $class): bool
    {
        // The frame is edited in its zones, never added to a page.
        return self::addable($class) && $class::meta()->category !== SectionMeta::SHELL;
    }

    private static function addable(string $class): bool
    {
        return !$class::opaqueSettings() && !$class::meta()->system && $class::standalone();
    }

    public function card(BlockPreset $preset, array $allowed): array
    {
        return [
            'key' => $preset->key,
            'label' => __($preset->label),
            'values' => self::shape($preset->flat(), $allowed),
            'group' => is_string($preset->meta['group'] ?? null) ? $preset->meta['group'] : '',
        ];
    }

    private function looks(string $type, array $allowed): array
    {
        $out = [['key' => '', 'label' => __(self::PLAIN), 'values' => self::shape([], $allowed)]];

        foreach ($this->presets->blocks($type) as $preset) {
            $out[] = $this->card($preset, $allowed);
        }

        return $out;
    }

    private static function shape(array $flat, array $allowed): array
    {
        $clean = AxisSchema::validate($flat, $allowed);
        $out = [];

        foreach (AxisSchema::order($allowed) as $axis) {
            $out[$axis] = $clean[$axis] ?? AxisSchema::defaultOf($axis);
        }

        return $out;
    }

    private function type(string $class): array
    {
        $meta = $class::meta();
        $variants = [];
        $readOnly = $class::key() === HtmlSection::KEY && !HtmlSection::mayWrite();

        foreach ($class::variants() as $variant) {
            $variants[$variant] = __($class::variantLabel($variant));
        }

        return [
            'label' => __($meta->label),
            'icon' => $meta->icon,
            'category' => $meta->category,
            'schemaVersion' => $class::schemaVersion(),
            'opaque' => $class::opaqueSettings(),
            'axes' => $class::axes(),
            'variants' => $variants,
            'max' => $class::accepts() === []
                ? 0
                : min($class::maxChildren() ?? DocumentNormalizer::MAX_CHILDREN, DocumentNormalizer::MAX_CHILDREN),
            'fields' => $class::opaqueSettings()
                ? []
                : array_map(
                    static fn(Field $field): array => self::field($field) + ( $readOnly ? ['readonly' => true] : [] ),
                    $class::fields(),
                ),
        ];
    }

    private static function field(Field $field): array
    {
        $out = [
            'key' => $field->key(),
            'type' => $field->type(),
            'label' => __($field->labelKey()),
            'required' => $field->isRequired(),
        ];

        if ($field->maxLength() !== null) {
            $out['max'] = $field->maxLength();
        }

        if ($field->codeLanguage() !== null) {
            $out['code'] = $field->codeLanguage();
        }

        if ($field->minValue() !== null) {
            $out['min'] = $field->minValue();
        }

        if ($field->maxValue() !== null) {
            $out['bound'] = $field->maxValue();
        }

        if ($field->optionsList() !== []) {
            $out['options'] = self::options($field->optionsList());
        }

        if ($field->type() === Field::REPEATER) {
            $out['max'] = min($field->maxLength() ?? Field::REPEATER_DEFAULT_CAP, DocumentNormalizer::MAX_ITEMS);

            if ($field->itemKey() !== null) {
                $out['item'] = __($field->itemKey());
            }
        }

        if ($field->subFields() !== []) {
            $out['fields'] = array_map(self::field(...), $field->subFields());
        }

        return $out;
    }

    /**
     * @param array<array-key, string> $options value => label
     * @return array<string, string>
     */
    private static function options(array $options): array
    {
        $out = [];

        foreach ($options as $value => $label) {
            $key = 'sections.studio.options.' . (string) $value;
            $word = __($key);
            $out[$value] = $word !== $key ? $word : __($label);
        }

        return $out;
    }
}
