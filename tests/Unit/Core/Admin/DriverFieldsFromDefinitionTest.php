<?php

declare(strict_types = 1);

namespace Flute\Core\Validator {
    if (!function_exists(__NAMESPACE__ . '\\__')) {
        function __(string $key, array|string $replacements = [], ?string $locale = null): string
        {
            return $key;
        }
    }
}

namespace Flute\Admin\Packages\Payment\Support {
    use Flute\Tests\Unit\Core\Http\Fixtures\NoFlashHttpValidator;

    if (!function_exists(__NAMESPACE__ . '\\validator')) {
        function validator(): NoFlashHttpValidator
        {
            return new NoFlashHttpValidator();
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\__')) {
        function __(string $key, array|string $replacements = [], ?string $locale = null): string
        {
            return $key;
        }
    }
}

namespace Flute\Tests\Unit\Core\Admin {
    use Flute\Admin\Packages\Payment\Support\DriverFields;
    use Flute\Admin\UI\Schema\Component;
    use Flute\Core\Modules\Payments\Gateway\Field;
    use Flute\Core\Modules\Payments\Gateway\GatewayDefinition;
    use Flute\Tests\Support\FluteTestCase;

    /**
     * A gateway driver's settings form comes from its definition: the declared type
     * picks the control, and a secret is a secret because the driver said so — not
     * because its key looks like one.
     */
    final class DriverFieldsFromDefinitionTest extends FluteTestCase
    {
        public function test_every_field_type_becomes_its_control_and_test_mode_is_appended(): void
        {
            $fields = $this->byName(DriverFields::fromDefinition($this->definition(), [
                'merchant' => 'm-1',
                'pin' => 'saved-pin',
                'retries' => 3,
                'sandboxHost' => true,
                'algo' => 'sha256',
                'testMode' => true,
                'leftover' => 'not declared',
            ]));

            self::assertSame(
                [
                    'settings__merchant',
                    'settings__pin',
                    'settings__retries',
                    'settings__sandboxHost',
                    'settings__algo',
                    'settings__testMode',
                ],
                array_keys($fields),
                'only declared settings are shown, the test switch comes last',
            );

            self::assertSame(['field-input', 'text'], $this->kind($fields['settings__merchant']));
            self::assertSame('m-1', $fields['settings__merchant']->getProp('value'));
            self::assertTrue($fields['settings__merchant']->getProp('required'));

            self::assertSame(['field-input', 'password'], $this->kind($fields['settings__pin']));
            self::assertSame(['field-input', 'number'], $this->kind($fields['settings__retries']));
            self::assertSame('3', $fields['settings__retries']->getProp('value'));

            self::assertSame('field-switch', $fields['settings__sandboxHost']->getType());
            self::assertTrue($fields['settings__sandboxHost']->getProp('value'));

            // Two options fit one row: a segmented choice, not a dropdown.
            self::assertSame('field-buttongroup', $fields['settings__algo']->getType());
            self::assertSame(['md5', 'sha256'], array_keys($fields['settings__algo']->getProp('options')));
            self::assertSame('sha256', $fields['settings__algo']->getProp('value'));

            self::assertSame('field-switch', $fields['settings__testMode']->getType());
            self::assertTrue($fields['settings__testMode']->getProp('value'));
            self::assertSame('admin-payment.driver.test_mode_help', $fields['settings__testMode']->getProp('help'));
        }

        public function test_saved_secret_never_reaches_the_form_and_is_not_required_again(): void
        {
            $components = DriverFields::fromDefinition($this->definition(), ['pin' => 'saved-pin']);
            $pin = $this->byName($components)['settings__pin'];

            self::assertSame('', $pin->getProp('value'));
            self::assertFalse($pin->getProp('required'), 'an empty input keeps the saved secret');
            self::assertSame('admin-payment.driver.secret_saved', $pin->getProp('placeholder'));
            self::assertStringNotContainsString(
                'saved-pin',
                (string) json_encode(array_map(static fn(Component $c): array => $c->toArray(), $components)),
            );

            $empty = $this->byName(DriverFields::fromDefinition($this->definition(), []))['settings__pin'];
            self::assertTrue($empty->getProp('required'), 'nothing saved yet: the secret must be entered');
        }

        public function test_definition_without_test_mode_gets_no_switch_and_defaults_fill_empty_values(): void
        {
            $fields = $this->byName(DriverFields::fromDefinition($this->definition()->withoutTestMode(), []));

            self::assertArrayNotHasKey('settings__testMode', $fields);
            self::assertSame('md5', $fields['settings__algo']->getProp('value'));
            self::assertSame('2', $fields['settings__retries']->getProp('value'));
        }

