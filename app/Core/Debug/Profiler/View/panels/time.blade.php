@php
    /** @var array<string,mixed> $data */
    $total = (float) ($data['total'] ?? 0);
    $events = $data['events'] ?? [];
    $providers = $data['providers'] ?? [];
    $modules = $data['modules'] ?? [];
    $palette = ['#fb691e', '#7c9cf5', '#3cbb72', '#b98cf0', '#4fc3e8', '#f68f3c'];
@endphp
<h2>Timeline</h2>

<div class="metrics">
    <div class="metric-group">
        <div class="metric">
            <span class="value">{{ number_format($total, 0) }} <span class="unit">ms</span></span>
            <span class="label">Total time</span>
        </div>
        <div class="metric">
            <span class="value">{{ count($providers) }}</span>
            <span class="label">Providers booted</span>
        </div>
        <div class="metric">
            <span class="value">{{ count($modules) }}</span>
            <span class="label">Modules booted</span>
        </div>
    </div>
</div>

<h3>Lifecycle waterfall</h3>
@if(empty($events))
    <div class="empty"><p>No timing data captured.</p></div>
@else
    <table class="timeline-table">
        <tbody>
        @foreach($events as $i => $ev)
            @php
                $start = (float) ($ev['start'] ?? 0);
                $dur = (float) ($ev['duration'] ?? 0);
                $left = $total > 0 ? min(100, ($start / $total) * 100) : 0;
                $width = $total > 0 ? max(0.5, min(100 - $left, ($dur / $total) * 100)) : 0;
                $color = $palette[$i % count($palette)];
            @endphp
            <tr>
                <th style="width:180px;">{{ $ev['label'] ?? '' }}</th>
                <td>
                    <div class="tl-track">
                        <span title="{{ number_format($dur, 2) }} ms" class="tl-bar" style="left:{{ number_format($left, 3) }}%;width:{{ number_format($width, 3) }}%;background:{{ $color }};"></span>
                    </div>
                </td>
                <td class="num" style="width:90px;"><span class="font-normal">{{ number_format($dur, 2) }} ms</span></td>
            </tr>
        @endforeach
        </tbody>
    </table>
@endif

@include('profiler::panels._table', ['title' => 'Service providers (ms)', 'empty' => 'No provider timings', 'rows' => $providers])
@include('profiler::panels._table', ['title' => 'Modules (ms)', 'empty' => 'No module timings', 'rows' => $modules])
