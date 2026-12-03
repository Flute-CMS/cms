<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Components;

use Flute\Core\Modules\Sections\Document\SectionDocumentException;
use Flute\Core\Modules\Sections\Fields\SettingsValidator;

/**
 * Settings a component declares from the block's typed pool, `{slot, label, default, options?, of?}`; `options` are a variant's values, `of` a repeater's row parts.
 */
final class ComponentFields
{
    public const MAX = 40;

    private const OPTION = '/^[a-z][a-z0-9-]{0,23}$/';

    /**
     * @return list<array{slot: string, label: string, default: mixed, options?: list<string>, of?: list<string>}>
     * @throws \InvalidArgumentException
     */
    public static function parse(mixed $raw): array
    {
        $out = [];
        $defaults = [];

        // @mago-expect analysis:mixed-assignment — tool arguments are untyped JSON, checked field by field
        foreach (is_array($raw) ? array_slice($raw, 0, self::MAX) : [] as $field) {
            $slot = is_array($field) && is_string($field['slot'] ?? null) ? $field['slot'] : '';

            if (!in_array($slot, ComponentSection::slots(), true)) {
                throw new \InvalidArgumentException(
                    'fields: unknown slot "' . $slot . '", allowed: ' . implode(', ', ComponentSection::slots()),
                );
            }

            // @mago-expect analysis:mixed-assignment — any shape; SettingsValidator decides below
            $default = $field['default'] ?? ( str_starts_with($slot, 'items') ? [] : '' );
            $defaults[$slot] = $default;
            $label = is_string($field['label'] ?? null) ? mb_substr(trim($field['label']), 0, 60) : '';
            $out[] = ['slot' => $slot, 'label' => $label ?: $slot, 'default' => $default] + self::extras($field);
        }

        try {
            $clean = ( new SettingsValidator() )->validate($defaults, ComponentSection::fields());
        } catch (SectionDocumentException $e) {
            throw new \InvalidArgumentException('fields: invalid default '
            . (string) json_encode($e->errors, JSON_UNESCAPED_SLASHES));
        }

        foreach ($out as $i => $field) {
            $out[$i]['default'] = $clean[$field['slot']] ?? '';
        }

        return $out;
    }

    /**
     * A stored layer row (journal, version snapshot): the known slots, nothing else.
     *
     * @return list<array{slot: string, label: string, default: mixed, options?: list<string>, of?: list<string>}>
     */
    public static function stored(mixed $raw): array
    {
        $out = [];

        // @mago-expect analysis:mixed-assignment — the stored layer is untyped JSON
        foreach (is_array($raw) ? $raw : [] as $field) {
            $slot = is_array($field) && is_string($field['slot'] ?? null) ? $field['slot'] : '';

            if (is_array($field) && in_array($slot, ComponentSection::slots(), true)) {
                $out[] =
                    [
                        'slot' => $slot,
                        'label' => is_string($field['label'] ?? null) ? $field['label'] : '',
                        'default' => $field['default'] ?? '',
                    ] + self::extras($field);
            }
        }

        return $out;
    }

    /**
     * The block's field descriptions narrowed to what the component declares, in its order and words.
     *
     * @param list<array<string, mixed>> $described BlockCatalog field rows of the whole pool
     * @param list<array<string, mixed>> $declared
     * @return list<array<string, mixed>>
     */
    public static function inspector(array $described, array $declared): array
    {
        $pool = array_column($described, null, 'key');
        $out = [];

        foreach ($declared as $own) {
            $field = $pool[$own['slot']] ?? null;

            if (!is_array($field)) {
                continue;
            }

            $field['label'] = is_string($own['label'] ?? null) && $own['label'] !== ''
                ? $own['label']
                : $field['label'];
            $options = is_array($own['options'] ?? null)
                ? $own['options']
                : array_keys(is_array($field['options'] ?? null) ? $field['options'] : []);

            if ($options !== []) {
                $field['type'] = 'select';
                $field['required'] = true;
                $field['options'] = array_combine($options, array_map(self::word(...), $options));
            }

            if (is_array($own['of'] ?? null) && is_array($field['fields'] ?? null)) {
                $field['fields'] = array_values(array_filter(
                    $field['fields'],
                    static fn(mixed $sub): bool => is_array($sub) && in_array($sub['key'] ?? '', $own['of'], true),
                ));
            }

            $out[] = $field;
        }

        return $out;
    }

    private static function word(string $option): string
    {
        foreach (['studio.components.options.', 'sections.studio.options.'] as $prefix) {
            $word = __($prefix . $option);

            if ($word !== $prefix . $option) {
                return $word;
            }
        }

        return mb_convert_case(str_replace('-', ' ', $option), MB_CASE_TITLE);
    }

    /** @return array{options?: list<string>, of?: list<string>} */
    private static function extras(mixed $field): array
    {
        $out = [];
        $options = is_array($field) && is_array($field['options'] ?? null) ? $field['options'] : [];
        $options = array_values(array_unique(array_filter(
            $options,
            static fn(mixed $o): bool => is_string($o) && preg_match(self::OPTION, $o) === 1,
        )));

        if ($options !== []) {
            $out['options'] = array_slice($options, 0, 8);
        }

        $of = is_array($field) && is_array($field['of'] ?? null) ? $field['of'] : [];
        $of = array_values(array_intersect(ComponentSection::rowSlots(), $of));

        if ($of !== []) {
            $out['of'] = $of;
        }

        return $out;
    }
}
