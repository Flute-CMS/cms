@php
    /** @var array<string,mixed> $data */
    $templates = $data['templates'] ?? [];
    $count = (int) ($data['count'] ?? 0);
    $timeMs = (float) ($data['time_ms'] ?? 0);
    $available = (bool) ($data['available'] ?? false);
    $slowest = $templates[0]['name'] ?? 'n/a';
@endphp
<h2>Views</h2>

@unless($available)
    <div class="callout status-warning">
        <strong>Best-effort.</strong> The Blade render-timing source was not reachable this request, so no templates could be listed.
    </div>
@endunless

<div class="metrics">
    <div class="metric-group">
        <div class="metric">
            <span class="value">{{ $count }}</span>
            <span class="label">Rendered templates</span>
        </div>
        <div class="metric">
            <span class="value">{{ number_format($timeMs, 1) }} <span class="unit">ms</span></span>
            <span class="label">Render time</span>
        </div>
        <div class="metric">
            <span class="value value--text" title="{{ $slowest }}">{{ \Flute\Core\Debug\DebugFormat::shortPath((string) $slowest) }}</span>
            <span class="label">Slowest template</span>
        </div>
    </div>
</div>

<h3>Rendered templates</h3>
@if(empty($templates))
    <div class="empty"><p>No templates rendered this request.</p></div>
@else
    <table>
        <thead>
            <tr><th style="width:44px;">#</th><th style="width:96px;">Time</th><th>Template</th></tr>
        </thead>
        <tbody>
        @foreach($templates as $i => $t)
            <tr>
                <td>{{ $i + 1 }}</td>
                <td><span class="font-normal">{{ number_format((float) ($t['time_ms'] ?? 0), 2) }} ms</span></td>
                <td title="{{ $t['name'] ?? '' }}">{{ \Flute\Core\Debug\DebugFormat::shortPath((string) ($t['name'] ?? '')) }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
@endif
