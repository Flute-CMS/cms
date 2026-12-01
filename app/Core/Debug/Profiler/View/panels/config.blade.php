@php
    /** @var array<string,mixed> $data */
    /** @var \Flute\Core\Debug\Profiler\Collector\ConfigCollector $collector */
    $env = (string) ($data['environment'] ?? 'prod');
    $envClass = in_array($env, ['prod', 'production'], true) ? 'warning' : 'success';
    $extensions = (array) ($data['extensions'] ?? []);
    $missing = (int) ($data['ext_missing_required'] ?? 0);
@endphp
<h2>Configuration</h2>

<div class="metrics">
    <div class="metric-group">
        <div class="metric">
            <span class="value">{{ $data['engine_version'] ?? 'n/a' }}</span>
            <span class="label">Engine version</span>
        </div>
        <div class="metric">
            <span class="value">{{ $data['php_version'] ?? PHP_VERSION }}</span>
            <span class="label">PHP version</span>
        </div>
        <div class="metric">
            <span class="value status-{{ $envClass }}">{{ $env }}</span>
            <span class="label">Environment</span>
        </div>
        <div class="metric">
            <span class="value status-{{ ($data['debug'] ?? false) ? 'warning' : 'success' }}">{{ ($data['debug'] ?? false) ? 'on' : 'off' }}</span>
            <span class="label">Debug</span>
        </div>
        <div class="metric">
            <span class="value">{{ (int) ($data['modules_active'] ?? 0) }} / {{ (int) ($data['modules_total'] ?? 0) }}</span>
            <span class="label">Active modules</span>
        </div>
    </div>
</div>

@include('profiler::panels._table', ['title' => 'Application', 'rows' => array_filter([
    'App name' => $data['app_name'] ?? '',
    'Engine version' => $data['engine_version'] ?? '',
    'Environment' => $env,
    'Debug mode' => ($data['debug'] ?? false) ? 'Enabled' : 'Disabled',
    'Development mode' => ($data['development'] ?? false) ? 'Enabled' : 'Disabled',
    'Performance mode' => ($data['performance'] ?? false) ? 'Enabled' : 'Disabled',
    'Timezone' => $data['timezone'] ?? '',
    'Locale' => $data['locale'] ?? '',
    'Active / total modules' => (int) ($data['modules_active'] ?? 0) . ' / ' . (int) ($data['modules_total'] ?? 0),
], static fn ($v) => $v !== '' && $v !== null)])

@include('profiler::panels._table', ['title' => 'PHP', 'rows' => array_filter([
    'Version' => $data['php_version'] ?? PHP_VERSION,
    'SAPI' => $data['php_sapi'] ?? '',
    'Loaded extensions' => (string) ((int) ($data['ext_loaded_count'] ?? 0)),
    'Missing required extensions' => $missing > 0 ? (string) $missing : '0',
], static fn ($v) => $v !== '' && $v !== null)])

<h3>PHP Extensions</h3>
@if(empty($extensions))
    <div class="empty"><p>No extension data</p></div>
@else
    <table>
        <thead><tr><th style="width:220px;">Extension</th><th style="width:120px;">Status</th><th>Description</th></tr></thead>
        <tbody>
        @foreach($extensions as $ext)
            @php
                $loaded = (bool) ($ext['loaded'] ?? false);
                $required = (bool) ($ext['required'] ?? false);
                if ($loaded) {
                    $badge = 'badge-success'; $text = 'loaded';
                } elseif ($required) {
                    $badge = 'badge-danger'; $text = 'missing';
                } else {
                    $badge = 'badge-warning'; $text = 'not loaded';
                }
            @endphp
            <tr>
                <th>{{ $ext['name'] ?? '' }}@if($required) <span class="text-muted text-small">(required)</span>@endif</th>
                <td><span class="badge {{ $badge }}">{{ $text }}</span></td>
                <td><span class="font-normal">{{ $ext['description'] ?? '' }}</span></td>
            </tr>
        @endforeach
        </tbody>
    </table>
@endif
