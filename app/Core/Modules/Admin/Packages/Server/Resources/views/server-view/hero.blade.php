@php
    /**
     * Server page header; the whole block is one [data-live-poll] zone filled by hydrateLiveMetrics() (admin-tables-live.js).
     *
     * @var \Flute\Core\Database\Entities\Server $server
     * @var array<string, mixed> $snapshot
     * @var string $game
     * @var string $address
     * @var string|null $connectUrl steam://connect/… for Steam games
     * @var int $spareAddresses spare connect addresses (proxies) besides the primary one
     * @var string|null $art game capsule image
     * @var bool $canPower
     * @var bool $hasPanel panel reports CPU/RAM
     * @var bool $hasTps
     * @var bool $hasMap the game reports a map name
     * @var list<int> $spark players history, percent of max
     * @var list<array<string, mixed>> $menu more-menu items
     * @var list<\Flute\Core\Players\Values\Badge> $badges from modules
     * @var list<\Flute\Core\Players\Values\QuickAction> $quickActions from modules
     */
    $online = !empty($snapshot['online']);
    $players = isset($snapshot['players']) ? (int) $snapshot['players'] : null;
    $max = (int) ($snapshot['maxPlayers'] ?? 0);
    $panel = is_array($snapshot['panel'] ?? null) ? $snapshot['panel'] : null;
    $map = trim((string) ($snapshot['map'] ?? ''));
    $uptime = (int) ($panel['uptime'] ?? 0) > 0 ? intdiv((int) $panel['uptime'], 1000) : (int) ($snapshot['uptime'] ?? 0);
    $fmtUptime = static fn (int $s): string => $s > 0 ? \Flute\Core\UI\Duration::short($s) : '—';
    $fmtBytes = static fn (int $b): string => $b >= 1073741824 ? number_format($b / 1073741824, 1) . ' GB' : round($b / 1048576) . ' MB';
    $state = !$server->enabled ? 'disabled' : ($online ? 'online' : 'offline');
@endphp
<header
    class="sv-hero is-{{ $online ? 'online' : 'offline' }} @if(!$server->enabled) is-disabled @endif"
    @if($server->enabled)
        data-live-poll
        data-live-url="{{ url('/admin/servers/status?id=' . $server->id) }}"
        data-live-interval="15000"
    @endif
