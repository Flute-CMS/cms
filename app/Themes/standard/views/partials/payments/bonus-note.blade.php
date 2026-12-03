@php
    // The best bonus a method of each currency gives: said once above the sum, the tiles carry their own.
    $bonusNotes = [];
    foreach ($currencyGateways as $currCode => $gateways) {
        foreach ($gateways as $gw) {
            foreach (($gw['methods'] ?? []) ?: [null] as $m) {
                $value = (float) ($m['bonus'] ?? $gw['bonus'] ?? 0);
                if ($value > ($bonusNotes[$currCode]['value'] ?? 0)) {
                    $bonusNotes[$currCode] = ['value' => $value, 'method' => $m['name'] ?? $gw['name']];
                }
            }
        }
    }
@endphp

@foreach ($bonusNotes as $currCode => $note)
    <p class="lk-bonus" data-lk-currency-only="{{ $currCode }}" @unless ($currCode === $currency) hidden @endunless>
        <x-icon path="sl.linear.gift" />
        <span>{{ __('lk.bonus_note', ['value' => $note['value'] + 0, 'method' => $note['method']]) }}</span>
    </p>
@endforeach
