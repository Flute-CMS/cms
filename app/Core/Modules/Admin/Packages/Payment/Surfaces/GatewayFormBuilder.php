<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Surfaces;

use Flute\Admin\Packages\Currency\Support\CurrencyCodes;
use Flute\Admin\Packages\Payment\Support\DriverFields;
use Flute\Admin\Packages\Payment\Support\GatewayCurrencies;
use Flute\Admin\UI\Form\Fields\File;
use Flute\Admin\UI\Form\Fields\Input;
use Flute\Admin\UI\Form\Fields\Picker;
use Flute\Admin\UI\Form\Fields\Textarea;
use Flute\Admin\UI\Onboarding\Docs;
use Flute\Admin\UI\Schema\Component;
use Flute\Core\Database\Entities\Currency;
use Flute\Core\Database\Entities\PaymentGateway;
use Flute\Core\Modules\Payments\Gateway\GatewayRegistry;
use Flute\Core\Modules\Payments\Gateway\PaymentMethod;
use Flute\Core\Modules\Payments\Gateway\PaymentMethods;

/**
 * Field groups of a payment gateway, shared by the connect wizard and the gateway page.
 */
final class GatewayFormBuilder
{
    public const FORM_ID = 'gateway-form';

    public static function nameField(string $value): Input
    {
        return Input::make('name', __('admin-payment.fields.name.label'))
            ->placeholder(__('admin-payment.fields.name.placeholder'))
            ->help(__('admin-payment.fields.name.help'))
            ->required()
            ->value($value);
    }

    /**
     * What the player sees on the top-up page besides the name: description and logo.
     *
     * @return list<Component>
     */
    public static function checkoutFields(?PaymentGateway $gateway = null): array
    {
        return [
            Textarea::make('description', __('admin-payment.fields.description.label'))
                ->rows(2)
                ->placeholder(__('admin-payment.fields.description.placeholder'))
                ->help(__('admin-payment.fields.description.help'))
                ->value($gateway->description ?? ''),
            File::make('image', __('admin-payment.fields.image.label'))
                ->image()
                ->accept('image/*')
                ->value($gateway->image ?? ''),
        ];
    }

    /** Fee / bonus / minimum — rarely changed, so they live under "More options". */
    public static function amountFields(?PaymentGateway $gateway = null): Component
    {
        return Component::make('grid', self::FORM_ID . '-amounts')
            ->props(['columns' => 3])
            ->children([
                Input::make('fee', __('admin-payment.fields.fee.label'))
                    ->type('number')
                    ->suffix('%')
                    ->placeholder('0')
                    ->help(__('admin-payment.fields.fee.help'))
                    ->value($gateway !== null ? (string) $gateway->fee : ''),
                Input::make('bonus', __('admin-payment.fields.bonus.label'))
                    ->type('number')
                    ->suffix('%')
                    ->placeholder('0')
                    ->help(__('admin-payment.fields.bonus.help', [':unit' => config('lk.currency_view')]))
                    ->value($gateway !== null ? (string) $gateway->bonus : ''),
                Input::make('minimum_amount', __('admin-payment.fields.minimum_amount.label'))
                    ->type('number')
                    ->placeholder(__('admin-payment.fields.minimum_amount.placeholder'))
                    ->help(__('admin-payment.fields.minimum_amount.help', [':unit' => config('lk.currency_view')]))
                    ->value($gateway?->minimumAmount !== null ? (string) $gateway->minimumAmount : ''),
            ]);
    }

    public static function currencyField(?PaymentGateway $gateway): Picker
    {
        $help = array_filter([
            (string) __('admin-payment.fields.currencies.description'),
            $gateway !== null ? self::supportedCurrencies($gateway->adapter) : '',
            user()->can('admin.currency')
                ? (string) __('admin-payment.fields.currencies.new', [':url' => (string) url('/admin/currency')])
                : '',
        ]);

        return Picker::make('currencies', __('admin-payment.fields.currencies.title'))
            ->options(self::currencyOptions())
            ->help(implode(' ', $help))
            ->value($gateway !== null ? self::selectedCurrencyIds($gateway) : []);
    }

