@php
    /** @var array<string,mixed> $data */
    $queries = $data['queries'] ?? [];
    $count = (int) ($data['count'] ?? 0);
    $timeMs = (float) ($data['time_ms'] ?? 0);
    $worst = (int) ($data['worst_repeat'] ?? 0);
@endphp
<h2>Database</h2>

<div class="metrics">
    <div class="metric-group">
        <div class="metric">
            <span class="value">{{ $count }}</span>
            <span class="label">Queries</span>
        </div>
        <div class="metric">
            <span class="value">{{ number_format($timeMs, 1) }} <span class="unit">ms</span></span>
            <span class="label">Query time</span>
        </div>
        <div class="metric">
            <span class="value {{ $worst >= 3 ? 'status-warning' : '' }}">{{ $worst }}&times;</span>
            <span class="label">Worst repeat</span>
        </div>
    </div>
</div>

@if($worst >= 3)
    <div class="callout status-warning">
        <strong>Possible N+1.</strong> A statement runs {{ $worst }}&times; this request — batch or eager-load it.
    </div>
@endif

<h3>Queries</h3>
@if(empty($queries))
    <div class="empty"><p>No queries executed.</p></div>
@else
    <table>
        <thead>
            <tr><th style="width:44px;">#</th><th style="width:80px;">Time</th><th>Info</th></tr>
        </thead>
        <tbody>
        @foreach($queries as $i => $q)
            @php $rep = (int) ($q['repeat'] ?? 1); @endphp
            <tr>
                <td>{{ $i + 1 }}</td>
                <td><span class="font-normal">{{ number_format((float) ($q['time_ms'] ?? 0), 2) }} ms</span></td>
                <td>
                    <code class="code-block">{{ $q['sql'] ?? '' }}</code>
                    <small class="text-muted" title="{{ $q['caller'] ?: '' }}">
                        {{ $q['caller'] ? \Flute\Core\Debug\DebugFormat::shortPath((string) $q['caller']) : 'source unknown' }}
                        @if($rep > 1)<span class="badge status-warning" title="Runs {{ $rep }} times">&times;{{ $rep }}</span>@endif
                    </small>
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
@endif
