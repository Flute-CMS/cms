@php
    /** @var array<string,mixed> $data */
    $exceptions = $data['exceptions'] ?? [];
    $count = (int) ($data['count'] ?? 0);
    $fatal = (int) ($data['fatal'] ?? 0);
@endphp
<h2>Exceptions</h2>

<div class="metrics">
    <div class="metric-group">
        <div class="metric">
            <span class="value {{ $count > 0 ? 'status-warning' : '' }}">{{ $count }}</span>
            <span class="label">Captured</span>
        </div>
        <div class="metric">
            <span class="value {{ $fatal > 0 ? 'status-error' : '' }}">{{ $fatal }}</span>
            <span class="label">Fatal / uncaught</span>
        </div>
    </div>
</div>

@if(empty($exceptions))
    <div class="empty"><div class="empty-panel"><p>No errors or exceptions captured this request.</p></div></div>
@else
    @foreach($exceptions as $e)
        <div class="trace">
            <div class="trace__head status-{{ !empty($e['fatal']) ? 'error' : 'warning' }}">
                <strong>{{ $e['type'] ?? 'error' }}</strong>
                <code class="trace__src">{{ ($e['file'] ?? '') }}:{{ $e['line'] ?? 0 }}</code>
            </div>
            <div class="trace__body">
                <p class="trace__msg">{{ $e['message'] ?? '' }}</p>
                @if(!empty($e['trace']))
                    <details>
                        <summary>Stack trace ({{ count($e['trace']) }})</summary>
                        <ol class="trace__frames">
                            @foreach($e['trace'] as $frame)
                                <li>{{ $frame }}</li>
                            @endforeach
                        </ol>
                    </details>
                @endif
            </div>
        </div>
    @endforeach
@endif
