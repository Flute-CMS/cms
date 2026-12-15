<?php

declare(strict_types = 1);

namespace Flute\Core\Ai\Capabilities\Support;

use Flute\Admin\Packages\MainSettings\Handlers\SaveSectionAction;
use Flute\Admin\Support\AdminAuditRecorder;
use Flute\Admin\UI\Form\Fields\Repeater;
use Flute\Admin\UI\Settings\SettingDefinition;
use Flute\Admin\UI\Settings\SettingsPersister;
use Flute\Admin\UI\Settings\SettingsProviderInterface;
use Flute\Admin\UI\Settings\SettingsRegistry;
use Flute\Core\Ai\Capabilities\Change;
use Flute\Core\Localization\LocaleText;
use InvalidArgumentException;

/**
 * Only keys the module's provider declares are writable.
 * A section's address stays on the screen: moving it moves the section's pages and every link to them.
 */
final class SettingsWrite
{
    /**
     * @return list<array<string, mixed>>
     */
    public static function list(SettingsProviderInterface $provider, string $section): array
    {
        return array_map(
            static fn(SettingDefinition $d): array => [
                'key' => substr($d->key, strlen($section) + 1),
                'label' => $d->label !== '' ? __($d->label) : '',
                'hint' => $d->help !== '' ? __($d->help) : '',
                'value' => match (true) {
                    $d->sensitive => ( $d->hasValue ? $d->value : config($d->key) ) ? 'set' : 'empty',
                    $d->translatable => LocaleText::configMap($d->key),
                    $d->hasValue => $d->value,
                    default => config($d->key),
                },
                'translatable' => $d->translatable,
                'default' => $d->default,
                'control' => $d->control,
                'options' => $d->control === 'select' ? self::options($d) : null,
                'min' => $d->props['min'] ?? null,
                'max' => $d->props['max'] ?? null,
                // A `list` setting takes its values as one comma-separated text.
                'max_items' => $d->props['maxItems'] ?? null,
                // A `repeater` setting takes its whole list of rows: objects keyed by these columns.
                'columns' => $d->control === 'repeater'
                    ? array_map(static fn(array $c): array => array_filter(
                        [
                            'key' => $c['key'],
                            'type' => $c['type'],
                            'required' => !empty($c['required']),
                            'translatable' => !empty($c['translatable']),
                            'options' => isset($c['options']) ? array_keys((array) $c['options']) : null,
                        ],
                        static fn(mixed $v): bool => $v !== null && $v !== false,
                    ), Repeater::columns($d->props))
                    : null,
                'max_rows' => $d->props['maxRows'] ?? null,
            ],
            self::definitions($provider, $section),
        );
    }

    /**
     * One setting of the section, checked as the screen checks it: out-of-range numbers are refused, never clamped.
     * A translatable setting changes only the given locale (default: the site language).
     * A repeater takes its whole list of rows (or their JSON); a translatable cell is a text or a locale map.
     * A multi-choice or `list` setting takes a list or its comma-separated text; a multi-choice one also takes a single
     * value, and null empties it unless it is required.
     *
     * @throws InvalidArgumentException naming the key and the refusal
     */
    public static function set(
        SettingsProviderInterface $provider,
        string $section,
        string $key,
        string|int|float|bool|array|null $value,
        ?string $locale = null,
    ): ?Change {
        return self::apply($provider, $section, [$key => $value], $locale);
    }

    /**
     * Several settings of the section at once, all or nothing: every value is checked before the first is written,
     * and the write is one change undo takes back whole.
     *
     * @param array<string, mixed> $values short key => value, as {@see set()} takes it
     * @throws InvalidArgumentException naming the key and the refusal
     */
    public static function apply(
        SettingsProviderInterface $provider,
        string $section,
        array $values,
        ?string $locale = null,
    ): ?Change {
        if ($values === []) {
            throw new InvalidArgumentException('Nothing to change.');
        }

        $all = self::definitions($provider, $section);
        $definitions = [];
        $posted = [];

        foreach ($values as $key => $value) {
            $found = array_values(array_filter(
                $all,
                static fn(SettingDefinition $d): bool => $d->key === $section . '.' . $key,
            ));
            $definition = $found[0] ?? throw new InvalidArgumentException(
                'No setting "' . $key . '"; settings() lists them.',
            );
            $definitions[] = $definition;
            $posted += self::checked($definition, (string) $key, $value, $locale);
        }

        return self::write($section, $definitions, $posted);
    }

    /**
     * One setting of any settings screen by its full key ("app.auth_enabled"), checked as {@see apply()} checks it.
     * The caller has already checked that the admin may edit the section.
     */
    public static function definition(
        SettingDefinition $definition,
        string $section,
        string|int|float|bool|array|null $value,
        ?string $locale = null,
    ): ?Change {
        if ($definition->control === 'address') {
            throw new InvalidArgumentException($definition->key . ': an address is changed on the screen only');
        }

        return self::write($section, [$definition], self::checked($definition, $definition->key, $value, $locale));
    }

