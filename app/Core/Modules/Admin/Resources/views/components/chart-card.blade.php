@props([
    'title' => null,
    'source' => null,
    'params' => [],
    'periods' => ['24h', '7d', '30d', '90d', 'custom'],
    'period' => null,
    'filters' => [],
    'chart' => [],
    'data' => null,
    'note' => null,
    'key' => null,
    'urlState' => false,
    'lazy' => false,
])
@php
    $key = trim((string) preg_replace('/[^a-z0-9_-]+/', '-', strtolower((string) ($key ?? $source ?? 'chart'))), '-');
    $periods = $source ? array_values(array_intersect((array) $periods, [...\Flute\Admin\UI\Support\ChartPeriod::PRESETS, 'custom'])) : [];
    $presets = array_values(array_diff($periods, ['custom']));
    $default = in_array($period, $presets, true) ? $period : ($presets[0] ?? '7d');

    $state = [];
    parse_str((string) cookie()->get('flute_chart_' . $key, ''), $state);
    if ($urlState) {
        $query = request()->query->all();
        foreach (['period', 'from', 'to'] as $k) {
            if (isset($query[$key . '_' . $k])) { $state[$k] = $query[$key . '_' . $k]; }
        }
        foreach (array_keys((array) $filters) as $name) {
            if (isset($query[$key . '_' . $name])) { $state['f'][$name] = $query[$key . '_' . $name]; }
        }
    }
    $chartPeriod = \Flute\Admin\UI\Support\ChartPeriod::fromInput($state, $periods ?: [$default], $default);

    $selected = [];
    foreach ((array) $filters as $name => $filter) {
        $options = (array) ($filter['options'] ?? []);
        $value = (string) ($state['f'][$name] ?? '');
        $selected[$name] = array_key_exists($value, $options) ? $value : (string) array_key_first($options);
    }

    $cfg = $source && $lazy
        ? ['series' => [], 'empty' => '']
        : ($source
        ? (\Flute\Admin\UI\Support\ChartSources::resolve($source, $chartPeriod, (array) $params + array_filter($selected, static fn ($v) => $v !== '')) ?? ['series' => []])
        : (array) $data);
    $cfg = array_merge((array) $chart, $cfg);
    $stats = (array) ($cfg['stats'] ?? []);
    $noteText = $cfg['note'] ?? $note;
    unset($cfg['stats'], $cfg['note'], $cfg['period'], $cfg['height']);
    // The plot's accessible name; a chart without its own label is named by its card.
    $cfg['label'] ??= $title ? (string) __($title) : null;

    $sep = app()->getLang() === 'en' ? ',' : ' ';
    $fmt = static fn ($v) => is_int($v) || (is_float($v) && floor($v) == $v)
        ? number_format((float) $v, 0, '.', $sep)
        : (is_float($v) ? rtrim(rtrim(number_format($v, 1, app()->getLang() === 'en' ? '.' : ',', $sep), '0'), '.,') : (string) $v);
    $range = $chartPeriod->toArray();
    $today = date('Y-m-d');
@endphp
<section class="flute-ui-card flute-viz-card" data-viz-card data-chart-key="{{ $key }}"
    @if($source)
        data-chart-source="{{ url('/admin/ui/chart/' . $source) }}"
        data-chart-params="{{ json_encode((object) $params) }}"
        data-periods="{{ implode(',', $periods) }}"
    @endif
    @if($urlState) data-url-state @endif
    @if($lazy && $source) data-viz-lazy @endif>
    @if($title || $periods || $filters)
        <div class="flute-viz-card__head">
            @if($title)<h3 class="flute-ui-card__title">{{ __($title) }}</h3>@endif
            @if($source && (count($periods) > 1 || $filters))
                <div class="flute-viz-card__controls">
                    @foreach((array) $filters as $name => $filter)
                        <select class="flute-viz-card__filter" data-viz-filter="{{ $name }}" data-select data-mode="static" data-searchable="false" data-positioning="dropdown" aria-label="{{ __((string) ($filter['label'] ?? $name)) }}">
                            @foreach((array) ($filter['options'] ?? []) as $value => $label)
                                <option value="{{ $value }}" @if((string) $value === $selected[$name]) selected @endif>{{ __((string) $label) }}</option>
                            @endforeach
                        </select>
                    @endforeach
                    @if(count($periods) > 1)
                        <div class="flute-viz-card__periods" role="group" aria-label="{{ __('admin.chart.period') }}">
                            @foreach($presets as $p)
                                <button type="button" class="flute-viz-card__period" data-viz-period="{{ $p }}" aria-pressed="{{ $chartPeriod->key === $p ? 'true' : 'false' }}">{{ __('admin.chart.periods.' . $p) }}</button>
                            @endforeach
                            @if(in_array('custom', $periods, true))
                                <div class="flute-viz-card__range">
                                    <button type="button" class="flute-viz-card__period" data-viz-period="custom" data-viz-range-toggle
                                        aria-pressed="{{ $chartPeriod->key === 'custom' ? 'true' : 'false' }}" aria-expanded="false" aria-haspopup="dialog"
                                        data-label="{{ __('admin.chart.periods.custom') }}">{{ __('admin.chart.periods.custom') }}</button>
                                    <div class="flute-viz-card__range-pop" role="dialog" aria-label="{{ __('admin.chart.periods.custom') }}" hidden>
                                        @php $rangeId = 'viz-range-' . uniqid(); @endphp
                                        <label for="{{ $rangeId }}-from">{{ __('admin.chart.from') }}@include('admin::ui.schema.partials.date-control', ['id' => $rangeId . '-from', 'value' => $range['from'], 'config' => ['dateFormat' => 'Y-m-d', 'maxDate' => $today], 'attrs' => ['data-viz-from' => '']])</label>
                                        <label for="{{ $rangeId }}-to">{{ __('admin.chart.to') }}@include('admin::ui.schema.partials.date-control', ['id' => $rangeId . '-to', 'value' => $range['to'], 'config' => ['dateFormat' => 'Y-m-d', 'maxDate' => $today], 'attrs' => ['data-viz-to' => '']])</label>
                                        <button type="button" class="flute-ui-button flute-ui-button--secondary flute-ui-button--small" data-viz-range-apply>{{ __('admin.chart.apply') }}</button>
                                    </div>
                                </div>
                            @endif
                        </div>
                    @endif
                </div>
            @endif
        </div>
    @endif
    <dl class="flute-viz-stats" data-viz-stats @if(!$stats) hidden @endif>
        @foreach($stats as $stat)
            @php $value = $stat['value'] ?? null; @endphp
            <div>
                <dt>{{ $stat['label'] ?? '' }}</dt>
                <dd><b @if(is_int($value) || is_float($value)) data-flute-count="{{ $value }}" @endif>{{ $value === null ? '—' : $fmt($value) }}</b>@if(!empty($stat['of']))<span> {{ $stat['of'] }}</span>@endif</dd>
            </div>
        @endforeach
    </dl>
    <div class="flute-viz-card__legend" data-viz-legend></div>
    <div class="flute-viz-card__body">
        <x-admin::chart :config="$cfg" :key="'viz-' . $key" :height="$chart['height'] ?? null" />
    </div>
    <p class="flute-viz-card__note" data-viz-note @if(!$noteText) hidden @endif>{{ $noteText }}</p>
</section>