    /**
     * The driver's payment methods, each turned on a button of its own in the top-up window, in the
     * order picked. Null when the driver declares none.
     */
    public static function methodsField(string $adapter, ?PaymentGateway $gateway): ?Picker
    {
        $options = [];
        foreach (PaymentMethods::declared($adapter) as $method) {
            $limits = array_filter([
                $method->currencies !== [] ? implode(', ', $method->currencies) : null,
                $method->min !== null ? '≥ ' . $method->min : null,
                $method->max !== null ? '≤ ' . $method->max : null,
            ]);
            $options[$method->id] = ['label' => (string) __($method->name), 'desc' => implode(' · ', $limits)];
        }

        return $options === []
            ? null
            : Picker::make('methods', __('admin-payment.fields.methods.label'))
                ->options($options)
                ->help(__('admin-payment.fields.methods.help'))
                ->value(array_map(
                    static fn(PaymentMethod $method): string => $method->id,
                    $gateway !== null ? PaymentMethods::enabled($gateway) : [],
                ));
    }

    /**
     * A fee and a bonus of each declared method, apart from the gateway's: empty — the gateway's.
     * The invoice keeps the percent it was created with. Null when the driver declares no method.
     */
    public static function methodRatesField(string $adapter, ?PaymentGateway $gateway): ?Component
    {
        $saved = [];
        foreach ($gateway->methods ?? [] as $entry) {
            if (is_array($entry) && is_string($entry['id'] ?? null)) {
                $saved[$entry['id']] = $entry;
            }
        }

        $inputs = [];
        foreach (PaymentMethods::declared($adapter) as $method) {
            $name = (string) __($method->name);
            foreach (['fee', 'bonus'] as $key) {
                $inputs[] = Input::make('method_' . $key . '__' . $method->id, __('admin-payment.fields.method_'
                . $key
                . '.label', [':method' => $name]))
                    ->type('number')
                    ->suffix('%')
                    ->placeholder($gateway !== null ? (string) $gateway->{$key} : '0')
                    ->value(isset($saved[$method->id][$key]) ? (string) $saved[$method->id][$key] : '');
            }
        }

        return (
            $inputs === []
                ? null
                : Component::make('section', self::FORM_ID . '-method-rates')
                    ->props(['title' => 'admin-payment.fields.method_rates.label'])
                    ->children([Component::make('grid', self::FORM_ID . '-method-rates-grid')
                        ->props(['columns' => 2])
                        ->children($inputs)])
        );
    }

    /**
     * A currency created right in the connect wizard: which one (of those the
     * provider charges in), its rate and its minimum.
     *
     * @return list<Component>
     */
    public static function newCurrencyFields(string $driver, string $code): array
    {
        $w = 'admin-payment.wizard.currency.';
        $unit = (string) config('lk.currency_view');
        $codes = array_filter(
            CurrencyCodes::options(),
            static fn(string $iso): bool => GatewayCurrencies::refusal($driver, $iso) === null,
            ARRAY_FILTER_USE_KEY,
        );

        return [
            Component::make('grid', 'gateway-add-new-currency')
                ->props(['columns' => 3])
                ->children([
                    Picker::make('new_code', __($w . 'code'))
                        ->options($codes)
                        ->single()
                        ->allowCustom()
                        ->help(__($w . 'code_help'))
                        ->value($code),
                    Input::make('new_rate', __($w . 'rate'))
                        ->type('number')
                        ->suffix($unit)
                        ->help(__($w . 'rate_help', [':unit' => $unit]))
                        ->value('1'),
                    Input::make('new_minimum', __($w . 'minimum'))
                        ->type('number')
                        ->help(__($w . 'minimum_help'))
                        ->value('1'),
                ]),
        ];
    }

