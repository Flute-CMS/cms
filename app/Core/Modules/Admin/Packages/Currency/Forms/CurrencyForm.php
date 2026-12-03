<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Currency\Forms;

use Flute\Admin\Packages\Currency\Services\CurrencyRateService;
use Flute\Admin\Packages\Currency\Support\CurrencyCodes;
use Flute\Admin\UI\Form\Field;
use Flute\Admin\UI\Form\Fields\ButtonGroup;
use Flute\Admin\UI\Form\Fields\Hidden;
use Flute\Admin\UI\Form\Fields\Input;
use Flute\Admin\UI\Form\Fields\Picker;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\Schema\Component;
use Flute\Core\Database\Entities\Currency;

/**
 * Pure builder for the currency form: no state, no persistence; the handler reads rate_mode to pick the authoritative rate field.
 */
final class CurrencyForm
{
    public static function build(?Currency $currency): Form
    {
        $isEdit = $currency !== null;
        $surfaceUrl =
            '/admin/ui/action?_surface=currency.form&_action=' . ( $isEdit ? 'updateCurrency' : 'saveCurrency' );

        $form = Form::make('currency-form');
        $form->action($surfaceUrl);
        $form->fields(self::fields($currency));

        $form->bind(self::values($currency));

        return $form;
    }

    /**
     * @return list<Field|Component>
     */
    private static function fields(?Currency $currency): array
    {
        $fields = [];
        $unit = [':unit' => (string) config('lk.currency_view')];

        if ($currency !== null) {
            $fields[] = Hidden::make('id')->value((string) $currency->id);
        }

        $code = $currency !== null ? (string) $currency->code : CurrencyCodes::suggested();

        $fields[] = Component::make('grid', 'currency-form-main')
            ->props(['columns' => 2])
            ->children([
                Picker::make('code', __('admin-currency.fields.code.label'))
                    ->options(CurrencyCodes::options())
                    ->single()
                    ->allowCustom()
                    ->required()
                    ->help(__('admin-currency.fields.code.help')),
                Input::make('minimum_value', __('admin-currency.fields.minimum_value.label'))
                    ->type('number')
                    ->required()
                    ->suffix($code)
                    ->help(__('admin-currency.fields.minimum_value.help', [
                        ':max' => self::number((float) config('lk.max_single_amount', 1000000)),
                        ':url' => (string) url('/admin/main-settings#billing~max_single_amount'),
                    ])),
            ]);

        $fields[] = ButtonGroup::make('rate_mode', __('admin-currency.fields.rate_mode.label'))
            ->options([
                'manual' => __('admin-currency.fields.rate_mode.manual'),
                'auto' => __('admin-currency.fields.rate_mode.auto'),
            ])
            ->help(__('admin-currency.fields.rate_mode.popover') . ' ' . self::anchorHelp());

        $fields[] = Component::make('when', 'currency-rate-manual')
            ->props(['field' => 'rate_mode', 'value' => 'manual'])
            ->children([
                Input::make('exchange_rate', __('admin-currency.fields.rate.label'))
                    ->type('number')
                    ->suffix($unit[':unit'])
                    ->placeholder(__('admin-currency.fields.rate.placeholder'))
                    ->help(self::rateHelp($currency)),
            ]);

        $fields[] = Component::make('when', 'currency-rate-auto')
            ->props(['field' => 'rate_mode', 'value' => 'auto'])
            ->children([
                Input::make('rate_markup', __('admin-currency.fields.rate_markup.label'))
                    ->type('number')
                    ->suffix('%')
                    ->placeholder(__('admin-currency.fields.rate_markup.placeholder'))
                    ->help(__('admin-currency.fields.rate_markup.help', $unit)),
            ]);

        $fields[] = Picker::make('preset_amounts', __('admin-currency.fields.preset_amounts.label'))
            ->options(self::presetOptions($currency))
            ->allowCustom()
            ->help(__('admin-currency.fields.preset_amounts.help'));

        $fields[] = Picker::make('gateways', __('admin-currency.fields.gateways.label'))
            ->source('gateways')
            ->help(__('admin-currency.fields.gateways.help'));

        $fields[] = Component::make('button', 'currency-form-submit')->props([
            'type' => 'submit',
            'variant' => 'primary',
            'icon' => 'sl.linear.diskette',
            'label' => $currency !== null ? 'def.save' : 'admin-currency.buttons.add',
        ]);

        return $fields;
    }

