@props([
    'source' => null,
    'params' => [],
    'period' => '24h',
    'mode' => 'line',
    'series' => null,
    'labels' => [],
    'x' => 'category',
    'label' => null,
    'format' => null,
])
@php
    // Static data draws at once; a source loads lazily with the other sparks on screen.
    $static = is_array($series);
@endphp
<span {{ $attributes->merge(['class' => 'flute-spark']) }}
    @if($static)
        data-flute-chart="{{ json_encode(array_filter([
            'type' => 'sparkline',
            'mode' => $mode,
            'labels' => array_values($labels),
            'x' => $x,
            'series' => [['name' => (string) $label, 'data' => array_values($series)]],
            'format' => $format,
            'label' => $label,
        ], static fn ($v) => $v !== null), JSON_UNESCAPED_UNICODE) }}"
    @else
        data-spark="{{ json_encode(['s' => (string) $source, 'p' => (object) $params, 'per' => $period, 'mode' => $mode, 'label' => $label], JSON_UNESCAPED_UNICODE) }}"
        data-spark-url="{{ url('/admin/ui/sparks') }}"
    @endif></span>
