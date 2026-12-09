@props([
    // list<array{label: string, source?: string, params?: array, period?: string, agg?: 'sum'|'avg'|'max'|'last',
    //            format?: array, good?: 'up'|'down', type?: 'bar'|'line',
    //            value?: int|float, hint?: string, hintParams?: array, hintEmpty?: string, href?: string, meter?: float, tip?: string}>
    'items' => [],
    'key' => 'strip',
    // false = numbers only: no sparkline and no chart dialog (management lists).
    'sparks' => true,
    // Id of the table whose filters these numbers depend on: the strip is fetched again with them.
    'follows' => null,
])
@php
    /**
     * Compact stat strip for list pages: one cell per item.
     * Delta is % from a base of 5, otherwise the absolute difference below it.
     * A `value` cell shows that live number; the source then only draws the spark.
     * An unknown or forbidden source without `value` renders no cell.
     */
    $cells = [];
    foreach ((array) $items as $i => $item) {
        $per = (string) ($item['period'] ?? '30d');
        $source = (string) ($item['source'] ?? '');
        $params = (array) ($item['params'] ?? []);
        $agg = (string) ($item['agg'] ?? 'sum');
        $live = $item['value'] ?? null;
        $period = \Flute\Admin\UI\Support\ChartPeriod::preset($per);
        $cfg = $source !== '' ? \Flute\Admin\UI\Support\ChartSources::resolve($source, $period, $params) : null;
        if ($cfg === null && $live === null) {
            continue;
        }
        $total = $cfg !== null ? \Flute\Admin\UI\Support\ChartSources::total($cfg, $agg) : null;
        // A peak over a window that ends now can never be below the live number.
        if ($agg === 'max' && $live !== null && $total !== null) {
            $total = max($total, $live);
        }
        $value = $live ?? $total;
        $delta = null;
        if ($live === null && $value !== null) {
            $prevCfg = \Flute\Admin\UI\Support\ChartSources::resolve($source, $period->previous(), $params);
            $prev = $prevCfg !== null ? \Flute\Admin\UI\Support\ChartSources::total($prevCfg, $agg) : null;
            if ($prev !== null && $prev >= 5) {
                $delta = ['n' => (int) round(($value - $prev) / $prev * 100), 'unit' => '%'];
            } elseif ($prev !== null && $prev > 0 && round($value - $prev) != 0) {
                $delta = ['n' => (int) round($value - $prev), 'unit' => ''];
            }
        }
        $good = ($item['good'] ?? 'up') === 'down' ? -1 : 1;
        $hint = null;
        if (!empty($item['hint'])) {
            $needsTotal = str_contains(__((string) $item['hint']), ':total');
            $hint = $needsTotal && !$total
                ? (!empty($item['hintEmpty']) ? __((string) $item['hintEmpty']) : null)
                : __((string) $item['hint'], ((array) ($item['hintParams'] ?? [])) + ['total' => $total]);
        }
        $series = array_slice((array) ($cfg['series'] ?? []), 0, 1);
        $drawn = array_filter((array) ($series[0]['data'] ?? []), static fn ($v) => $v !== null && $v != 0) !== [];
        $cells[] = [
            'id' => 'viz-dlg-' . preg_replace('/[^a-z0-9-]+/', '-', strtolower($key . '-' . $i)),
            'item' => $item,
            'per' => $per,
            'value' => $value,
            'label' => __((string) $item['label']) . ($live === null ? ' ' . __('admin.chart.over.' . $per) : ''),
            'suffix' => $cfg['suffix'] ?? null,
            'delta' => $delta,
            'tone' => $delta === null || $delta['n'] == 0 ? null : ($delta['n'] * $good > 0 ? 'up' : 'down'),
            'hint' => $hint,
            'href' => $item['href'] ?? null,
            'dialog' => $sparks && $cfg !== null && empty($item['href']),
            'meter' => isset($item['meter']) ? max(0, min(1, (float) $item['meter'])) : null,
            'spark' => $cfg === null || !$sparks ? null : ($drawn ? [
                'type' => 'sparkline',
                'mode' => ($item['type'] ?? 'bar') === 'line' ? 'line' : 'bars',
                'labels' => $cfg['labels'] ?? [],
                'x' => $cfg['x'] ?? 'category',
                'series' => $series,
                'format' => $item['format'] ?? null,
                'suffix' => $cfg['suffix'] ?? null,
                'label' => __((string) $item['label']),
            ] : false),
        ];
    }
