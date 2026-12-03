@php
    /** @var \Flute\Core\Database\Entities\Server $server */
    /** @var \Flute\Core\Database\Entities\PanelConnection $connection */
    /** @var array{state: string, cpu: float, memory: int, memoryLimit: int, disk: int, uptime: int}|null $resources */
    /** @var string|null $error */
    $fmtBytes = static function (int $bytes): string {
        if ($bytes >= 1073741824) {
            return number_format($bytes / 1073741824, 1, '.', ' ') . ' GB';
        }
        return number_format($bytes / 1048576, 0, '.', ' ') . ' MB';
    };
    $state = $resources['state'] ?? null;
    $stateTone = match ($state) {
        'running' => 'success',
        'starting', 'stopping' => 'warning',
        default => '',
    };
@endphp
<div class="flute-panel-status">
    <div class="flute-panel-status__head">
        <span class="flute-panel-status__conn">
            <x-icon path="sl.linear.plug-circle" />
            {{ $connection->name }} · <span class="flute-panel-status__id">{{ $server->panel_identifier }}</span>
        </span>
        @if($state !== null)
            <span class="flute-surface-badge @if($stateTone) flute-surface-badge--{{ $stateTone }} @endif">
                {{ __('admin-server.panel.states.' . $state) !== 'admin-server.panel.states.' . $state ? __('admin-server.panel.states.' . $state) : $state }}
            </span>
        @endif
    </div>

    @if($error !== null)
        <div class="flute-alert flute-alert--danger" role="alert">
            <div class="flute-alert__body"><p class="flute-alert__text">{{ $error }}</p></div>
        </div>
    @elseif($resources !== null)
        <div class="flute-panel-status__grid">
            <span class="flute-panel-status__stat">
                <span class="flute-panel-status__stat-label">CPU</span>
                <span class="flute-panel-status__stat-value">{{ number_format($resources['cpu'], 1) }}%</span>
            </span>
            <span class="flute-panel-status__stat">
                <span class="flute-panel-status__stat-label">RAM</span>
                <span class="flute-panel-status__stat-value">{{ $fmtBytes($resources['memory']) }}@if($resources['memoryLimit'] > 0) / {{ $fmtBytes($resources['memoryLimit']) }}@endif</span>
            </span>
            <span class="flute-panel-status__stat">
                <span class="flute-panel-status__stat-label">{{ __('admin-server.panel.disk') }}</span>
                <span class="flute-panel-status__stat-value">{{ $fmtBytes($resources['disk']) }}</span>
            </span>
        </div>
    @endif

    <div class="flute-panel-status__power">
        <button type="button" class="flute-ui-button flute-ui-button--secondary" data-flute-action="panelStart" data-row-id="{{ $server->id }}">
            <x-icon path="sl.linear.play" />
            <span>{{ __('admin-server.panel.start') }}</span>
        </button>
        <button type="button" class="flute-ui-button flute-ui-button--secondary" data-flute-action="panelRestart" data-row-id="{{ $server->id }}">
            <x-icon path="sl.linear.refresh" />
            <span>{{ __('admin-server.panel.restart') }}</span>
        </button>
        <button
            type="button"
            class="flute-ui-button flute-ui-button--danger"
            data-flute-action="panelStop"
            data-row-id="{{ $server->id }}"
            data-confirm="{{ __('admin-server.panel.confirm_stop') }}"
        >
            <x-icon path="sl.linear.stop" />
            <span>{{ __('admin-server.panel.stop') }}</span>
        </button>
    </div>
</div>
