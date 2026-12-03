@php
    /** @var \Flute\Core\Database\Entities\Server $server */
    /** @var array{root: ?string, suggestions: list<array<string, mixed>>, plugins: array<string, list<string>>, link: ?array{plugin: string, command: string}, error: ?string} $scan */
    /** @var array<string, bool> $existing */
    /** @var array<string, mixed> $status */
    /** @var bool $linked */
    $applyAction = url('/admin/ui/action?_surface=server.edit&_action=applyScan&id=' . $server->id);
    $link = $scan['link'] ?? null;
    $plugins = $scan['plugins'] ?? [];
    $rconFound = ($scan['rcon'] ?? null) === 'found' && trim((string) $server->rcon) === '';
    $selectable = ($link !== null && !$linked ? 1 : 0) + ($rconFound ? 1 : 0);
    foreach ($scan['suggestions'] as $s) {
        if (empty($existing[(string) $s['integration']])) {
            $selectable++;
        }
    }
    $st = is_array($status ?? null) ? $status : [];
    $online = !empty($st['online']);
    $panel = is_array($st['panel'] ?? null) ? $st['panel'] : null;
    $fmtBytes = static fn (int $b): string => $b >= 1073741824
        ? number_format($b / 1073741824, 1) . ' GB'
        : (string) round($b / 1048576) . ' MB';
