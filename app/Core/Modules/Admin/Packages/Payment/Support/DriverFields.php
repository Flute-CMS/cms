<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Support;

use Flute\Admin\UI\Form\Field as KitField;
use Flute\Admin\UI\Form\Fields\ButtonGroup;
use Flute\Admin\UI\Form\Fields\Input;
use Flute\Admin\UI\Form\Fields\Repeater;
use Flute\Admin\UI\Form\Fields\Select;
use Flute\Admin\UI\Form\Fields\SwitchField;
use Flute\Admin\UI\Schema\Component;
use Flute\Core\Modules\Payments\Factories\PaymentDriverFactory;
use Flute\Core\Modules\Payments\Gateway\Field;
use Flute\Core\Modules\Payments\Gateway\GatewayCheckout;
use Flute\Core\Modules\Payments\Gateway\GatewayDefinition;
use Flute\Core\Modules\Payments\Gateway\GatewayRegistry;
use Flute\Core\Modules\Payments\Gateway\Support\NotificationMasker;
use Throwable;

/**
 * A payment driver's settings as typed kit fields, posted as `settings__<key>`. Legacy drivers declare only rules, so the rules pick the control.
 */
final class DriverFields
{
    public const PREFIX = 'settings__';

    /** The declaration of a gateway driver; null for a legacy or unknown one. */
    public static function definition(string $adapter): ?GatewayDefinition
    {
        try {
            return app(GatewayRegistry::class)->definition($adapter);
        } catch (Throwable) {
            // Two drivers claim the id: neither describes the gateway.
            return null;
        }
    }

    /**
     * The settings form of a gateway, whichever kind of driver it has.
     *
     * @param array<string, mixed> $saved current settings (edit)
     * @return list<Component>
     */
    public static function for(string $adapter, array $saved = []): array
    {
        $definition = self::definition($adapter);

        return $definition !== null
            ? self::fromDefinition($definition, $saved)
            : self::fields(self::rules($adapter), $saved);
    }

    /** Whether an empty input of this setting means "keep the saved value". */
    public static function keepsSaved(string $adapter, string $key): bool
    {
        $definition = self::definition($adapter);

        return $definition !== null ? in_array($key, self::secretsOf($definition), true) : self::isSecret($key);
    }

    /** @return list<string> keys the driver declared as secrets */
    public static function secretsOf(GatewayDefinition $definition): array
    {
        $keys = [];
        foreach ($definition->fields as $field) {
            if ($field->type === Field::SECRET) {
                $keys[] = $field->key;
            }
        }

        return $keys;
    }

    /**
     * Validation rules of a declared form: the type's own rule, then the driver's.
     *
     * @return array<string, list<string>>
     */
    public static function rulesOf(GatewayDefinition $definition): array
    {
        $rules = [];
        foreach ($definition->fields as $field) {
            $rules[$field->key] = [
                // An optional setting left empty passes its type rule.
                ...( $field->required && $field->type !== Field::TOGGLE ? ['required'] : ['nullable'] ),
                ...match ($field->type) {
                    Field::NUMBER => ['numeric'],
                    Field::TOGGLE => ['boolean'],
                    Field::SELECT => ['in:' . implode(',', array_keys($field->options))],
                    default => [],
                },
                // Rows are checked by Repeater::parse() in rows(); the validator sees no array rules.
                ...( $field->type === Field::ROWS ? [] : $field->rules ),
            ];
        }

        if ($definition->testMode) {
            $rules['testMode'] ??= ['boolean'];
        }

        if ($definition->widget) {
            $rules[GatewayCheckout::MODE] ??= ['in:page,' . GatewayCheckout::MODE_WIDGET];
        }

        return $rules;
    }

    /**
     * Kit fields of a declared form. Only declared settings are shown: a saved key the
     * driver no longer declares could be a secret. Secrets are never echoed back.
     *
     * @param array<string, mixed> $saved
     * @return list<Component>
     */
    public static function fromDefinition(GatewayDefinition $definition, array $saved = []): array
    {
        $fields = [];
        foreach ($definition->fields as $field) {
            $control = self::declared($definition, $field, $saved[$field->key] ?? null);
            // A closed group is disabled by the client: its fields are not posted and stay as saved.
            $fields[] = $field->shownWith === null
                ? $control
                : Component::make('when', self::PREFIX . $field->key . '-when')
                    ->props(['field' => self::PREFIX . $field->shownWith, 'value' => null, 'depth' => 0])
                    ->children([$control]);
        }

        $declared = array_map(static fn(Field $field): string => $field->key, $definition->fields);
        if ($definition->testMode && !in_array('testMode', $declared, true)) {
            $fields[] = SwitchField::make(self::PREFIX . 'testMode', __('admin-payment.driver.test_mode'))
                ->value(filter_var($saved['testMode'] ?? false, FILTER_VALIDATE_BOOLEAN))
                ->help('admin-payment.driver.test_mode_help');
        }

        // Only a driver with an official widget may open over the site; the page stays the default.
        if ($definition->widget && !in_array(GatewayCheckout::MODE, $declared, true)) {
            $mode = $saved[GatewayCheckout::MODE] ?? null;
            $fields[] = ButtonGroup::make(
                self::PREFIX . GatewayCheckout::MODE,
                __('admin-payment.driver.checkout_mode'),
            )
                ->options([
                    'page' => __('admin-payment.driver.checkout_mode_page'),
                    GatewayCheckout::MODE_WIDGET => __('admin-payment.driver.checkout_mode_widget'),
                ])
                ->value($mode === GatewayCheckout::MODE_WIDGET ? $mode : 'page');
            foreach (['page', GatewayCheckout::MODE_WIDGET] as $option) {
                $fields[] = Component::make('when', self::PREFIX . 'checkout-hint-' . $option)
                    ->props(['field' => self::PREFIX . GatewayCheckout::MODE, 'value' => $option])
                    ->child(Component::make('raw', self::PREFIX . 'checkout-hint-' . $option . '-text')->props([
                        'html' =>
                            '<small class="flute-field__help">'
                                . e(__('admin-payment.driver.checkout_mode_help_' . $option))
                                . '</small>',
                    ]));
            }
        }

        return $fields;
    }

