<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Settings;

use Flute\Admin\UI\Form\Fields\Repeater;
use Flute\Admin\UI\Form\Fields\ValueList;
use Flute\Core\Localization\LocaleText;
use Flute\Core\Router\SectionAddress;

/**
 * Persists module-registered settings from their SettingDefinition list. Each definition carries its full config key and input name, so no key is hard-coded here.
 */
final class SettingsPersister
{
    /** Posted next to a stored secret (`{input}__clear=1`) to remove it: an empty secret alone keeps it. */
    public const CLEAR_SUFFIX = '__clear';

    /**
     * Required text or select inputs left empty; an empty result means ready to persist.
     * @param list<SettingDefinition> $definitions
     * @param array<string, mixed> $posted
     * @return list<string> human labels of the missing fields
     */
    public function requiredMissing(array $definitions, array $posted): array
    {
        $missing = [];

        foreach ($definitions as $definition) {
            if (!$definition->required || $this->isBoolean($definition)) {
                continue;
            }

            // Absent behind when/within: hidden on screen, so not asked for, and the stored value stays.
            if (!array_key_exists($definition->inputBaseName(), $posted) && $definition->conditionStack() !== []) {
                continue;
            }

            $value = $posted[$definition->inputBaseName()] ?? null;
            if (is_array($value) && $definition->translatable) {
                $value = implode('', array_map(static fn(mixed $v): string => is_scalar($v)
                    ? trim((string) $v)
                    : '', $value));
            }
            $kept = self::keepsSecret($definition, $posted) && self::comparable(config($definition->key)) !== '';
            if (( $value === null || $value === '' || $value === [] ) && !$kept) {
                $missing[] = $definition->label !== '' ? (string) __($definition->label) : $definition->inputBaseName();
            }
        }

        return $missing;
    }

    /**
     * Sensitive definitions whose posted value differs from the stored one: a save needs sudo only when this is non-empty.
     * Absent inputs were hidden by when and within and keep their value, so they never count.
     *
     * @param list<SettingDefinition> $definitions
     * @param array<string, mixed> $posted
     * @param (callable(string): mixed)|null $current stored value by config key
     * @return list<SettingDefinition>
     */
    public function sensitiveChanges(array $definitions, array $posted, ?callable $current = null): array
    {
        $current ??= static fn(string $key): mixed => config($key);
        $changed = [];

        foreach ($definitions as $definition) {
            if (!$definition->sensitive) {
                continue;
            }

            $input = $definition->inputBaseName();
            $isBool = $this->isBoolean($definition);
            if (
                !array_key_exists($input, $posted) && !array_key_exists($input . '__present', $posted)
                || self::keepsSecret($definition, $posted)
            ) {
                continue;
            }

            $stored = $current($definition->key);
            $next = $this->resolveValue($definition, $posted);
            // Lists edited as comma-separated text (debug/maintenance IPs).
            if (is_array($stored) && is_string($next)) {
                $next = explode(',', $next);
            }

            $same = $isBool
                ? filter_var($stored, FILTER_VALIDATE_BOOLEAN) === $next
                : self::comparable($stored) === self::comparable($next);

            if (!$same) {
                $changed[] = $definition;
            }
        }

        return $changed;
    }

