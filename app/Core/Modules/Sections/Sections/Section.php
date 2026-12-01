<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Sections;

use Flute\Core\Modules\Sections\Fields\Field;
use Flute\Core\Modules\Sections\Recipe\AxisSchema;

/**
 * Section contract. Markup belongs to core/modules; themes may only
 * style. Variant = semantic layout, max 4 per section.
 */
abstract class Section
{
    /** The neutral picture a new block shows until the owner picks one. */
    protected const STARTER_IMAGE = 'assets/img/no_banner.webp';

    abstract public static function key(): string;

    abstract public static function meta(): SectionMeta;

    /** @return array<Field> */
    abstract public static function fields(): array;

    /** Blade view, e.g. 'sections::sections.hero'. */
    abstract public static function view(): string;

    /** Settings format version for THIS section; document global version does not know it. */
    public static function schemaVersion(): int
    {
        return 1;
    }

    /**
     * Opaque settings (legacy widget): payload belongs to the converter,
     * no field schema — DocumentNormalizer keeps settings as-is instead of
     * validate/drop unknown keys. Opaque sections are system: Studio palette
     * does not offer them; settings form is read-only.
     */
    public static function opaqueSettings(): bool
    {
        return false;
    }

    /** Migrate settings from an older version; current version is identity. */
    public static function migrateSettings(array $settings, int $fromVersion): array
    {
        return $settings;
    }

    /** @return array<string> */
    public static function variants(): array
    {
        return ['default'];
    }

    /** i18n key of a variant's name in the Studio inspector; a module block points it at its own domain. */
    public static function variantLabel(string $variant): string
    {
        return 'sections.catalog.' . str_replace(['-', '.'], '_', static::key()) . '.variants.' . $variant;
    }

    /**
     * Child type patterns this node accepts: '*', 'layout.*' or an
     * exact key. Empty = leaf; a leaf carrying children is a validation error,
     * not a silent drop.
     *
     * @return list<string>
     */
    public static function accepts(): array
    {
        return [];
    }

    /** Child cap for this container; null = document-wide default. */
    public static function maxChildren(): ?int
    {
        return null;
    }

    /**
     * False for a node that only makes sense inside one specific parent (a tab,
     * an accordion panel): the palette must not offer it on its own.
     */
    public static function standalone(): bool
    {
        return true;
    }

    final public static function acceptsChild(string $type): bool
    {
        foreach (static::accepts() as $pattern) {
            if ($pattern === '*' || $pattern === $type) {
                return true;
            }

            if (str_ends_with($pattern, '.*') && str_starts_with($type, substr($pattern, 0, -1))) {
                return true;
            }
        }

        return false;
    }

    public static function axes(): array
    {
        return AxisSchema::keys();
    }

    /** Settings for a new section added in Studio: field defaults, then the block's starter content. */
    public static function defaultSettings(): array
    {
        $out = [];
        foreach (static::fields() as $field) {
            if ($field->defaultValue() !== null) {
                $out[$field->key()] = $field->defaultValue();
            }
        }

        $starter = static::starter();
        $whole = true;
        array_walk_recursive($starter, static function (mixed $value) use (&$whole): void {
            $whole = $whole && $value !== null;
        });

        // A starter with a missing translation would show bare keys: field defaults instead.
        return $whole ? array_replace($out, $starter) : $out;
    }

    /**
     * What a block just added shows before anyone edits it, in the site's language.
     * Field defaults stay plain literals: the validator writes them into stored documents.
     */
    public static function starter(): array
    {
        return [];
    }

    /** `sections.starter.<key>`, or null where no translation is loaded. */
    protected static function starterText(string $key): ?string
    {
        $key = 'sections.starter.' . $key;
        $text = function_exists('__') ? __($key) : $key;

        return $text === $key ? null : $text;
    }

    /** Live data; public and shared only (see DataPolicy). */
    public function data(array $settings, SectionContext $ctx): array
    {
        return [];
    }

    /**
     * Sample data for Studio/preview when editorMode=placeholder:
     * live source is not hit in the editor; section does not show empty.
     */
    public static function placeholderData(array $settings): array
    {
        return [];
    }

    /** Values a block template reads (BlockModel shapes); override to rename or derive. */
    public static function model(array $settings, array $data): array
    {
        return BlockModel::flatten($settings + $data);
    }

    /** The model a template is filled with: the block's own keys, then `variant` and its `variant_<name>` flag. */
    final public static function templateModel(array $settings, array $data, string $variant): array
    {
        return (
            static::model($settings, $data)
            + ['variant' => $variant, 'variant_' . str_replace('-', '_', $variant) => '1']
        );
    }

    /**
     * Fragments the core renders itself and a template may only place (`{{&name}}`).
     *
     * @param list<array{html: string}> $children
     * @return array<string, string>
     */
    public static function parts(array $settings, array $data, array $children): array
    {
        return static::accepts() === [] ? [] : ['children' => implode('', array_column($children, 'html'))];
    }

    /** Default markup in the ComponentMarkup format; null = only the Blade view exists. */
    public static function template(): ?string
    {
        return null;
    }

    public static function contract(): BlockContract
    {
        return BlockContract::none();
    }

    /**
     * False = nothing to show for this visitor (no top-up, a single language…): the
     * renderer skips the node before data, model or view, so a template and the
     * Blade view agree on absence.
     */
    public static function shown(array $settings, string $variant): bool
    {
        return true;
    }

    /** Frame blocks only: false = the block's links do full page loads (`hx-boost="false"` on its wrapper). */
    public static function boost(): bool
    {
        return true;
    }
}
