@php
    /** @var array<string,mixed> $data */
    $available = (bool) ($data['available'] ?? false);
    $messages = $data['messages'] ?? [];
    $defined = (int) ($data['defined'] ?? 0);
    $missing = (int) ($data['missing'] ?? 0);
    $fallback = (int) ($data['fallback'] ?? 0);
    $total = (int) ($data['total'] ?? 0);
    $badge = ['defined' => 'status-success', 'missing' => 'status-error', 'fallback' => 'status-warning'];
@endphp
<h2>Translation</h2>

@if(!$available)
    <div class="empty">
        <p>Translation data unavailable{{ ($data['reason'] ?? '') ? ' — ' . $data['reason'] : '' }}.</p>
    </div>
@else
<div class="metrics">
    <div class="metric-group">
        <div class="metric">
            <span class="value">{{ $defined }}</span>
            <span class="label">Defined</span>
        </div>
        <div class="metric">
            <span class="value {{ $missing > 0 ? 'status-error' : '' }}">{{ $missing }}</span>
            <span class="label">Missing</span>
        </div>
        <div class="metric">
            <span class="value {{ $fallback > 0 ? 'status-warning' : '' }}">{{ $fallback }}</span>
            <span class="label">Fallback</span>
        </div>
        <div class="metric">
            <span class="value value--text">{{ $data['locale'] ?: 'n/a' }}</span>
            <span class="label">Locale{{ ($data['fallback_locale'] ?? '') ? ' → ' . $data['fallback_locale'] : '' }}</span>
        </div>
    </div>
</div>

<div class="callout">
    <p class="text-muted">
        Flute's translator does not record per-request lookups, so these are the messages the
        request's locale(s) loaded. <strong>Missing</strong> = key present but blank;
        <strong>fallback</strong> = key served from <code>{{ $data['fallback_locale'] ?: 'the fallback locale' }}</code>.
    </p>
</div>

@include('profiler::panels._table', [
    'title' => 'Loaded domains',
    'empty' => 'No domains loaded',
    'rows' => array_fill_keys((array) ($data['domains'] ?? []), 'loaded'),
])

<h3>Messages @if($total > count($messages))<small class="text-muted">(showing {{ count($messages) }} of {{ $total }})</small>@endif</h3>
@if(empty($messages))
    <div class="empty"><p>No translation keys loaded this request.</p></div>
@else
    <table>
        <thead>
            <tr><th style="width:44px;">#</th><th style="width:120px;">Status</th><th style="width:110px;">Locale</th><th>Domain / Key</th></tr>
        </thead>
        <tbody>
        @foreach($messages as $i => $m)
            @php $status = (string) ($m['status'] ?? 'defined'); @endphp
            <tr>
                <td>{{ $i + 1 }}</td>
                <td><span class="badge {{ $badge[$status] ?? '' }}">{{ $status }}</span></td>
                <td><span class="font-normal">{{ $m['locale'] ?? '' }}</span></td>
                <td>
                    <span class="text-muted">{{ $m['domain'] ?? 'messages' }}</span>
                    <span class="text-muted"> · </span>
                    <span>{{ $m['id'] ?? '' }}</span>
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
@endif
@endif