@endphp
<div class="flute-scan">
    <div class="flute-scan__preview {{ $online ? 'is-online' : 'is-offline' }}">
        @if(!empty($st['mapImage']))
            <div class="flute-scan__preview-bg" style="background-image:url('{{ $st['mapImage'] }}')" aria-hidden="true"></div>
        @endif
        <div class="flute-scan__preview-inner">
            <div class="flute-scan__preview-line">
                <span class="flute-scan__preview-state">
                    <i class="flute-scan__preview-dot"></i>
                    {{ __($online ? 'admin-server.view.online' : 'admin-server.view.offline') }}
                </span>
                @if($online && isset($st['players']))
                    <span class="flute-scan__preview-stat" data-tooltip="{{ __('admin-server.view.metric_players') }}">
                        <x-icon path="sl.linear.users-group-rounded" />
                        {{ $st['players'] }}@if(!empty($st['maxPlayers']))<span class="flute-scan__preview-dim">/{{ $st['maxPlayers'] }}</span>@endif
                    </span>
                @endif
                @if($online && !empty($st['map']))
                    <span class="flute-scan__preview-stat" data-tooltip="{{ __('admin-server.view.map_title') }}">
                        <x-icon path="sl.linear.map" />
                        {{ $st['map'] }}
                    </span>
                @endif
            </div>
            @if($panel !== null)
                <div class="flute-scan__preview-metrics">
                    <span><x-icon path="sl.linear.cpu" /> {{ isset($panel['cpu']) ? $panel['cpu'] . '%' : '—' }}</span>
                    <span><x-icon path="sl.linear.spedometer-middle" /> {{ !empty($panel['memory']) ? $fmtBytes((int) $panel['memory']) : '—' }}</span>
                    @if(!empty($panel['disk']))
                        <span><x-icon path="sl.linear.server" /> {{ $fmtBytes((int) $panel['disk']) }}</span>
                    @endif
                </div>
            @endif
        </div>
    </div>
    @if($scan['error'] !== null)
        <div class="flute-alert flute-alert--warning">
            <span class="flute-alert__icon"><x-icon path="sl.linear.danger-circle" /></span>
            <div class="flute-alert__body">
                <p class="flute-alert__text">{{ $scan['error'] }}</p>
            </div>
        </div>
    @else
        @if($scan['suggestions'] === [] && $link === null && !$rconFound)
            <p class="flute-scan__empty">{{ __('admin-server.scan.nothing_found') }}</p>
        @else
            <form class="flute-form" data-flute-form="server-scan-apply-{{ $server->id }}" method="post" action="{{ $applyAction }}">
                <input type="hidden" name="x-csrf-token" value="{{ csrf_token() }}">
                <div class="flute-import-list">
                    <div class="flute-import-list__head">
                        <span>{{ __('admin-server.scan.found', ['%count%' => count($scan['suggestions']) + ($link !== null ? 1 : 0) + ($rconFound ? 1 : 0)]) }}</span>
                        @if($selectable > 1)
                            <button type="button" class="flute-import-list__toggle" data-import-toggle-all>{{ __('def.select_all') }}</button>
                        @endif
                    </div>
                    @if($link !== null)
                        <label class="flute-import-row @if($linked) flute-import-row--suspended @endif">
                            <input type="checkbox" name="selected[]" value="link" data-flute-select
                                @if($linked) disabled @else checked @endif>
                            <span class="flute-import-row__name">
                                {{ __('admin-server.scan.link_title', ['%plugin%' => $link['plugin']]) }}
                                <span class="flute-badge flute-badge--muted">GameLink</span>
                            </span>
                            <span class="flute-import-row__addr">{{ __('admin-server.scan.link_desc', ['%command%' => $link['command']]) }}</span>
                            @if($linked)
                                <span class="flute-surface-badge flute-surface-badge--success">{{ __('admin-server.scan.connected') }}</span>
                            @endif
                        </label>
                    @endif
                    @if($rconFound)
                        <label class="flute-import-row">
                            <input type="checkbox" name="selected[]" value="rcon" data-flute-select checked>
                            <span class="flute-import-row__name">{{ __('admin-server.scan.rcon_title') }}</span>
                            <span class="flute-import-row__addr">{{ __('admin-server.scan.rcon_desc') }}</span>
                        </label>
                    @endif
                    @foreach($scan['suggestions'] as $suggestion)
                        @php $connected = !empty($existing[(string) $suggestion['integration']]); @endphp
                        <label class="flute-import-row @if($connected) flute-import-row--suspended @endif">
                            <input type="checkbox" name="selected[]" value="{{ $suggestion['key'] }}" data-flute-select
                                @if($connected) disabled @else checked @endif>
                            <span class="flute-import-row__name">
                                {{ $suggestion['title'] }}
                                @if(!empty($suggestion['module']))
                                    <span class="flute-badge flute-badge--muted">{{ $suggestion['module'] }}</span>
                                @endif
                            </span>
                            <span class="flute-import-row__addr">
                                {{ __('admin-server.scan.db_desc', ['%database%' => $suggestion['database'], '%host%' => $suggestion['host'] . ':' . $suggestion['port']]) }}
                                @if(!empty($suggestion['extras']['table_name']))
                                    · {{ __('admin-server.scan.table') }}: {{ $suggestion['extras']['table_name'] }}
                                @endif
                            </span>
                            @if($connected)
                                <span class="flute-surface-badge flute-surface-badge--success">{{ __('admin-server.scan.connected') }}</span>
                            @elseif(!$suggestion['known'])
                                <span class="flute-surface-badge flute-surface-badge--warning">{{ __('admin-server.scan.unknown') }}</span>
                            @endif
                        </label>
                    @endforeach
                </div>
            </form>
        @endif

        @if($plugins !== [])
            <details class="flute-surface-section">
                <summary>
                    {{ __('admin-server.scan.plugins') }}
                    <span class="flute-badge flute-badge--muted">{{ array_sum(array_map('count', $plugins)) }}</span>
                </summary>
                <div class="flute-surface-section__body">
                    @foreach($plugins as $group => $names)
                        <p class="flute-scan__group">{{ $group === 'Plugins' ? __('admin-server.scan.group_plugins') : $group }}</p>
                        <div class="flute-scan__chips">
                            @foreach($names as $plugin)
                                <span class="flute-badge">{{ $plugin }}</span>
                            @endforeach
                        </div>
                    @endforeach
                </div>
            </details>
        @endif
    @endif
</div>
