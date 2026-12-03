@php
    /** @var array<string,mixed> $data */
    $dumps = $data['dumps'] ?? [];
    $count = (int) ($data['count'] ?? 0);
    $installed = (bool) ($data['installed'] ?? false);
@endphp
<h2>Dumps</h2>

<div class="metrics">
    <div class="metric-group">
        <div class="metric">
            <span class="value {{ $count > 0 ? 'status-warning' : '' }}">{{ $count }}</span>
            <span class="label">Captured</span>
        </div>
        <div class="metric">
            <span class="value value--text">{{ $installed ? 'active' : 'not wired' }}</span>
            <span class="label">Capture</span>
        </div>
    </div>
</div>

@if(!$installed)
    <div class="empty">
        <div class="empty-panel">
            <p>Dump capture is not active for this request.</p>
            <p>Call <code>\Flute\Core\Debug\Profiler\Collector\DumpCollector::register()</code> once at boot
               (before controllers run) to record every <code>dump()</code> / <code>dd()</code> here.</p>
        </div>
    </div>
@elseif(empty($dumps))
    <div class="empty"><div class="empty-panel"><p>No values were dumped during this request.</p></div></div>
@else
    @foreach($dumps as $d)
        <div class="trace">
            <div class="trace__head status-warning">
                <strong>{{ $d['name'] ?: 'dump' }}</strong>
                <code class="trace__src">{{ $d['source'] ?: 'unknown' }}</code>
            </div>
            <pre class="trace__pre">{{ $d['dump'] }}</pre>
        </div>
    @endforeach
@endif