        public function test_how_to_open_the_payment_is_asked_only_of_a_driver_with_a_widget(): void
        {
            self::assertArrayNotHasKey(
                'settings__checkoutMode',
                $this->byName(DriverFields::fromDefinition($this->definition(), [])),
            );
            self::assertArrayNotHasKey('checkoutMode', DriverFields::rulesOf($this->definition()));

            $widget = $this->definition()->widget();
            $fields = $this->byName(DriverFields::fromDefinition($widget, []));
            self::assertSame('page', $fields['settings__checkoutMode']->getProp('value'), 'the page stays the default');
            self::assertSame(
                'widget',
                $this->byName(DriverFields::fromDefinition($widget, [
                    'checkoutMode' => 'widget',
                ]))['settings__checkoutMode']->getProp('value'),
            );
            $rules = DriverFields::rulesOf($widget);
            self::assertSame(['in:page,widget'], $rules['checkoutMode']);
            self::assertNotSame(
                [],
                DriverFields::validate(['checkoutMode' => $rules['checkoutMode']], ['checkoutMode' => 'popup']),
            );
        }

        public function test_labels_fall_back_to_the_key_when_the_module_has_no_translation(): void
        {
            $fields = $this->byName(DriverFields::fromDefinition($this->definition(), []));

            self::assertSame('Merchant', $fields['settings__merchant']->getProp('label'));
            self::assertSame('Sandbox host', $fields['settings__sandboxHost']->getProp('label'));
            self::assertNull($fields['settings__merchant']->getProp('help'));
        }

        public function test_rules_follow_the_declared_types_and_validate_posted_settings(): void
        {
            $rules = DriverFields::rulesOf($this->definition());

            self::assertSame(['merchant', 'pin', 'retries', 'sandboxHost', 'algo', 'testMode'], array_keys($rules));
            self::assertContains('required', $rules['merchant']);
            self::assertContains('max-str-len:64', $rules['merchant'], 'the driver may add rules of its own');
            self::assertContains('numeric', $rules['retries']);
            self::assertContains('boolean', $rules['sandboxHost']);
            self::assertContains('in:md5,sha256', $rules['algo']);
            self::assertSame(['boolean'], $rules['testMode']);

            $valid = [
                'merchant' => 'm-1',
                'pin' => '1234',
                'retries' => '3',
                'sandboxHost' => false,
                'algo' => 'md5',
                'testMode' => true,
            ];
            self::assertSame([], DriverFields::validate($rules, $valid));

            self::assertSame(
                ['settings__merchant'],
                array_keys(DriverFields::validate($rules, ['merchant' => ''] + $valid)),
            );
            self::assertSame(
                ['settings__retries'],
                array_keys(DriverFields::validate($rules, ['retries' => 'many'] + $valid)),
            );
            self::assertSame(
                ['settings__algo'],
                array_keys(DriverFields::validate($rules, ['algo' => 'crc32'] + $valid)),
            );
            self::assertSame(
                ['settings__merchant'],
                array_keys(DriverFields::validate($rules, [
                    'merchant' => str_repeat('m', 65),
                ] + $valid)),
            );
            self::assertSame(
                [],
                DriverFields::validate($rules, ['retries' => null] + $valid),
                'an optional number may stay empty',
            );
        }

        public function test_a_field_shown_with_a_toggle_sits_in_its_when_group_and_keyed_mode_adds_no_switch(): void
        {
            $fields = DriverFields::fromDefinition(
                GatewayDefinition::make('Declared')
                    ->testModeByKeys()
                    ->fields(Field::toggle('receipt'), Field::text('receiptEmail')->shownWith('receipt')),
            );

            self::assertCount(2, $fields, 'keys set the mode: no test switch is appended');
            self::assertSame('when', $fields[1]->getType());
            self::assertSame('settings__receipt', $fields[1]->getProp('field'));
            self::assertNull($fields[1]->getProp('value'));
            self::assertSame('settings__receiptEmail', $fields[1]->getChildren()[0]->getProp('name'));
        }

        public function test_select_of_numeric_codes_takes_the_posted_code(): void
        {
            $rules = DriverFields::rulesOf(GatewayDefinition::make('Declared')->fields(Field::select('vat', [
                '1' => 'declared.vat.1',
                '12' => 'declared.vat.12',
            ])->default('1')));

            self::assertContains('in:1,12', $rules['vat']);
            self::assertSame([], DriverFields::validate($rules, ['vat' => '12', 'testMode' => false]));
            self::assertSame(
                ['settings__vat'],
                array_keys(DriverFields::validate($rules, ['vat' => '13', 'testMode' => false])),
            );
        }

        public function test_secret_keys_are_the_declared_ones_whatever_they_are_called(): void
        {
            self::assertSame(['pin'], DriverFields::secretsOf($this->definition()));
        }

        private function definition(): GatewayDefinition
        {
            return GatewayDefinition::make('Declared')->fields(
                Field::text('merchant')->required()->rules('max-str-len:64'),
                Field::secret('pin')->required(),
                Field::number('retries')->default(2),
                Field::toggle('sandboxHost'),
                Field::select('algo', ['md5' => 'declared.algo.md5', 'sha256' => 'declared.algo.sha256'])->default(
                    'md5',
                ),
            );
        }

        /**
         * @param list<Component> $components
         * @return array<string, Component>
         */
        private function byName(array $components): array
        {
            $named = [];
            foreach ($components as $component) {
                $named[(string) $component->getProp('name')] = $component;
            }

            return $named;
        }

        /** @return array{0: string, 1: mixed} */
        private function kind(Component $component): array
        {
            return [$component->getType(), $component->getProp('type')];
        }
    }
}