    /**
     * Setting key => rule list for a driver key (empty when the driver is not installed).
     *
     * @return array<string, list<string>>
     */
    public static function rules(string $adapter): array
    {
        $definition = self::definition($adapter);
        if ($definition !== null) {
            return self::rulesOf($definition);
        }

        $factory = app(PaymentDriverFactory::class);
        if (!$factory->hasDriver($adapter)) {
            return [];
        }

        try {
            $raw = $factory->make($adapter)->getValidationRules();
        } catch (Throwable) {
            return [];
        }

        $rules = [];
        foreach ($raw as $key => $list) {
            $key = (string) $key;
            if (str_starts_with($key, self::PREFIX)) {
                $key = substr($key, strlen(self::PREFIX));
            }
            $rules[$key] = array_values(array_map('strval', is_string($list) ? explode('|', $list) : (array) $list));
        }

        return $rules;
    }

    /**
     * Kit fields for the driver's settings. Secrets are never echoed back: on edit
     * the input stays empty and an empty submit keeps the saved value.
     *
     * @param array<string, list<string>> $rules
     * @param array<string, mixed> $saved current settings (edit) — keys outside the rules are shown too
     * @return list<Component>
     */
    public static function fields(array $rules, array $saved = []): array
    {
        foreach (array_keys($saved) as $key) {
            if (is_scalar($saved[$key]) && !isset($rules[(string) $key])) {
                $rules[(string) $key] = [];
            }
        }

        $fields = [];
        foreach ($rules as $key => $list) {
            $fields[] = self::field($key, $list, $saved[$key] ?? null);
        }

        return $fields;
    }

    /**
     * Validate posted settings (keys without prefix) against the rules; errors are
     * keyed by the field name so they land under the right input.
     *
     * @param array<string, list<string>> $rules
     * @param array<string, mixed> $settings
     * @return array<string, string>
     */
    public static function validate(array $rules, array $settings): array
    {
        if ($rules === []) {
            return [];
        }

        $values = [];
        $prefixed = [];
        foreach ($rules as $key => $list) {
            $values[self::PREFIX . $key] = $settings[$key] ?? null;
            $prefixed[self::PREFIX . $key] = $list;
        }

        $validator = validator();
        if ($validator->validate($values, $prefixed)) {
            return [];
        }

        $errors = [];
        foreach ($validator->getErrors()->toArray() as $field => $messages) {
            $errors[(string) $field] = (string) (
                $messages[0] ?? __('admin-payment.messages.invalid_payment_settings')
            );
        }

        return $errors;
    }

    /**
     * Posted repeater rows of a gateway driver's `rows` settings → stored lists, in place.
     *
     * @param array<string, mixed> $settings keys without prefix
     * @return array<string, string> field name => why the rows were refused
     */
    public static function rows(string $adapter, array &$settings): array
    {
        $errors = [];
        foreach (self::definition($adapter)->fields ?? [] as $field) {
            if ($field->type !== Field::ROWS || !array_key_exists($field->key, $settings)) {
                continue;
            }
            [$rows, $refused] = Repeater::parse($settings[$field->key] ?? [], ['columns' => self::columns($field)]);
            if ($refused !== null) {
                $errors[self::PREFIX . $field->key] = $refused;
            } elseif ($field->required && $rows === []) {
                $errors[self::PREFIX . $field->key] = (string) __('validator.required');
            }
            $settings[$field->key] = $rows;
        }

        return $errors;
    }

    /** @return list<array<string, mixed>> the repeater columns with their labels translated */
    private static function columns(Field $field): array
    {
        return array_map(static function (array $column): array {
            $column['label'] = (string) __((string) ( $column['label'] ?? $column['key'] ?? '' ));
            if (is_array($column['options'] ?? null)) {
                $column['options'] = array_map(
                    static fn(mixed $o): string => (string) __((string) $o),
                    $column['options'],
                );
            }

            return $column;
        }, $field->columns);
    }