    /** Posted strings vs stored ints/floats/lists: compare on one textual shape. */
    private static function comparable(mixed $value): string
    {
        if (is_array($value)) {
            $items = array_map(static fn(mixed $v): string => self::comparable(
                $v,
            ), SettingChoices::normalizeMultiValue(array_map(static fn(mixed $v): mixed => is_string($v) ? trim($v) : $v, $value)));
            sort($items);

            return implode("\n", $items);
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        return is_scalar($value) ? trim((string) $value) : '';
    }

    /**
     * @param list<SettingDefinition> $definitions
     * @param array<string, mixed> $posted
     */
    public function persist(array $definitions, array $posted): void
    {
        $moves = [];
        foreach ($definitions as $definition) {
            if (!str_contains($definition->key, '.')) {
                continue;
            }

            if ($definition->control === 'address') {
                $moves[$definition->key] = [
                    self::address($definition),
                    SectionAddress::clean($this->resolveValue($definition, $posted)) ?? (string) $definition->default,
                ];
            }

            if ($definition->translatable) {
                // Absent = hidden by when/within: keep every language as stored.
                if (array_key_exists($definition->inputBaseName(), $posted)) {
                    LocaleText::configStore(
                        $definition->key,
                        LocaleText::merge(
                            LocaleText::configMap($definition->key),
                            $posted[$definition->inputBaseName()],
                        ),
                    );
                }

                continue;
            }

            config()->set($definition->key, $this->resolveValue($definition, $posted));
        }

        config()->save();

        foreach ($moves as $key => [$from, $to]) {
            SectionAddress::moved($key, $from, $to);
        }
    }

    /**
     * Address fields that cannot be saved as posted: not an address, reserved, or taken by another section.
     *
     * @param list<SettingDefinition> $definitions
     * @param array<string, mixed> $posted
     * @return array<string, string>
     */
    public function refusedAddresses(array $definitions, array $posted): array
    {
        $refused = [];
        $claimed = [];
        foreach ($definitions as $definition) {
            $input = $definition->inputBaseName();
            if ($definition->control !== 'address' || !array_key_exists($input, $posted)) {
                continue;
            }

            $raw = is_string($posted[$input]) ? trim($posted[$input]) : '';
            $slug = $raw === '' ? (string) $definition->default : SectionAddress::clean($raw);
            $reason = match (true) {
                $slug === null => 'invalid',
                isset($claimed[$slug]) => 'taken',
                $slug === self::address($definition) => null,
                default => SectionAddress::refusal($definition->key, $slug),
            };
            if ($reason !== null) {
                $refused[$input] = (string) __('validator.address.' . $reason, ['address' => '/' . ( $slug ?? $raw )]);
            }
            $claimed[(string) $slug] = true;
        }

        return $refused;
    }

    private static function address(SettingDefinition $definition): string
    {
        return SectionAddress::clean(config($definition->key)) ?? (string) $definition->default;
    }

    /**
     * The value one definition contributes for a posted payload; read-only, so it is safe to unit-test.
     *
     * @param array<string, mixed> $posted
     */
    public function resolveValue(SettingDefinition $definition, array $posted): mixed
    {
        $input = $definition->inputBaseName();

        if ($this->isBoolean($definition)) {
            // A visible switch always posts (hidden "0" companion); an absent one sat
            // in a hidden when/within group, which disables its inputs — keep it,
            // or turning a master switch off wipes every switch it gates.
            $raw = array_key_exists($input, $posted) ? $posted[$input] : config($definition->key);

            return filter_var($raw ?? false, FILTER_VALIDATE_BOOLEAN);
        }

        $isMulti = in_array($definition->control, ['multiselect', 'tags', 'chips'], true);

        // Empty <select multiple> posts nothing. A hidden `{name}__present`
        // marker (field-select) means the control was on the form → clear to [].
        // Without the marker, an absent field was hidden by when/within — keep
        // the stored value rather than wiping it.
        if (!array_key_exists($input, $posted)) {
            if (
                ( $isMulti || $definition->control === 'repeater' )
                && array_key_exists($input . '__present', $posted)
            ) {
                return [];
            }

            return config($definition->key);
        }

        $value = $posted[$input];

        if ($isMulti) {
            return SettingChoices::offeredOnly($definition, SettingChoices::normalizeMultiValue($value));
        }

        if ($definition->control === 'list') {
            [$list, $refused] = ValueList::parse($value, $definition->props);

            return $refused === null ? $list : config($definition->key);
        }

        if ($definition->control === 'repeater') {
            [$rows, $refused] = Repeater::parse($value, $definition->props);

            return $refused === null ? $rows : config($definition->key);
        }

        $value = is_array($value) ? $value[0] ?? null : $value;

        if (self::keepsSecret($definition, $posted)) {
            return config($definition->key);
        }

        if (!SettingChoices::isOffered($definition, $value)) {
            return config($definition->key);
        }

        // Emptied = back to the section's own address; anything that cannot be one keeps what is stored.
        if ($definition->control === 'address') {
            $slug = trim((string) ( is_scalar($value) ? $value : '' )) === ''
                ? (string) $definition->default
                : SectionAddress::clean($value);

            $current = self::address($definition);

            return $slug === null || $slug !== $current && SectionAddress::refusal($definition->key, $slug) !== null
                ? $current
                : $slug;
        }

        // A two-way choice whose default is a boolean (`0`/`1` options) stores a boolean, as a switch does.
        if (is_bool($definition->default) && in_array($definition->control, ['select', 'buttongroup'], true)) {
            return filter_var($value, FILTER_VALIDATE_BOOLEAN);
        }

        // A number field posts a string; store it as a number so strict-typed
        // readers of the config (int params) keep working after a save.
        if ($definition->control === 'number' && is_string($value) && is_numeric(trim($value))) {
            $number = trim($value);

            return filter_var($number, FILTER_VALIDATE_INT) !== false ? (int) $number : (float) $number;
        }

        return $value;
    }

    /**
     * A secret is never drawn back into the form (SettingsFormBuilder), so posting it empty keeps the stored one,
     * unless the clear box beside it was ticked.
     *
     * @param array<string, mixed> $posted
     */
    public static function keepsSecret(SettingDefinition $definition, array $posted): bool
    {
        $input = $definition->inputBaseName();
        $value = $posted[$input] ?? null;
        $value = is_array($value) ? $value[0] ?? null : $value;
        $clear = $posted[$input . self::CLEAR_SUFFIX] ?? null;

        return (
            $definition->control === 'password'
            && ( $value === null || $value === '' )
            && !( is_scalar($clear) && filter_var($clear, FILTER_VALIDATE_BOOLEAN) )
        );
    }

    private function isBoolean(SettingDefinition $definition): bool
    {
        return in_array($definition->control, ['switch', 'checkbox'], true);
    }
}