    /**
     * @param list<SettingDefinition> $definitions
     * @param array<string, mixed> $posted
     */
    private static function write(string $section, array $definitions, array $posted): ?Change
    {
        if (( new SettingsPersister() )->sensitiveChanges($definitions, $posted) !== []) {
            Act::elevated();
        }

        $label =
            $section
            . ': '
            . implode(', ', array_map(static fn(SettingDefinition $d): string => $d->key, $definitions));
        // A section's id is not its file ("site" keeps `app.name` in app.php); every key written here shares one file.
        $change = ConfigWrite::file(
            explode('.', $definitions[0]->key, 2)[0],
            static fn() => ( new SettingsPersister() )->persist($definitions, $posted),
            $label,
        );
        ( new AdminAuditRecorder() )->record('admin.settings.saved', 'settings', $section, [
            'section' => $section,
            'changed' => array_map(static fn(SettingDefinition $d): string => $d->key, $definitions),
        ]);
        SaveSectionAction::invalidateSettingsCache();

        return $change;
    }

    /**
     * @return array<string, mixed> the posted input, typed
     */
    private static function checked(
        SettingDefinition $definition,
        string $key,
        mixed $value,
        ?string $locale,
    ): array {
        $input = $definition->inputBaseName();
        $multi = in_array($definition->control, ['multiselect', 'tags', 'chips'], true);

        if ($multi && $value === null && $definition->required) {
            throw new InvalidArgumentException($key . ': required, cannot be cleared');
        }

        $value = match (true) {
            !$multi, is_array($value) => $value,
            $value === null => [],
            is_string($value) => array_values(array_filter(
                array_map(trim(...), explode(',', $value)),
                static fn(string $v): bool => $v !== '',
            )),
            default => [$value],
        };

        if (is_array($value) && !$multi && !in_array($definition->control, ['repeater', 'list'], true)) {
            throw new InvalidArgumentException($key . ': takes one value, not a list');
        }

        if (!is_array($value) && !is_scalar($value) && $value !== null) {
            throw new InvalidArgumentException($key . ': takes a text, a number or true/false');
        }

        $text = match (true) {
            is_bool($value) => $value ? '1' : '0',
            is_array($value) => (string) json_encode($value, JSON_UNESCAPED_UNICODE),
            default => (string) $value,
        };

        if ($locale !== null && !$definition->translatable) {
            throw new InvalidArgumentException($key . ': not translatable, call without a locale');
        }

        if ($locale !== null && preg_match('/^[a-z]{2,3}(?:[-_][A-Za-z]{2,4})?$/', $locale) !== 1) {
            throw new InvalidArgumentException($key . ': "' . $locale . '" is not a locale');
        }

        if (
            in_array($definition->control, ['switch', 'checkbox'], true)
            && filter_var($text, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) === null
        ) {
            throw new InvalidArgumentException($key . ': true or false');
        }

        $range = self::outOfRange($definition, $text);

        if ($range !== null) {
            throw new InvalidArgumentException($key . ': ' . $range);
        }

        [$posted, $refused] = $definition->translatable
            ? [[$input => [$locale ?? LocaleText::defaultLocale() => $text]], []]
            : SaveSectionAction::typedNumbers([$definition], [
                $input => is_array($value) || $definition->control === 'number' ? $value : $text,
            ]);
        $options = in_array($definition->control, ['select', 'buttongroup', 'multiselect', 'chips'], true)
            ? array_map('strval', array_keys($definition->resolveOptions()))
            : [];
        $picked = $multi ? (array) ( $posted[$input] ?? [] ) : [$posted[$input] ?? ''];

        if ($options !== [] && array_diff(array_map(strval(...), $picked), $options) !== []) {
            $refused[$input] = 'one of: ' . implode(', ', $options);
        }

        $long = $definition->props['maxlength'] ?? null;

        if (is_int($long) && mb_strlen($text) > $long) {
            $refused[$input] = "at most {$long} characters";
        }

        // A picture lands inside `url('…')` of a style attribute.
        if (
            $definition->control === 'media'
            && $text !== ''
            && preg_match('~^(/|https?://)[^\'"()\\\\\s<>]+$~', $text) !== 1
        ) {
            $refused[$input] = 'an image path like /assets/uploads/cover.webp, or empty';
        }

        if ($refused !== []) {
            throw new InvalidArgumentException($key . ': ' . implode('; ', $refused));
        }

        return $posted;
    }

    private static function outOfRange(SettingDefinition $definition, string $value): ?string
    {
        if ($definition->control !== 'number' || !is_numeric(trim($value))) {
            return null;
        }

        $number = (float) trim($value);
        $min = $definition->props['min'] ?? null;
        $max = $definition->props['max'] ?? null;

        if (is_numeric($min) && $number < (float) $min) {
            return 'at least ' . $min . ' (got ' . $value . ')';
        }

        if (is_numeric($max) && $number > (float) $max) {
            return 'at most ' . $max . ' (got ' . $value . ')';
        }

        return null;
    }

    /** @return array<string, string> value => what the screen calls it, so a choice can be explained */
    private static function options(SettingDefinition $d): array
    {
        $options = [];

        foreach ($d->resolveOptions() as $value => $label) {
            $options[(string) $value] = is_string($label) ? (string) __($label) : (string) $value;
        }

        return $options;
    }

    /** @return list<SettingDefinition> */
    private static function definitions(SettingsProviderInterface $provider, string $section): array
    {
        $provider->register($registry = new SettingsRegistry());

        return array_values(array_filter(
            $registry->definitionsFor($section),
            static fn(SettingDefinition $d): bool => $d->control !== 'address',
        ));
    }
}