    public static function isSecret(string $key): bool
    {
        return (bool) preg_match('/' . NotificationMasker::SECRET_NAME . '/i', $key) && !preg_match('/public/i', $key);
    }

    public static function isBoolean(string $key, array $rules): bool
    {
        return $key === 'testMode' || in_array('boolean', $rules, true);
    }

    /** "merchantId" / "secret_key" → "Merchant ID" / "Secret key". */
    public static function label(string $key): string
    {
        if ($key === 'testMode') {
            return __('admin-payment.driver.test_mode');
        }

        if ($key === GatewayCheckout::MODE) {
            return __('admin-payment.driver.checkout_mode');
        }

        $words = strtolower(trim((string) preg_replace('/(?<!^)[A-Z]|[_\-]+/', ' $0', $key)));
        $words = (string) preg_replace('/\s+/', ' ', str_replace(['_', '-'], ' ', $words));
        $words = (string) preg_replace_callback(
            '/\b(id|api|url|ip|sbp|uuid)\b/',
            static fn(array $m): string => strtoupper($m[1]),
            $words,
        );

        return ucfirst($words);
    }

    private static function declared(GatewayDefinition $definition, Field $field, mixed $saved): Component
    {
        $name = self::PREFIX . $field->key;
        $base = $definition->i18nDomain . '.fields.' . $field->key . '.';
        $label = self::text($base . 'label') ?? self::label($field->key);
        $help = self::text($base . 'help');
        $value = $saved ?? $field->default;
        $scalar = is_scalar($value) ? (string) $value : '';

        if ($field->type === Field::ROWS) {
            $control = Repeater::make($name, $label)
                ->prop('columns', self::columns($field))
                ->value(is_array($value) ? array_values($value) : []);
        } elseif ($field->type === Field::TOGGLE) {
            $control = SwitchField::make($name, $label)->value(filter_var($value, FILTER_VALIDATE_BOOLEAN));
        } elseif ($field->type === Field::SELECT) {
            $control = self::choice(
                $name,
                $label,
                array_map(static fn(string $key): string => (string) __($key), $field->options),
                $scalar,
                $field->required,
            );
        } elseif ($field->type === Field::SECRET) {
            $hasSaved = is_scalar($saved) && (string) $saved !== '';
            $control = Input::make($name, $label)
                ->type('password')
                ->required($field->required && !$hasSaved)
                ->placeholder($hasSaved ? __('admin-payment.driver.secret_saved') : '')
                ->value('');
        } else {
            $control = Input::make($name, $label)
                ->type($field->type === Field::NUMBER ? 'number' : 'text')
                ->required($field->required)
                ->placeholder(self::text($base . 'placeholder') ?? '')
                ->value($scalar);
        }

        return $help !== null ? $control->help($help) : $control;
    }

    /**
     * A closed set: every option on screen while they fit one row, a list beyond that.
     *
     * @param array<int|string, string> $options
     */
    private static function choice(string $name, string $label, array $options, string $value, bool $required): KitField
    {
        if (count($options) <= 4 && ( $required || $value !== '' )) {
            return ButtonGroup::make($name, $label)->options($options)->value($value)->required($required);
        }

        return Select::make($name, $label)->options($options)->value($value)->required($required);
    }

    /** A module translation, or null when the module ships none for the key. */
    private static function text(string $key): ?string
    {
        $text = (string) __($key);

        return $text !== '' && $text !== $key ? $text : null;
    }

    /** @param list<string> $rules */
    private static function field(string $key, array $rules, mixed $saved): Component
    {
        $name = self::PREFIX . $key;
        $label = self::label($key);
        $required = in_array('required', $rules, true);

        if (self::isBoolean($key, $rules)) {
            $switch = SwitchField::make($name, $label)->value(filter_var($saved, FILTER_VALIDATE_BOOLEAN));

            return $key === 'testMode' ? $switch->help(__('admin-payment.driver.test_mode_help')) : $switch;
        }

        foreach ($rules as $rule) {
            if (str_starts_with($rule, 'in:')) {
                $options = array_map('trim', explode(',', substr($rule, 3)));

                return self::choice(
                    $name,
                    $label,
                    array_combine($options, $options),
                    is_scalar($saved) ? (string) $saved : '',
                    $required,
                );
            }
        }

        $input = Input::make($name, $label)->required($required);

        if (self::isSecret($key)) {
            $hasSaved = is_scalar($saved) && (string) $saved !== '';

            // A saved secret is not required again: empty = keep it.
            return $input
                ->type('password')
                ->required($required && !$hasSaved)
                ->placeholder($hasSaved ? __('admin-payment.driver.secret_saved') : '')
                ->value('');
        }

        $numeric = array_intersect($rules, ['numeric', 'integer']) !== [];

        return $input->type($numeric ? 'number' : 'text')->value(is_scalar($saved) ? (string) $saved : '');
    }
}
