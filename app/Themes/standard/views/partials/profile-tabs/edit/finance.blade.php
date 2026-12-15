@php
    $currencyView = config('lk.currency_view');
    $balanceView = format_amount((float) ($user->balance ?? 0));
    $canTopUp = payments()->isTopUpAvailable();
@endphp

<div class="us-form finance" id="us-form-finance">
    <section class="us-group fin-summary">
        <div class="us-row">
            <div class="us-row__label">
                <span class="us-row__hint">{{ __('profile.edit.finance.balance_label') }}</span>
                <span class="fin-summary__amount">
                    {{ $balanceView }}<span class="fin-summary__cur">{{ $currencyView }}</span>
                </span>
            </div>

            <div class="fin-summary__actions">
                @if (\Flute\Core\Modules\Payments\Services\BalanceTransferService::enabled())
                    <x-button type="outline-primary" size="small" class="w-auto" data-modal-open="wallet-transfer-modal">
                        <x-icon path="sl.linear.plain" />
                        {{ __('wallet.transfer.button') }}
                    </x-button>
                @endif
                @if ($canTopUp && config('lk.only_modal'))
                    <x-button type="primary" size="small" class="w-auto" data-modal-open="lk-modal">
                        <x-icon path="tb.outline.plus" />
                        {{ __('profile.edit.payments.top_up') }}
                    </x-button>
                @elseif ($canTopUp)
                    <x-button type="primary" size="small" class="w-auto" href="{{ url('/lk') }}">
                        <x-icon path="tb.outline.plus" />
                        {{ __('profile.edit.payments.top_up') }}
                    </x-button>
                @endif
            </div>
        </div>
    </section>

    <x-tabs name="finance" variant="segment" :scrollable="false" class="finance__tabs">
        <x-slot:headings>
            <x-tab-heading name="finance_balance" :active="true"
                url="{{ url('profile/settings/finance/balance') }}"
                label="{{ __('profile.edit.finance.tabs.balance') }}" />
            <x-tab-heading name="finance_payments"
                url="{{ url('profile/settings/finance/payments') }}"
                label="{{ __('profile.edit.finance.tabs.payments') }}" />
        </x-slot:headings>

        <x-tab-body>
            <x-tab-content name="finance_balance" :active="true" class="lazy-content">
                <div class="fin-skel" aria-hidden="true">
                    <div class="skeleton fin-skel__row"></div>
                    <div class="skeleton fin-skel__row"></div>
                    <div class="skeleton fin-skel__row"></div>
                </div>
            </x-tab-content>

            <x-tab-content name="finance_payments" class="lazy-content">
                <div class="fin-skel" aria-hidden="true">
                    <div class="skeleton fin-skel__row"></div>
                    <div class="skeleton fin-skel__row"></div>
                    <div class="skeleton fin-skel__row"></div>
                </div>
            </x-tab-content>
        </x-tab-body>
    </x-tabs>
</div>