@endphp
@if($cells !== [])
    <div class="flute-spark-strip" data-flute-component="{{ $key }}" @if($follows) data-flute-follows="{{ $follows }}" @endif>
        @foreach($cells as $cell)
            @php
                $item = $cell['item'];
                $tag = $cell['href'] ? 'a' : ($cell['dialog'] ? 'button' : 'div');
            @endphp
            <{{ $tag }} class="flute-spark-strip__item"
                @if(!empty($item['tip'])) data-tooltip="{{ __((string) $item['tip']) }}" @endif
                @if($tag === 'a') href="{{ $cell['href'] }}" @elseif($tag === 'button') type="button" data-viz-open="{{ $cell['id'] }}" aria-haspopup="dialog" @endif>
                <span class="flute-spark-strip__label">{{ $cell['label'] }}</span>
                <span class="flute-spark-strip__row">
                    <b class="flute-spark-strip__value" @if($cell['value'] !== null) data-viz-num="{{ $cell['value'] }}" data-viz-format="{{ json_encode((object) ($item['format'] ?? [])) }}" @endif>{{ $cell['value'] === null ? '—' : $cell['value'] }}</b>@if($cell['value'] !== null && !empty($cell['suffix']))<span class="flute-spark-strip__unit">{{ $cell['suffix'] }}</span>@endif
                    @if($cell['delta'] !== null)
                        <span class="flute-spark-strip__delta" @if($cell['tone']) data-tone="{{ $cell['tone'] }}" @endif
                            data-tooltip="{{ __('admin.chart.vs_previous') }}">{{ $cell['delta']['n'] > 0 ? '+' : '' }}{{ $cell['delta']['n'] }}{{ $cell['delta']['unit'] }}</span>
                    @endif
                </span>
                @if($cell['hint'] !== null)
                    <span class="flute-spark-strip__hint">{{ $cell['hint'] }}</span>
                @endif
                @if($cell['spark'])
                    <span class="flute-spark" data-flute-chart="{{ json_encode(array_filter($cell['spark'], static fn ($v) => $v !== null), JSON_UNESCAPED_UNICODE) }}"></span>
                @elseif($cell['spark'] === false)
                    <span class="flute-spark is-flat" aria-hidden="true"></span>
                @elseif($cell['meter'] !== null)
                    <span class="flute-spark-strip__meter" role="presentation"><i style="--meter: {{ round($cell['meter'] * 100, 1) }}%"></i></span>
                @endif
            </{{ $tag }}>
        @endforeach
    </div>
    {{-- Dialogs sit outside the grid so the cells stay its only children. --}}
    @foreach($cells as $cell)
        @if($cell['dialog'])
            @php $item = $cell['item']; @endphp
            <dialog class="flute-viz-dialog" id="{{ $cell['id'] }}" aria-label="{{ __((string) $item['label']) }}">
                <div class="flute-viz-dialog__panel">
                <button type="button" class="flute-viz-dialog__close" data-viz-close aria-label="{{ __('def.close') }}"><x-icon path="sl.linear.close-circle" /></button>
                <x-admin::chart-card :title="$item['label']" :source="$item['source']" :params="(array) ($item['params'] ?? [])"
                    :periods="['7d', '30d', '90d', 'custom']" :period="$cell['per'] === '24h' ? '7d' : $cell['per']" :lazy="true"
                    :chart="array_filter(['type' => $item['type'] ?? 'bar', 'format' => $item['format'] ?? null])"
                    :key="$cell['id']" />
                </div>
            </dialog>
        @endif
    @endforeach
@endif