>
    <div class="sv-hero__main">
        <span class="sv-hero__tile" aria-hidden="true">
            <x-icon path="sl.linear.gamepad" />
            @if($art)<img src="{{ $art }}" alt="" loading="lazy" data-img-error="remove">@endif
        </span>

        <div class="sv-hero__ident">
            <div class="sv-hero__title">
                <h1 class="sv-hero__name">{{ $server->name }}</h1>
                <span class="sv-pill sv-pill--{{ $state }}">
                    <i class="sv-pill__dot"></i>
                    @if($server->enabled)
                        <span data-metric="state">{{ __($online ? 'admin-server.status.online' : 'admin-server.status.offline') }}</span>
                    @else
                        <span>{{ __('admin-server.status.inactive') }}</span>
                    @endif
                </span>
                @foreach($badges as $badge)
                    <span class="flute-badge flute-badge--{{ in_array($badge->tone, ['danger', 'warning', 'success'], true) ? $badge->tone : 'muted' }}">
                        @if($badge->icon)<x-icon :path="$badge->icon" />@endif
                        {{ __($badge->label) }}
                    </span>
                @endforeach
            </div>
            <div class="sv-hero__meta">
                <button type="button" class="sv-hero__addr" data-flute-copy="{{ $address }}" data-tooltip="{{ __('admin-server.view.copy_address') }}">
                    <span>{{ $address }}</span>
                    <x-icon path="sl.linear.copy" />
                </button>
                <span class="sv-hero__game">{{ $game }}</span>
                @if(($spareAddresses ?? 0) > 0)
                    <span class="sv-hero__game">{{ __('admin-server.view.spare_addresses', ['count' => $spareAddresses]) }}</span>
                @endif
            </div>
        </div>

        <div class="sv-hero__actions">
            @if($connectUrl)
                <a class="flute-ui-button flute-ui-button--secondary flute-ui-button--small sv-hero__connect" href="{{ $connectUrl }}">
                    <x-icon path="sl.linear.play" />
                    <span>{{ __('admin-server.page.connect') }}</span>
                </a>
            @endif
            @if($canPower && user()->can('admin.servers'))
                <span class="flute-power-group" role="group" aria-label="{{ __('admin-server.page.power') }}">
                    <button type="button" class="flute-power-group__btn flute-power-group__btn--start" data-flute-action="panelStart" data-row-id="{{ $server->id }}" data-tooltip="{{ __('admin-server.panel.start') }}" aria-label="{{ __('admin-server.panel.start') }}">
                        <x-icon path="sl.linear.play" />
                    </button>
                    <button type="button" class="flute-power-group__btn flute-power-group__btn--restart" data-flute-action="panelRestart" data-row-id="{{ $server->id }}" data-confirm="{{ __('admin-server.page.confirm_restart') }}" data-tooltip="{{ __('admin-server.panel.restart') }}" aria-label="{{ __('admin-server.panel.restart') }}">
                        <x-icon path="sl.linear.refresh" />
                    </button>
                    <button type="button" class="flute-power-group__btn flute-power-group__btn--stop" data-flute-action="panelStop" data-row-id="{{ $server->id }}" data-confirm="{{ __('admin-server.panel.confirm_stop') }}" data-tooltip="{{ __('admin-server.panel.stop') }}" aria-label="{{ __('admin-server.panel.stop') }}">
                        <x-icon path="sl.linear.stop" />
                    </button>
                </span>
            @endif
            @foreach($quickActions as $action)
                <button type="button"
                    class="flute-ui-button flute-ui-button--{{ $action->variant === 'default' ? 'secondary' : $action->variant }} flute-ui-button--small"
                    data-row-id="{{ $server->id }}"
                    @if($action->fields !== [])
                        data-flute-surface-open="{{ \Flute\Admin\Packages\Server\Surfaces\ServerActionSurface::ID }}"
                        data-surface-params="{{ \Flute\Admin\Packages\Server\Surfaces\ServerActionSurface::params($action) }}"
                    @else
                        data-flute-action="{{ $action->id }}"
                        @if($action->confirm) data-confirm="{{ __($action->prompt()) }}" @endif
                    @endif>
                    @if($action->icon)<x-icon :path="$action->icon" />@endif
                    <span>{{ __($action->label) }}</span>
                </button>
            @endforeach
            <x-admin::more-menu :items="$menu" :ask="['kind' => 'server', 'id' => (string) $server->id, 'label' => (string) $server->name]" />
        </div>
    </div>

    @if($server->enabled)
        <dl class="sv-live">
            <div class="sv-live__cell sv-live__cell--players">
                <dt>{{ __('admin-server.view.players_label') }}</dt>
                <dd>
                    <span class="sv-live__value" data-metric="players">@if($online && $players !== null){{ $players }}@if($max > 0) / {{ $max }}@endif @else—@endif</span>
                    <svg class="sv-live__spark" data-spark="players" data-spark-max="100" data-spark-seed="{{ json_encode($spark) }}" viewBox="0 0 100 24" preserveAspectRatio="none" aria-hidden="true">
                        <polygon points=""></polygon>
                        <polyline points=""></polyline>
                    </svg>
                </dd>
            </div>
            @if($hasMap ?? true)
                <div class="sv-live__cell">
                    <dt>{{ __('admin-server.view.map_title') }}</dt>
                    <dd><span class="sv-live__value sv-live__value--text" data-metric="map">{{ $online && $map !== '' ? $map : '—' }}</span></dd>
                </div>
            @endif
            {{-- Only a panel or GameLink reports uptime; without one the tile would stay a dash. --}}
            @if($online && $uptime > 0)
                <div class="sv-live__cell">
                    <dt>{{ __('admin-server.view.uptime_label') }}</dt>
                    <dd><span class="sv-live__value" data-metric="uptime">{{ $fmtUptime($uptime) }}</span></dd>
                </div>
            @endif
            @if($hasTps)
                <div class="sv-live__cell">
                    <dt>TPS</dt>
                    <dd><span class="sv-live__value" data-metric="tps">{{ $snapshot['tps'] ?? '—' }}</span></dd>
                </div>
            @endif
            @if($hasPanel)
                <div class="sv-live__cell">
                    <dt>CPU</dt>
                    <dd><span class="sv-live__value" data-metric="cpu">{{ $panel !== null ? $panel['cpu'] . '%' : '—' }}</span></dd>
                </div>
                <div class="sv-live__cell">
                    <dt>RAM</dt>
                    <dd><span class="sv-live__value" data-metric="ram">{{ $panel !== null ? $fmtBytes((int) $panel['memory']) : '—' }}</span></dd>
                </div>
            @endif
        </dl>
    @endif
</header>
<script src="@at('Core/Modules/Admin/Packages/Server/Resources/assets/js/server-view.js', true)" defer @nonce></script>
