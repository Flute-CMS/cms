@php
    /** @var list<int|float> $series */
    /** @var list<string> $labels */
    $points = array_values(array_map('floatval', (array) ($series ?? [])));
    $labels = array_values(array_map('strval', (array) ($labels ?? [])));
    $tone = match ((string) ($tone ?? 'accent')) {
        'positive' => 'positive',
        'danger' => 'negative',
        default => null,
    };
    // A flat zero series reads as a solid bar under the stat: hide it.
    $hasSignal = count($points) >= 2 && max($points) > 0;
    // 'bars' for daily counts: discrete days as columns from a zero baseline, the still-open last day dimmed.
    $mode = ($mode ?? 'line') === 'bars' ? 'bars' : 'line';
@endphp
@if($hasSignal)
    <x-admin::chart type="sparkline" :mode="$mode" :open-last="$mode === 'bars'"
        :labels="count($labels) === count($points) ? $labels : []"
        :series="[['name' => '', 'tone' => $tone, 'data' => $points]]" />
@endif
