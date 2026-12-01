@php
    $parts = explode('.', number_format($value, 2, '.', ' '));
@endphp
<p class="lk-receipt__amount">
    {{ $sign ?? '' }}{{ $parts[0] }}@if ($parts[1] !== '00')<span class="lk-receipt__cents">.{{ $parts[1] }}</span>@endif
    <span class="lk-receipt__currency">{{ $currency }}</span>
</p>
