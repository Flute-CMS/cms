@props([
    'type' => 'bar',
    'labels' => [],
    'series' => [],
    'x' => 'category',
    'height' => null,
    'format' => null,
    'suffix' => null,
    'max' => null,
    'min' => null,
    'stacked' => false,
    'highlight' => null,
    'curve' => null,
    'mode' => null,
    'yAxis' => true,
    'xAxis' => true,
    'legend' => true,
    'openLast' => false,
    'caption' => null,
    'label' => null,
    'empty' => null,
    'key' => null,
    'config' => null,
])
@php
    $cfg = is_array($config) ? $config : [
        'type' => $type,
        'labels' => array_values((array) $labels),
        'series' => array_values((array) $series),
        'x' => $x,
        'format' => $format,
        'suffix' => $suffix,
        'max' => $max,
        'min' => $min,
        'stacked' => $stacked ?: null,
        'highlight' => $highlight,
        'curve' => $curve,
        'mode' => $mode,
        'yAxis' => $yAxis ? null : false,
        'xAxis' => $xAxis ? null : false,
        'legend' => $legend ? null : false,
        'openLast' => $openLast ?: null,
        'caption' => $caption,
    ];
    $cfg['label'] = $label ?? ($cfg['label'] ?? null);
    $cfg['empty'] = $empty ?? ($cfg['empty'] ?? __('admin.chart.empty'));
    $cfg['noData'] = __('admin.chart.no_data');
    $cfg = array_filter($cfg, static fn ($v) => $v !== null);
    $type = (string) ($cfg['type'] ?? 'bar');

    $rows = array_values((array) ($cfg['series'] ?? []));
    if ($rows !== [] && !is_array($rows[0])) {
        $rows = [['name' => '', 'data' => $rows]];
    }
    $rowLabels = array_values((array) ($cfg['labels'] ?? []));
    $count = max(count($rowLabels), ...array_map(static fn ($s) => count((array) ($s['data'] ?? [])), $rows ?: [['data' => []]]));
    $height ??= match ($type) {
        'hbar' => max(1, $count) * 34,
        'donut', 'meter' => 180,
        'sparkline' => null,
        default => 200,
    };
@endphp
<div {{ $attributes->merge(['class' => 'flute-viz']) }}
    data-flute-chart="{{ json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION) }}"
    @if($key) data-chart-key="{{ $key }}" @endif
    @if($height) style="--viz-h: {{ (int) $height }}px" @endif>
    {{-- sr-only box is a block wrapper: an absolute table grew the page scroller below the footer. --}}
    <div class="flute-viz__sr"><table @if(!empty($cfg['label'])) aria-label="{{ $cfg['label'] }}" @endif>
        <tbody>
            @for($i = 0; $i < $count; $i++)
                <tr>
                    <th scope="row">{{ $rowLabels[$i] ?? $i + 1 }}</th>
                    @foreach($rows as $row)
                        @php $v = ((array) ($row['data'] ?? []))[$i] ?? null; @endphp
                        <td>@if(!empty($row['name'])){{ $row['name'] }}: @endif{{ $v === null ? $cfg['noData'] : $v }}</td>
                    @endforeach
                </tr>
            @endfor
        </tbody>
    </table></div>
</div>
