@php /** @var array<string,mixed> $data */ @endphp
@php /** @var \Flute\Core\Debug\Profiler\Contracts\DataCollectorInterface $collector */ @endphp
<h2>Call graph</h2>

@if (empty($data['enabled']))
    <div class="empty">
        <p>Not profiled. Run the request with <code>FLUTE_STACK_PROFILER=1</code> and the xhprof extension loaded
            (the profiling stand starts it; a normal dev server does not).</p>
    </div>
@else
    <?php

    $totals = $data['totals'] ?? [];
    $wall = (float) ( $totals['wall'] ?? 0 ) / 1000;
    ?>
    <div class="metrics">
        <div class="metric-group">
            <div class="metric"><span class="value">{{ number_format($wall, 1) }} <span class="unit">ms</span></span><span class="label">Wall (xhprof)</span></div>
            <div class="metric"><span class="value">{{ (int) ($totals['functions'] ?? 0) }}</span><span class="label">Functions</span></div>
            <div class="metric"><span class="value">{{ number_format((int) ($totals['calls'] ?? 0)) }}</span><span class="label">Tracked calls</span></div>
        </div>
    </div>

    <h3>Self time by code bucket</h3>
    <table>
        <thead>
        <tr><th>Bucket</th><th class="font-normal">Self</th><th class="font-normal">%</th><th class="font-normal">Calls</th></tr>
        </thead>
        <tbody>
        @foreach (($data['rollup'] ?? []) as $bucket => $row)
            <tr>
                <td>{{ $bucket }}</td>
                <td class="font-normal">{{ number_format((float) ($row['self'] ?? 0) / 1000, 2) }} ms</td>
                <td class="font-normal">{{ (float) ($row['self_pct'] ?? 0) }}%</td>
                <td class="font-normal">{{ number_format((int) ($row['calls'] ?? 0)) }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>

    @include('profiler::panels._stack-table', ['title' => 'Top self', 'rows' => $data['self'] ?? [], 'metric' => 'self'])
    @include('profiler::panels._stack-table', ['title' => 'Top inclusive', 'rows' => $data['inclusive'] ?? [], 'metric' => 'inclusive'])

    <p class="font-normal">Raw edges: storage/logs/profiler/stack/{{ $data['file'] ?? '' }}.json —
        <code>php flute profile:stack &lt;token&gt;</code>. Builtins are not tracked: their cost stays in the caller's self time.</p>
@endif