    /** Names the currency auto rates follow, computed exactly as {@see CurrencyRateService::updateAutoRates()} does. */
    private static function anchorHelp(): string
    {
        $anchor = CurrencyRateService::anchor();
        if ($anchor === null) {
            return __('admin-currency.fields.anchor.help_none');
        }

        return __('admin-currency.fields.anchor.help', [
            ':code' => $anchor->code,
            ':rate' => self::number($anchor->exchange_rate, 4),
            ':unit' => (string) config('lk.currency_view'),
        ]);
    }

    /** On edit the help shows what the saved rate means in money, so the direction is never guessed. */
    private static function rateHelp(?Currency $currency): string
    {
        $unit = (string) config('lk.currency_view');
        $empty = __('admin-currency.fields.rate.help', [':unit' => $unit]);
        $text =
            $currency === null || $currency->exchange_rate <= 0
                ? $empty
                : __('admin-currency.fields.rate.current', [
                    ':code' => $currency->code,
                    ':rate' => self::number($currency->exchange_rate, 4),
                    ':unit' => $unit,
                    ':price' => self::number(100 / $currency->exchange_rate),
                ]);
        $template = __('admin-currency.fields.rate.current', [
            ':code' => '{code}',
            ':rate' => '{rate}',
            ':unit' => '{unit}',
            ':price' => '{price}',
        ]);

        // Help renders as HTML; admin-rate-preview.js rewrites the span as the rate is typed.
        return sprintf(
            '<span data-flute-rate-preview data-unit="%s" data-nocode="%s" data-template="%s" data-empty="%s">%s</span>',
            e($unit),
            e(__('admin-currency.fields.rate.no_code')),
            e($template),
            e($empty),
            e($text),
        );
    }

    public static function number(float $value, int $decimals = 2): string
    {
        return rtrim(rtrim(number_format($value, $decimals, '.', ' '), '0'), '.');
    }

    /**
     * Round amounts to tap, plus whatever the currency already has (alone when `$withCommon` is off).
     *
     * @return array<string, string>
     */
    private static function presetOptions(?Currency $currency, bool $withCommon = true): array
    {
        $amounts = array_merge(
            $withCommon ? [100, 300, 500, 1000, 2000, 5000] : [],
            $currency?->getPresetAmounts() ?? [],
        );
        sort($amounts);

        $options = [];
        foreach ($amounts as $amount) {
            $plain = rtrim(rtrim(number_format((float) $amount, 2, '.', ''), '0'), '.');
            $options[$plain] = $plain;
        }

        return $options;
    }

    /**
     * @return list<string>
     */
    private static function selectedGatewayIds(?Currency $currency): array
    {
        if ($currency === null) {
            return [];
        }

        $ids = [];
        foreach ($currency->paymentGateways as $gateway) {
            $ids[] = (string) $gateway->id;
        }

        return $ids;
    }

    /**
     * @return array<string, mixed>
     */
    private static function values(?Currency $currency): array
    {
        if ($currency === null) {
            return [
                'code' => CurrencyCodes::suggested(),
                'minimum_value' => 1,
                'rate_mode' => 'manual',
                'rate_markup' => 0,
            ];
        }

        return [
            'id' => $currency->id,
            'code' => $currency->code,
            'minimum_value' => $currency->minimum_value,
            'rate_mode' => $currency->auto_rate ? 'auto' : 'manual',
            'exchange_rate' => $currency->exchange_rate,
            'rate_markup' => $currency->rate_markup,
            'preset_amounts' => array_keys(self::presetOptions($currency, false)),
            'gateways' => self::selectedGatewayIds($currency),
        ];
    }
}
