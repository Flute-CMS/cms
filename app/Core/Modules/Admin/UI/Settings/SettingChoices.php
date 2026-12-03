<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Settings;

/** What a choice control may store: the drawn options of a closed list, a clean list of a multi-value one. */
final class SettingChoices
{
    /**
     * Flattens nested multiselect junk (e.g. [['']]) into a clean scalar list: strings trimmed, empties and repeats dropped.
     *
     * @return list<mixed>
     */
    public static function normalizeMultiValue(mixed $value): array
    {
        if ($value === null || $value === '' || $value === []) {
            return [];
        }

        if (!is_array($value)) {
            return [$value];
        }

        $out = [];
        foreach ($value as $item) {
            if (is_array($item)) {
                foreach (self::normalizeMultiValue($item) as $nested) {
                    $out[] = $nested;
                }
                continue;
            }
            $item = is_string($item) ? trim($item) : $item;
            if ($item === null || $item === '' || in_array($item, $out, true)) {
                continue;
            }
            $out[] = $item;
        }

        return $out;
    }

    /**
     * A closed multiselect or chips keeps only drawn options; a picker source, custom entry or emoji input is open.
     *
     * @param list<mixed> $values
     * @return list<mixed>
     */
    public static function offeredOnly(SettingDefinition $definition, array $values): array
    {
        if (
            !in_array($definition->control, ['multiselect', 'chips'], true)
            || isset($definition->props['source'])
            || !empty($definition->props['custom'])
            || !empty($definition->props['emoji'])
        ) {
            return $values;
        }

        $options = array_map('strval', array_keys($definition->resolveOptions()));
        if ($options === []) {
            return $values;
        }

        return array_values(array_filter(
            $values,
            static fn(mixed $value): bool => is_scalar($value) && in_array((string) $value, $options, true),
        ));
    }

    /**
     * A single choice must be one of the drawn options; a picker source or a custom-entry field is not a closed set.
     * Empty is a choice only where the control offers it: `allowEmpty` not off, not required, or an explicit '' option.
     */
    public static function isOffered(SettingDefinition $definition, mixed $value): bool
    {
        if (
            !in_array($definition->control, ['select', 'buttongroup', 'radio'], true)
            || isset($definition->props['source'])
            || !empty($definition->props['custom'])
        ) {
            return true;
        }

        $options = array_map('strval', array_keys($definition->resolveOptions()));

        if ($value === null || $value === '') {
            return (
                ( $definition->props['allowEmpty'] ?? true ) !== false
                && !$definition->required
                || in_array('', $options, true)
            );
        }

        return $options === [] || is_scalar($value) && in_array((string) $value, $options, true);
    }
}
