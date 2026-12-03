@php
    /** @var array<string,mixed> $data */
    $hits = (int) ($data['hits'] ?? 0);
    $misses = (int) ($data['misses'] ?? 0);
    $writes = (int) ($data['writes'] ?? 0);
    $reads = (int) ($data['reads'] ?? ($hits + $misses));
    $calls = (int) ($data['calls'] ?? ($reads + $writes));
    $rate = $data['hit_rate'] ?? null;
    $cold = $rate !== null && (float) $rate < 50.0;
@endphp
<h2>Cache</h2>

<div class="metrics">
    <div class="metric-group">
        <div class="metric">
            <span class="value">{{ $calls }}</span>
            <span class="label">Total calls</span>
        </div>
        <div class="metric">
            <span class="value status-success">{{ $hits }}</span>
            <span class="label">Hits</span>
        </div>
        <div class="metric">
            <span class="value {{ $misses > 0 ? 'status-warning' : '' }}">{{ $misses }}</span>
            <span class="label">Misses</span>
        </div>
        <div class="metric">
            <span class="value">{{ $writes }}</span>
            <span class="label">Writes</span>
        </div>
        <div class="metric">
            <span class="value {{ $cold ? 'status-warning' : '' }}">{{ $rate === null ? 'n/a' : number_format((float) $rate, 1) . '%' }}</span>
            <span class="label">Hit rate</span>
        </div>
    </div>
</div>

@if($cold)
    <div class="callout status-warning">
        <strong>Cold cache.</strong> {{ $misses }} of {{ $reads }} reads missed this request — warm or lengthen the TTL of the hottest keys.
    </div>
@endif

@include('profiler::panels._table', ['title' => 'Cache calls', 'rows' => [
    'Reads (get / has / callback)' => (string) $reads,
    'Hits' => (string) $hits,
    'Misses' => (string) $misses,
    'Writes (set)' => (string) $writes,
    'Hit rate' => $rate === null ? 'n/a' : number_format((float) $rate, 1) . '%',
    'Driver' => (string) ($data['driver'] ?? 'unknown'),
]])

@if(empty($data['time_tracked']) || empty($data['keys_tracked']))
    <h3>Not tracked</h3>
    <div class="empty">
        <p>
            Per-call timing and per-key breakdown are not collected in this stack —
            the cache adapters are not wrapped in a traceable decorator. Only
            hit/miss/write counts are available per request.
        </p>
    </div>
@endif
