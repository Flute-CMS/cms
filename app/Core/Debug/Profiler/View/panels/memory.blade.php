@php
    /** @var array<string,mixed> $data */
    /** @var \Flute\Core\Debug\Profiler\Collector\MemoryCollector $collector */
    $fmt = fn (int $b) => method_exists($collector, 'formatBytes') ? $collector->formatBytes($b) : $b . ' B';
    $limit = (int) ($data['limit'] ?? -1);
    $op = (float) ($data['opcache_hit_rate'] ?? -1);
@endphp
<h2>Memory</h2>

<div class="metrics">
    <div class="metric-group">
        <div class="metric">
            <span class="value">{{ $fmt((int) ($data['peak'] ?? 0)) }}</span>
            <span class="label">Peak usage</span>
        </div>
        <div class="metric">
            <span class="value">{{ $limit < 0 ? '&#8734;' : $fmt($limit) }}</span>
            <span class="label">PHP limit</span>
        </div>
        <div class="metric">
            <span class="value">{{ $op < 0 ? 'off' : number_format($op, 0) . '%' }}</span>
            <span class="label">Opcache hit rate</span>
        </div>
    </div>
</div>

@include('profiler::panels._table', ['title' => 'Runtime', 'rows' => [
    'Peak memory' => $fmt((int) ($data['peak'] ?? 0)),
    'Current memory' => $fmt((int) ($data['current'] ?? 0)),
    'PHP memory limit' => $limit < 0 ? 'Unlimited' : $fmt($limit),
    'GC runs' => (string) ($data['gc_runs'] ?? 0),
    'GC collected' => (string) ($data['gc_collected'] ?? 0),
    'Included files' => (string) ($data['files'] ?? 0),
    'Declared classes' => (string) ($data['classes'] ?? 0),
]])
