@php
    /** @var \Flute\Admin\UI\Support\ChartPeriod $period */
    $base = route('admin.analytics');
    $link = static fn (array $query): string => $base . ($query !== [] ? '?' . http_build_query($query) : '');
    $keep = $compare ? ['compare' => 1] : [];
    $range = $period->toArray();
@endphp
<div class="analytics-bar">
    <nav class="flute-list-tabs" aria-label="{{ __('admin.chart.period') }}">
        @foreach(\Flute\Admin\UI\Support\ChartPeriod::PRESETS as $preset)
            <a class="flute-list-tabs__tab @if($period->key === $preset) is-active @endif"
                href="{{ $link(['period' => $preset] + $keep) }}"
                @if($period->key === $preset) aria-current="page" @endif>
                <span>{{ __('admin.chart.periods.' . $preset) }}</span>
            </a>
        @endforeach
    </nav>
    <form class="analytics-bar__range" method="get" action="{{ $base }}">
        <input type="hidden" name="period" value="custom">
        @if($compare)<input type="hidden" name="compare" value="1">@endif
        <label for="analytics-from">
            <span>{{ __('admin.chart.from') }}</span>
            <span class="flute-field">@include('admin::ui.schema.partials.date-control', ['id' => 'analytics-from', 'name' => 'from', 'value' => $range['from'], 'config' => ['dateFormat' => 'Y-m-d', 'maxDate' => date('Y-m-d')], 'attrs' => ['required' => 'required']])</span>
        </label>
        <label for="analytics-to">
            <span>{{ __('admin.chart.to') }}</span>
            <span class="flute-field">@include('admin::ui.schema.partials.date-control', ['id' => 'analytics-to', 'name' => 'to', 'value' => $range['to'], 'config' => ['dateFormat' => 'Y-m-d', 'maxDate' => date('Y-m-d')], 'attrs' => ['required' => 'required']])</span>
        </label>
        <button type="submit" class="flute-ui-button flute-ui-button--secondary flute-ui-button--small">{{ __('admin.chart.apply') }}</button>
    </form>
    <a class="flute-ui-button flute-ui-button--{{ $compare ? 'secondary' : 'ghost' }} flute-ui-button--small analytics-bar__compare"
        href="{{ $link(array_diff_key($state, ['compare' => 1]) + ($compare ? [] : ['compare' => 1])) }}"
        aria-pressed="{{ $compare ? 'true' : 'false' }}" role="button">
        {{ __('admin-dashboard.analytics.compare') }}
    </a>
</div>
