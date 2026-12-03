@php
    /** @var array<string,mixed> $data */
    $code = (int) ($data['status'] ?? 0);
    $statusClass = $code >= 500 ? 'error' : ($code >= 400 ? 'warning' : 'success');
@endphp
<h2>Request / Response</h2>

<div class="metrics">
    <div class="metric-group">
        <div class="metric">
            <span class="value">{{ $data['method'] ?? 'GET' }}</span>
            <span class="label">Method</span>
        </div>
        <div class="metric">
            <span class="value status-{{ $statusClass }}">{{ $code }}</span>
            <span class="label">{{ $data['status_text'] ?? 'Status' }}</span>
        </div>
        <div class="metric">
            <span class="value value--text">{{ $data['content_type'] ?: 'n/a' }}</span>
            <span class="label">Content-Type</span>
        </div>
        <div class="metric">
            <span class="value value--text">{{ $data['route'] ?: 'n/a' }}</span>
            <span class="label">Route</span>
        </div>
    </div>
</div>

@include('profiler::panels._table', ['title' => 'Matched route', 'empty' => 'No matched route', 'rows' => array_filter([
    'Route name' => $data['route'] ?? '',
    'Controller' => $data['controller'] ?? '',
    'Methods' => implode(', ', (array) ($data['route_methods'] ?? [])),
])])

@include('profiler::panels._table', ['title' => 'GET Parameters', 'empty' => 'No GET parameters', 'rows' => $data['get'] ?? []])
@include('profiler::panels._table', ['title' => 'POST Parameters', 'empty' => 'No POST parameters', 'rows' => $data['post'] ?? []])
@include('profiler::panels._table', ['title' => 'Request Headers', 'rows' => $data['request_headers'] ?? []])
@include('profiler::panels._table', ['title' => 'Response Headers', 'rows' => $data['response_headers'] ?? []])
@include('profiler::panels._table', ['title' => 'Cookies', 'empty' => 'No cookies', 'rows' => $data['cookies'] ?? []])
@include('profiler::panels._table', ['title' => 'Session', 'empty' => 'No session data', 'rows' => $data['session'] ?? []])
@include('profiler::panels._table', ['title' => 'Server Parameters', 'rows' => $data['server'] ?? []])