    /** "Accepts only: RUB, USD." for a gateway driver that names its currencies, '' otherwise. */
    public static function supportedCurrencies(string $adapter): string
    {
        $definition = DriverFields::definition($adapter);
        $currencies = $definition !== null ? $definition->currencies : [];

        return (
            $currencies !== []
                ? (string) __('admin-payment.currencies.supported', [':list' => implode(', ', $currencies)])
                : ''
        );
    }

    /**
     * The driver's own keys with what belongs next to them: where to get them (a
     * gateway driver's `docs`) and a warning while the saved gateway is in test mode.
     * The add wizard leaves the warning out: a first connection starts in test mode and the switch says so.
     *
     * @param array<string, mixed> $saved
     * @return list<Component>
     */
    public static function keyFields(string $adapter, array $saved = [], bool $warnTestMode = true): array
    {
        $fields = DriverFields::for($adapter, $saved);
        $definition = DriverFields::definition($adapter);
        if ($definition === null || $fields === []) {
            return $fields;
        }

        $lead = [];
        if ($warnTestMode && filter_var($saved['testMode'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $lead[] = Component::make('alert', 'gateway-test-mode')->props([
                'variant' => 'warning',
                'title' => 'admin-payment.driver.test_mode_on',
                'text' => 'admin-payment.driver.test_mode_warning',
            ]);
        }
        $links = [];
        if (preg_match('#^https://#i', (string) $definition->docs) === 1) {
            $links[] = Component::make('link', 'gateway-docs')->props([
                'label' => 'admin-payment.driver.docs',
                'href' => (string) $definition->docs,
                'target' => '_blank',
                'icon' => 'sl.linear.key',
                'variant' => 'ghost',
            ]);
        }
        $links[] = Component::make('link', 'gateway-guide')->props([
            'label' => 'admin-payment.driver.guide',
            'href' => Docs::url('start/payments#gateway'),
            'target' => '_blank',
            'icon' => 'sl.linear.book',
            'variant' => 'ghost',
        ]);
        $lead[] = Component::make('stack', 'gateway-links')
            ->props(['direction' => 'horizontal', 'gap' => 'sm'])
            ->children($links);

        return [...$lead, ...$fields];
    }

    /**
     * The URLs the provider's dashboard asks for, each with a copy button.
     *
     * @return list<Component>
     */
    public static function integrationRows(string $adapter): array
    {
        return [
            Component::make('copy-row')->props([
                'label' => 'admin-payment.integration.webhook',
                'value' => app(GatewayRegistry::class)->webhookUrl($adapter),
                'hint' => DriverFields::definition($adapter)?->allowsGet === true
                    ? 'admin-payment.integration.webhook_hint_get'
                    : 'admin-payment.integration.webhook_hint',
            ]),
            Component::make('copy-row')->props([
                'label' => 'admin-payment.integration.success',
                'value' => (string) url('/lk/success'),
                'hint' => 'admin-payment.integration.success_hint',
            ]),
            Component::make('copy-row')->props([
                'label' => 'admin-payment.integration.fail',
                'value' => (string) url('/lk/fail'),
                'hint' => 'admin-payment.integration.fail_hint',
            ]),
        ];
    }

    /** @return array<int, string> currency id => code */
    public static function currencyOptions(): array
    {
        $options = [];
        foreach (Currency::findAll() as $currency) {
            $options[(string) $currency->id] = (string) $currency->code;
        }

        return $options;
    }

    /**
     * Ids of the currencies this gateway is offered in (the M2M lives on Currency).
     *
     * @return list<string>
     */
    public static function selectedCurrencyIds(PaymentGateway $gateway): array
    {
        $ids = [];
        foreach (Currency::findAll() as $currency) {
            if ($currency->hasPayment($gateway)) {
                $ids[] = (string) $currency->id;
            }
        }

        return $ids;
    }
}
