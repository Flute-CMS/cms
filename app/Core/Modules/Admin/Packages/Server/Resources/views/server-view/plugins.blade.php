@php
    /**
     * Plugins tab, in three parts (head, GameLink fold, hosting panel row) chosen by $part.
     *
     * @var string $part
     * @var \Flute\Core\Database\Entities\Server $server
     * @var list<array<string, mixed>> $rows
     * @var array{tone: string, text: string} $link
     * @var ?\Flute\Core\Database\Entities\PanelConnection $panel
     * @var ?string $panelLabel
 * @var ?string $panelLogo
 * @var ?string $panelOpen  the server in the panel's own UI, when it has one
 * @var string $panelLinkUrl
     */
@endphp
@if($part === 'head')
    <section class="sv-plugins">
        <header class="sv-plugins__head">
            <p class="sv-plugins__lead">{{ __('admin-server.plugins.tab.lead') }}</p>
            <a class="flute-ui-button flute-ui-button--primary flute-ui-button--small" href="{{ url('/admin/servers/database?server=' . $server->id) }}">
                <x-icon path="sl.linear.add-circle" />
                <span>{{ __('admin-server.plugins.tab.add') }}</span>
            </a>
        </header>
        @include('admin-server::plugins.list', ['rows' => $rows, 'actions' => true])
        @if($rows === [])
            <p class="sv-plugins__empty">{{ __('admin-server.plugins.tab.empty') }}</p>
        @endif
    </section>
@elseif($part === 'link')
    <ul class="sv-plugin-list sv-plugins__link">
        <li class="sv-plugin-row">
            @include('admin-server::plugins.logo', ['plugin' => ['label' => 'GameLink', 'logo' => asset('assets/img/flute_logo.svg')]])
            <span class="sv-plugin-row__text">
                <span class="sv-plugin-row__name">GameLink</span>
                <span class="sv-plugin-row__status">
                    <span class="sv-plugin-row__state"><span class="flute-dot flute-dot--{{ $link['tone'] }}" aria-hidden="true"></span>{{ $link['text'] }}</span>
                    @if($link['live'])
                        <span class="sv-plugin-row__sep">·</span>{{ __('admin-server.plugins.link.synced', ['%ago%' => $link['ago']]) }}
                        <span class="sv-plugin-row__sep">·</span>{{ __('admin-server.plugins.link.token') }} <code>{{ $link['prefix'] }}••••</code>
                    @endif
                </span>
            </span>
            @if($link['live'])
                <form method="post" action="{{ url('/admin/ui/action?_surface=server.edit&_action=resetConnectToken&id=' . $server->id) }}" data-flute-form="server-connect-rotate">
                    <input type="hidden" name="x-csrf-token" value="{{ csrf_token() }}">
                    <button type="submit" class="flute-ui-button flute-ui-button--ghost flute-ui-button--small" data-confirm="{{ __('admin-server.connect.confirm_reset') }}">
                        <span>{{ __('admin-server.plugins.link.rotate') }}</span>
                    </button>
                </form>
            @endif
        </li>
    </ul>
@elseif($panel !== null)
    <ul class="sv-plugin-list sv-plugins__link">
        <li class="sv-plugin-row">
            @include('admin-server::panels.logo', ['logo' => $panelLogo])
            <span class="sv-plugin-row__text">
                <span class="sv-plugin-row__name">{{ $panelLabel }}</span>
                <span class="sv-plugin-row__status">
                    <span class="flute-dot flute-dot--{{ $panel->isBroken() ? 'danger' : 'success' }}" aria-hidden="true"></span>{{ __($panel->isBroken() ? 'admin-server.panels.state.broken_short' : 'admin-server.panels.server.linked') }}
                    <span class="sv-plugin-row__sep">·</span><code>{{ $server->panel_identifier }}</code>
                </span>
            </span>
            <x-admin::more-menu quiet :items="array_values(array_filter([
                $panelOpen ? ['label' => 'admin-server.view.open_in_panel', 'icon' => 'sl.linear.square-arrow-right-up', 'href' => $panelOpen, 'external' => true] : null,
                ['label' => 'admin-server.panels.server.change', 'icon' => 'sl.linear.pen', 'href' => $panelLinkUrl],
                ['label' => 'admin-server.panels.server.unlink', 'icon' => 'sl.linear.link-broken', 'action' => 'unlinkPanel', 'rowId' => $server->id, 'confirm' => 'admin-server.panels.server.confirm_unlink', 'danger' => true],
            ]))" />
        </li>
    </ul>
@else
    <p class="sv-plugins__panel">
        {{ __('admin-server.panels.server.ask') }}
        <a href="{{ $panelLinkUrl }}">{{ __('admin-server.panels.server.link') }}</a>
    </p>
@endif
