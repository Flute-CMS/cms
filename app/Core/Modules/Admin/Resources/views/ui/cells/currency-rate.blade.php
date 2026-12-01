@php($rate = (float) ($row['exchange_rate'] ?? 0))
@php($auto = !empty($row['auto_rate']))
@php($markup = (float) ($row['rate_markup'] ?? 0))
<div class="flute-currency-rate">
    <span class="flute-currency-rate__value">{{ __('admin-currency.fields.rate.pair', [
        ':code' => $row['code'] ?? '',
        ':rate' => rtrim(rtrim(number_format($rate, 4, '.', ' '), '0'), '.'),
        ':unit' => config('lk.currency_view'),
    ]) }}</span>
    @if(!empty($row['anchor']))
        <span class="flute-badge flute-currency-rate__auto" data-tooltip="{{ __('admin-currency.fields.anchor.hint') }}">{{ __('admin-currency.fields.anchor.badge') }}</span>
    @endif
    @if($auto)
        <span class="flute-badge flute-badge--primary flute-currency-rate__auto">
            {{ __('admin-currency.fields.auto_rate.badge') }}@if($markup > 0) +{{ $markup }}%@endif
        </span>
    @endif
</div>
