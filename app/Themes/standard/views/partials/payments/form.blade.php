@php
    /**
     * Shared top-up form for the page and the modal. lk-payment.js binds to the
     * ids and data-lk-* hooks below; keep them when changing markup.
     *
     * @var string $mode page|modal
     */
    $isGuest = $isGuest ?? !user()->isLoggedIn();
    $recipientTargets = $recipientTargets ?? [];
    $hasGateways = !empty($currencyGateways[$currency]);
    $isConfigured = count($currencies) > 0 && $hasGateways && (!$isGuest || $recipientTargets !== []);
    // lk.step_mode: on a phone the sheet splits into "who, amount, method" and
    // "summary + pay" with a back arrow; wider screens always show one form.
    $progressive = (bool) config('lk.step_mode', false);
    $currencyView = (string) config('lk.currency_view', 'FC');
    $balance = $isGuest ? 0.0 : (float) user()->getCurrentUser()->balance;

    $defaultGateway = null;
    if ($hasGateways) {
        $keys = array_keys($currencyGateways[$currency]);
        $defaultGateway = $gateway ?? $keys[0];
    }


    $jsConfig = [
        'nativeWire' => [
            'enabled' => true,
            'surface' => \Flute\Core\Modules\Payments\Wire\PaymentWireSurface::ID,
            'endpoint' => (string) url('/wire'),
            'actions' => ['purchase' => 'purchase', 'promo' => 'promo', 'recalc' => 'recalc', 'recipient' => 'recipient'],
        ],
        'currencies' => $currencies,
        'gateways' => $currencyGateways,
        'exchangeRates' => $currencyExchangeRates,
        'minimumAmounts' => $currencyMinimumAmounts,
        'currencyView' => $currencyView,
        'ofertaView' => (bool) config('lk.oferta_view'),
        'maxAmount' => (float) config('lk.max_single_amount', 1000000),
        'mode' => $mode,
        'progressive' => $progressive,
        'presets' => $currencyPresets ?? [],
        'balance' => $balance,
        'guest' => $isGuest,
        'locale' => app()->getLang(),
        'i18n' => [
            'min_error' => __('lk.min_error'),
            'max_error' => __('lk.max_error'),
            'pay_cta' => __('lk.pay_cta'),
            'top_up_button' => __('lk.top_up_button'),
            'step_of' => __('lk.step_of'),
            'method_not_selected' => __('lk.method_not_selected'),
            'promo_applied_bonus' => __('lk.promo_applied_bonus'),
            'receive_bonus' => __('lk.receive_bonus'),
            'promo_invalid' => __('lk.promo_invalid'),
            'redirecting' => __('lk.redirecting'),
            'fee_percent' => __('lk.fee_percent'),
            'no_fee' => __('lk.no_fee'),
            'bonus_percent' => __('lk.bonus_percent'),
            'min_from' => __('lk.min_from'),
            'max_to' => __('lk.max_to'),
            'network_error' => __('lk.network_error'),
            'unavailable' => __('lk.pay.unavailable'),
            'amount_from' => __('lk.amount_from'),
            'amount_range' => __('lk.amount_range'),
            'reason_recipient' => __('lk.reason.recipient'),
            'reason_method' => __('lk.reason.method'),
            'reason_amount' => __('lk.reason.amount'),
            'reason_promo' => __('lk.reason.promo'),
            'recipient_searching' => __('lk.recipient.searching'),
            'recipient_too_many' => __('lk.recipient.too_many'),
        ],
    ];
@endphp

