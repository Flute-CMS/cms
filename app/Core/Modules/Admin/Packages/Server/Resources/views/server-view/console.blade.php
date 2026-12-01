@php
    /**
     * Transport (panel websocket, log polling, RCON, GameLink) is picked by ServerConsoleController.
     *
     * @var \Flute\Core\Database\Entities\Server $server
     * @var list<string> $commands known commands of this game, for autocomplete
     * @var list<string> $quick harmless read-only commands shown as chips
     */
    $action = url('/admin/ui/action?_surface=server.edit&_action=sendPanelCommand&id=' . $server->id);
    $listId = 'sv-console-cmds-' . $server->id;
@endphp
<div
    class="flute-console"
    data-console-ws="{{ url('/admin/servers/console-ws?id=' . $server->id) }}"
    data-console-cmd="{{ url('/admin/servers/console-cmd') }}"
    data-console-id="{{ $server->id }}"
    data-l10n-live="{{ __('admin-server.view.console_live') }}"
    data-l10n-connecting="{{ __('admin-server.view.console_connecting') }}"
    data-l10n-offline="{{ __('admin-server.view.console_offline') }}"
    data-l10n-rcon="{{ __('admin-server.view.console_rcon') }}"
    data-l10n-rcon-hint="{{ __('admin-server.view.console_rcon_hint') }}"
    data-l10n-link="{{ __('admin-server.page.console_link') }}"
    data-l10n-link-hint="{{ __('admin-server.page.console_link_hint') }}"
    data-l10n-blocked="{{ __('admin-server.view.console_blocked', ['%origin%' => request()->getSchemeAndHttpHost()]) }}"
>
    <div class="flute-console__bar-top">
        <span class="flute-console__status" data-console-status>
            <i class="flute-console__status-dot"></i>
            <span data-console-status-label>{{ __('admin-server.view.console_connecting') }}</span>
        </span>
        @if($quick !== [])
            <span class="flute-console__quick">
                @foreach($quick as $cmd)
                    <button type="button" class="flute-console__chip" data-console-run="{{ $cmd }}">{{ $cmd }}</button>
                @endforeach
            </span>
        @endif
        <button type="button" class="flute-console__clear" data-console-clear data-tooltip="{{ __('admin-server.page.console_clear') }}" aria-label="{{ __('admin-server.page.console_clear') }}">
            <x-icon path="sl.linear.trash-bin-trash" />
        </button>
    </div>
    <div class="flute-console__screen" data-console-log data-ai-selectable data-ai-ref="{{ json_encode(['kind' => 'server', 'id' => (string) $server->id, 'label' => (string) $server->name], JSON_UNESCAPED_UNICODE) }}">
        <p class="flute-console__welcome">{{ __('admin-server.view.console_welcome') }}</p>
    </div>
    <form class="flute-console__bar" data-flute-form="server-view-console" method="post" action="{{ $action }}">
        <input type="hidden" name="x-csrf-token" value="{{ csrf_token() }}">
        <span class="flute-console__prompt" aria-hidden="true">❯</span>
        <input
            type="text"
            name="command"
            class="flute-console__input"
            placeholder="{{ __('admin-server.page.console_placeholder') }}"
            aria-label="{{ __('admin-server.panel.command_placeholder') }}"
            autocomplete="off"
            spellcheck="false"
            list="{{ $listId }}"
            required
        >
        <datalist id="{{ $listId }}">
            @foreach($commands as $cmd)<option value="{{ $cmd }}"></option>@endforeach
        </datalist>
        <button type="submit" class="flute-console__send" data-tooltip="{{ __('admin-server.panel.send') }}" aria-label="{{ __('admin-server.panel.send') }}">
            <x-icon path="sl.linear.plain" />
        </button>
    </form>
</div>
