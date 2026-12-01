<div class="lk-promo" data-lk-promo>
    <button type="button" class="lk-promo__toggle" data-lk-promo-open aria-controls="lk-promo-form">
        <x-icon path="sl.linear.ticket" /> {{ __('lk.enter_promo_code') }}
    </button>
    <div class="lk-promo__form" id="lk-promo-form" data-lk-promo-form hidden>
        <div class="lk-promo__field">
            <input type="text" name="promoCode" id="lk-promo" class="lk-promo__input"
                placeholder="{{ __('lk.promo_short') }}" aria-label="{{ __('lk.promo_short') }}"
                autocomplete="off" spellcheck="false" aria-describedby="lk-promo-msg" />
            <button type="button" class="lk-promo__btn" data-lk-promo-btn>{{ __('lk.promo_apply') }}</button>
        </div>
        <p class="lk-promo__message lk-promo__message--invalid" id="lk-promo-msg" data-lk-promo-msg aria-live="polite"></p>
    </div>
    <span class="lk-chip" data-lk-promo-chip hidden>
        <x-icon path="sl.linear.ticket" />
        <span data-lk-promo-chip-text></span>
        <button type="button" class="lk-chip__remove" data-lk-promo-clear aria-label="{{ __('lk.promo_clear') }}">
            <x-icon path="tb.outline.x" />
        </button>
    </span>
</div>
