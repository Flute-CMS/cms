@php
    /** @var array<string,mixed> $data */
    $available = (bool) ($data['available'] ?? false);
    $total = (int) ($data['total'] ?? 0);
    $counts = $data['counts'] ?? ['error' => 0, 'warning' => 0, 'info' => 0, 'debug' => 0];
    $records = $data['records'] ?? [];
    $errors = (int) ($counts['error'] ?? 0);
    $warnings = (int) ($counts['warning'] ?? 0);

    $buckets = [
        'error' => 'Errors',
        'warning' => 'Warnings',
        'info' => 'Info',
        'debug' => 'Debug',
    ];
    $grouped = [];
    foreach ($records as $r) {
        $grouped[$r['bucket'] ?? 'debug'][] = $r;
    }
@endphp
<h2>Logs</h2>

<div class="metrics">
    <div class="metric-group">
        <div class="metric">
            <span class="value">{{ $total }}</span>
            <span class="label">Total</span>
        </div>
        <div class="metric">
            <span class="value {{ $errors > 0 ? 'status-error' : '' }}">{{ $errors }}</span>
            <span class="label">Errors</span>
        </div>
        <div class="metric">
            <span class="value {{ $warnings > 0 ? 'status-warning' : '' }}">{{ $warnings }}</span>
            <span class="label">Warnings</span>
        </div>
    </div>
</div>

@if(!$available)
    <div class="empty"><div class="empty-panel">
        <p>Log buffer not attached this request &mdash; no Monolog handler was buffering records.</p>
    </div></div>
@elseif($total === 0)
    <div class="empty"><div class="empty-panel"><p>No log records captured this request.</p></div></div>
@else
    @foreach($buckets as $bucket => $title)
        @php $rows = $grouped[$bucket] ?? []; @endphp
        @if(!empty($rows))
            <h3>{{ $title }} <span class="badge status-{{ $bucket === 'error' ? 'error' : ($bucket === 'warning' ? 'warning' : 'success') }}">{{ count($rows) }}</span></h3>
            <table>
                <thead>
                    <tr>
                        <th style="width:96px;">Time</th>
                        <th style="width:110px;">Channel</th>
                        <th>Message</th>
                    </tr>
                </thead>
                <tbody>
                @foreach($rows as $r)
                    <tr>
                        <td><span class="font-normal">{{ $r['time'] ?? '' }}</span></td>
                        <td><small class="text-muted">{{ $r['channel'] ?? '' }}</small></td>
                        <td>
                            <span class="pre-text">{{ $r['message'] ?? '' }}</span>
                            @if(!empty($r['context']))
                                <code class="code-block">{{ $r['context'] }}</code>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    @endforeach
@endif
