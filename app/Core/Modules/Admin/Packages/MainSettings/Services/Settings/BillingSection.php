<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\MainSettings\Services\Settings;

use Flute\Admin\UI\Home\Setup\SetupChecklist;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Settings\SettingDefinition;
use Flute\Admin\UI\Settings\SettingsSection;

/**
 * Balance and top-up: payment options nest under the balance toggle and apply only while it is on.
 */
final class BillingSection extends SectionProvider
{
    protected function sectionId(): string
    {
        return 'billing';
    }

    protected function section(): SettingsSection
    {
        return $this
            ->makeSection('sl.linear.wallet', 45)
            ->navGroup(self::N . 'money')
            ->docs(self::G . 'balance', 'site/settings-money#billing')
            ->notice(static function (): ?Component {
                if (!config('app.balance_enabled', true) || SetupChecklist::paymentsReady()) {
                    return null;
                }

                return Component::make('alert', 'settings-billing-payments')
                    ->props([
                        'variant' => 'warning',
                        'title' => 'admin-main-settings.notices.balance_title',
                        'text' => 'admin-main-settings.notices.balance_text',
                    ])
                    ->children(
                        user()->can('admin.payments')
                            ? [
                                Component::make('button', 'settings-billing-payments-add')->props([
                                    'label' => 'admin-main-settings.notices.balance_action',
                                    'variant' => 'secondary',
                                    'href' => (string) url('/admin/payment/gateways/add'),
                                ]),
                            ] : [],
                    );
            });
    }

    protected function definitions(): array
    {
        return [
            $this
                ->defG('app.balance_enabled')
                ->group(self::G . 'balance')
                ->control('switch')
                ->label(self::L . 'balance_enabled')
                ->help(self::H . 'balance_enabled')
                ->default(true),
            $this
                ->defG('lk.currency_view')
                ->input('currency_view')
                ->group(self::G . 'balance')
                ->within('balance_enabled')
                ->required()
                ->default('FC')
                ->label(self::L . 'currency_view')
                ->placeholder(self::P . 'currency_view')
                ->help(self::H . 'currency_view'),
            $this
                ->defG('lk.only_modal')
                ->input('lk_only_modal')
                ->group(self::G . 'balance')
                ->within('balance_enabled')
                ->control('switch')
                ->label(self::L . 'lk_only_modal')
                ->help(self::H . 'lk_only_modal'),
            $this
                ->defG('lk.step_mode')
                ->input('lk_step_mode')
                ->group(self::G . 'balance')
                ->within('balance_enabled')
                ->control('switch')
                ->label(self::L . 'lk_step_mode')
                ->help(self::H . 'lk_step_mode'),
            $this
                ->defG('lk.pay_in_new_window')
                ->input('pay_in_new_window')
                ->group(self::G . 'balance')
                ->within('balance_enabled')
                ->control('switch')
                ->label(self::L . 'pay_in_new_window')
                ->help(self::H . 'pay_in_new_window'),
            $this
                ->defG('lk.guest_topup')
                ->input('guest_topup')
                ->group(self::G . 'balance')
                ->within('balance_enabled')
                ->control('switch')
                ->label(self::L . 'guest_topup')
                ->help(self::H . 'guest_topup'),
            $this
                ->defG('lk.max_single_amount')
                ->input('max_single_amount')
                ->group(self::G . 'balance')
                ->within('balance_enabled')
                ->control('number')
                ->props(['min' => 1])
                ->label(self::L . 'max_single_amount')
                ->placeholder(self::P . 'max_single_amount')
                ->help(self::H . 'max_single_amount'),
            $this
                ->defG('lk.oferta_view')
                ->input('oferta_view')
                ->group(self::G . 'balance')
                ->within('balance_enabled')
                ->control('switch')
                ->label(self::L . 'oferta_view')
                ->help(self::H . 'oferta_view'),
            ...$this->topUpWindow(),
            ...$this->transferAndFraud(),
        ];
    }

    /** @return list<SettingDefinition> */
    private function topUpWindow(): array
    {
        $def = fn(string $key): SettingDefinition => $this
            ->defG('lk.' . $key)
            ->input($key)
            ->group(self::G . 'topup_window')
            ->within('balance_enabled')
            ->label(self::L . $key)
            ->help(self::H . $key);

        return [
            $def('quick_amounts')
                ->control('list')
                ->props(['type' => 'number', 'min' => 1, 'maxItems' => 6])
                ->default([100, 300, 500, 1000, 2500]),
            $def('currency_select')->control('switch')->default(true),
            $def('methods_order')
                ->control('select')
                ->options([
                    'site' => 'admin-main-settings.options.methods_order.site',
                    'popular' => 'admin-main-settings.options.methods_order.popular',
                    'fee' => 'admin-main-settings.options.methods_order.fee',
                ])
                ->default('site'),
            $def('methods_grouped')->control('switch')->default(true),
        ];
    }

    /** @return list<SettingDefinition> */
    private function transferAndFraud(): array
    {
        $number = fn(string $key): SettingDefinition => $this
            ->defG('lk.' . $key)
            ->input($key)
            ->group(self::G . 'transfers')
            ->within('balance_enabled')
            ->when('transfer_enabled')
            ->control('number')
            ->props(['min' => 0])
            ->label(self::L . $key)
            ->placeholder(self::P . $key);

        return [
            $this
                ->defG('lk.transfer_enabled')
                ->input('transfer_enabled')
                ->group(self::G . 'transfers')
                ->within('balance_enabled')
                ->control('switch')
                ->label(self::L . 'transfer_enabled')
                ->help(self::H . 'transfer_enabled')
                ->default(false),
            $number('transfer_min'),
            $number('transfer_max'),
            $number('transfer_daily_limit')->help(self::H . 'transfer_daily_limit'),
            $number('transfer_fee_percent')->props(['min' => 0, 'max' => 100])->help(self::H . 'transfer_fee_percent'),
            $this
                ->defG('lk.chargeback_auto_ban')
                ->input('chargeback_auto_ban')
                ->group(self::G . 'fraud')
                ->within('balance_enabled')
                ->control('switch')
                ->label(self::L . 'chargeback_auto_ban')
                ->help(self::H . 'chargeback_auto_ban')
                ->default(false),
            $this
                ->defG('lk.dispute_debit_on_open')
                ->input('dispute_debit_on_open')
                ->group(self::G . 'fraud')
                ->within('balance_enabled')
                ->control('switch')
                ->label(self::L . 'dispute_debit_on_open')
                ->help(self::H . 'dispute_debit_on_open')
                ->default(false),
        ];
    }
}
