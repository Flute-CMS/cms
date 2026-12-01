@php $ofertaUrl = app(\Flute\Core\Legal\LegalDocuments::class)->url('offer'); @endphp

{{-- data-lk-sum: idle until a sum is typed — a prompt instead of a column of dashes. --}}
<div class="lk-sum" data-lk-details data-lk-stage="2" data-lk-sum="idle">
    <div class="lk-sum__panel">
        <dl class="lk-sum__rows">
            @if ($isGuest)
                <div class="lk-sum__row lk-sum__row--recap" data-lk-row="recipient" hidden>
                    <dt>{{ __('lk.recipient.for') }}</dt>
                    <dd data-lk-d="recipient"></dd>
                </div>
            @endif
            <div class="lk-sum__row lk-sum__row--recap">
                <dt>{{ __('lk.select_gateway') }}</dt>
                <dd data-lk-d="method"></dd>
            </div>
            <div class="lk-sum__row" data-lk-row="amount" hidden>
                <dt>{{ __('lk.top_up_amount') }}</dt>
                <dd data-lk-d="amount"></dd>
            </div>
            <div class="lk-sum__row" data-lk-row="fee" hidden>
                <dt>{{ __('lk.gateway_fee') }}</dt>
                <dd data-lk-d="fee"></dd>
            </div>
        </dl>

        <div class="lk-sum__hero">
            <span class="lk-sum__label">{{ __('lk.you_will_receive') }}</span>
            <span class="lk-sum__value">
                <b class="lk-sum__receive" data-lk-d="receive"></b>
                <span class="lk-sum__extra" data-lk-d="extra" data-lk-row="extra" hidden></span>
            </span>
            <p class="lk-sum__idle">{{ __('lk.sum_idle') }}</p>
        </div>
        @unless ($isGuest)
            <p class="lk-sum__after">
                {{ __('lk.balance_after') }} <span data-lk-d="balance_after"></span>
            </p>
        @endunless
    </div>

    <div class="lk-sum__foot">
        @if (config('lk.oferta_view'))
            <div class="lk-agree" data-lk-agree>
                <x-fields.checkbox name="agree" id="lk-agree">
                    <x-slot:label>
                        {{ __('lk.agree_terms') }}
                        <a href="{{ $ofertaUrl }}" target="_blank" rel="noopener">{{ __('lk.terms_of_offer') }}</a>
                    </x-slot:label>
                </x-fields.checkbox>
                <p class="lk-agree__msg" data-lk-agree-msg role="alert" hidden>{{ __('lk.agree_required') }}</p>
            </div>
        @endif

        {{-- What stopped the payment: the server's refusal, said here, not in a passing toast. --}}
        <p class="lk-reason" id="lk-reason" data-lk-reason role="alert"></p>

        <x-button type="primary" size="large" :block="true" :submit="true" id="lk-submit"
            class="lk-submit" yoyo:ignore aria-describedby="lk-reason">
            <span data-lk-btn-text>{{ __('lk.top_up_button') }}</span>
        </x-button>

        <p class="lk-sum__trust">
            <x-icon path="sl.linear.lock" />
            <span data-lk-trust="page">{{ __('lk.trust.page') }}</span>
            <span data-lk-trust="widget">{{ __('lk.trust.widget') }}</span>
            <span data-lk-trust="transfer">{{ __('lk.transfer.trust') }}</span>
            <span data-lk-trust="code">{{ __('lk.trust.code') }}</span>
        </p>
    </div>
</div>
