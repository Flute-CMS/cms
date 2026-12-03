@php
    $quick = $currencyPresets[$currency] ?? [];
    $floor = (float) ($currencyMinimumAmounts[$currency] ?? 0);
@endphp

<section class="lk-section" aria-labelledby="lk-amount-title">
    <label class="lk-section__title" id="lk-amount-title" for="lk-amount">{{ __('lk.amount') }}</label>

    {{-- Drawn here so the chips are there before the script; lk-payment.js refilters them per method. --}}
    <div class="lk-presets" role="group" data-lk-presets aria-label="{{ __('lk.preset_amounts') }}">
        @foreach ($quick as $value)
            @continue($value < $floor)
            <button type="button" class="lk-preset" data-amount="{{ $value }}" aria-pressed="false">
                {{ number_format((float) $value, 0, '.', ' ') }}
            </button>
        @endforeach
    </div>

    <div class="lk-amount">
        <span class="lk-amount__cur" data-lk-currency-label>{{ $currency }}</span>
        <input type="text" name="amount" id="lk-amount" class="lk-amount__input" inputmode="decimal"
            autocomplete="off" placeholder="0" aria-describedby="lk-amount-hint" />
        <span class="lk-badge" data-lk-d="bonus_pct" data-lk-row="bonus_pct" hidden></span>
    </div>

    <p class="lk-hint" id="lk-amount-hint" data-lk-hint aria-live="polite">
        @if ($floor > 0)
            {{ __('lk.amount_from', ['amount' => ($floor + 0) . ' ' . $currency]) }}
        @endif
    </p>
</section>