<div class="lk lk--{{ $mode }} {{ $progressive ? 'lk--progressive' : '' }} {{ $isGuest ? 'lk--guest' : '' }}" id="lk-app"
    data-config='@json($jsConfig)'>
    @if (!$isConfigured)
        @php($needsLogin = $isGuest && $hasGateways)
        <div class="lk-empty">
            <span class="lk-empty__icon"><x-icon path="sl.linear.wallet" /></span>
            <h3 class="lk-empty__title">{{ __($needsLogin ? 'lk.sign_in_title' : 'lk.payments_not_configured') }}</h3>
            @php($canConnect = user()->can('admin.payments'))
            <p class="lk-empty__text">{{ __($needsLogin ? 'lk.sign_in_text' : ($canConnect ? 'lk.payments_not_configured_admin' : 'lk.payments_not_configured_text')) }}</p>
            <div class="lk-empty__actions">
                @if ($canConnect)
                    <x-button type="primary" size="small" href="{{ url('/admin/payment/gateways/add') }}" hx-boost="false">
                        {{ __('lk.connect_gateway') }}
                    </x-button>
                @elseif ($needsLogin)
                    <x-button type="primary" size="small" href="{{ url('/login') }}">{{ __('def.login') }}</x-button>
                @endif
                @if ($mode === 'modal')
                    <x-button type="outline-primary" size="small" data-modal-close="lk-modal">{{ __('def.close') }}</x-button>
                @else
                    <x-button type="outline-primary" size="small" href="{{ url('/') }}">{{ __('lk.status.to_home') }}</x-button>
                @endif
            </div>
        </div>
    @else
        {{-- No data-wire-*: flute-ui submit would double-fire with lk-payment.js. --}}
        <form id="lk-form" class="lk-form" aria-label="{{ __('lk.payment_form') }}" novalidate>
            <header class="lk-head">
                <button type="button" class="lk-head__back" data-lk-back aria-label="{{ __('lk.step_back') }}">
                    <x-icon path="sl.linear.arrow-left" />
                </button>
                <h2 class="lk-head__title">{{ __('lk.title') }}</h2>
                <span class="lk-head__step" data-lk-step-label></span>
                @unless ($isGuest)
                    <p class="lk-head__balance">
                        <x-icon path="sl.linear.wallet" aria-hidden="true" />
                        <span>{{ __('lk.balance_now') }}</span>
                        <b>{{ number_format($balance, fmod($balance, 1.0) == 0.0 ? 0 : 2, '.', ' ') }} {{ $currencyView }}</b>
                    </p>
                @endunless
                @if (count($currencies) > 1)
                    @if (count($currencies) <= 4)
                        <div class="lk-cur" role="radiogroup" aria-label="{{ __('lk.select_currency') }}">
                            @foreach ($currencies as $code)
                                <label class="lk-cur__item">
                                    <input type="radio" name="currency" value="{{ $code }}" @checked($code === $currency) />
                                    <span>{{ $code }}</span>
                                </label>
                            @endforeach
                        </div>
                    @else
                        <div class="lk-head__select">
                            <x-fields.select name="currency" id="lk-currency" :options="array_combine($currencies, $currencies)"
                                :value="$currency" :searchable="false" :aria-label="__('lk.select_currency')" />
                        </div>
                    @endif
                @else
                    <input type="hidden" name="currency" value="{{ $currency }}" />
                @endif
            </header>

            <div class="lk-layout">
                <div class="lk-pane lk-pane--methods" data-lk-stage="1">
                    @include('flute::partials.payments.methods')
                </div>

                <div class="lk-side">
                    <div class="lk-pane lk-pane--fill" data-lk-stage="1">
                        @include('flute::partials.payments.bonus-note')
                        @if ($isGuest)
                            @include('flute::partials.payments.recipient')
                        @endif
                        @include('flute::partials.payments.amount')

                        @foreach ($gatewayFields ?? [] as $gwAdapter => $gwFieldsHtml)
                            <div class="lk-gw-fields" data-lk-gw-fields="{{ $gwAdapter }}" @unless ($gwAdapter === $defaultGateway) hidden @endunless>
                                {!! $gwFieldsHtml !!}
                            </div>
                        @endforeach

                        @include('flute::partials.payments.promo')
                    </div>

                    @include('flute::partials.payments.summary')
                </div>

                <div class="lk-next">
                    <x-button type="primary" size="large" :block="true" data-lk-next>
                        {{ __('lk.step_next') }}
                    </x-button>
                </div>
            </div>
        </form>

        <template data-lk-tpl="redirect">
            <div class="lk-redirect" role="status">
                <x-spinner size="lg" />
                <p class="lk-redirect__title">{{ __('lk.redirecting') }}</p>
                <p class="lk-redirect__text">{{ __('lk.keep_open') }}</p>
            </div>
        </template>

        {{-- A gateway's widget over the form: our frame runs it, the invoice decides when the balance is topped up. --}}
        <x-modal id="lk-widget" :inline="true" size="md" :title="__('lk.widget.title')">
            <div class="lk-widget" data-lk-widget data-title="{{ __('lk.widget.title') }}" data-success="{{ url('/lk/success') }}">
                <div class="lk-widget__state" data-lk-widget-state="loading" role="status">
                    <x-spinner size="lg" />
                    <p class="lk-widget__title">{{ __('lk.widget.loading') }}</p>
                </div>
                <div class="lk-widget__frame" data-lk-widget-frame></div>
                <div class="lk-widget__state" data-lk-widget-state="waiting" role="status" hidden>
                    <x-spinner size="lg" />
                    <p class="lk-widget__title">{{ __('lk.widget.waiting') }}</p>
                    <p class="lk-widget__text">{{ __('lk.widget.waiting_text') }}</p>
                </div>
                <div class="lk-widget__state" data-lk-widget-state="done" role="status" hidden>
                    <span class="lk-widget__done"><x-icon path="sl.linear.unread" /></span>
                    <p class="lk-widget__title">{{ __('lk.widget.done') }}</p>
                    <p class="lk-widget__text">{{ __('lk.widget.done_text') }}</p>
                    <x-button type="primary" :block="true" data-modal-close="lk-widget">{{ __('lk.widget.finish') }}</x-button>
                </div>
                <div class="lk-widget__state" data-lk-widget-state="slow" role="status" hidden>
                    <p class="lk-widget__title">{{ __('lk.widget.slow') }}</p>
                    <p class="lk-widget__text">{{ __('lk.widget.slow_text') }}</p>
                    <x-button type="secondary" :block="true" href="#" data-lk-widget-status>{{ __('lk.widget.status') }}</x-button>
                </div>
            </div>
        </x-modal>

        @bundle([
            'assets/js/lk-payment/core.js',
            'assets/js/lk-payment/recipient.js',
            'assets/js/lk-payment/widget.js',
            'assets/js/lk-payment/methods.js',
            'assets/js/lk-payment/form-amount.js',
            'assets/js/lk-payment/form-promo.js',
            'assets/js/lk-payment/form-submit.js',
            'assets/js/lk-payment.js',
        ], 'js')
    @endif
</div>
