@php
    /**
     * GameLink setup: install the plugin, issue the token, paste one command.
     *
     * @var \Flute\Core\Database\Entities\Server $server
     * @var bool $hasToken
     * @var string $siteUrl
     * @var ?string $fragment id this block reloads under when it is a page fragment of its own
     */
    $resetAction = url('/admin/ui/action?_surface=server.edit&_action=resetConnectToken&id=' . $server->id);
    $revokeAction = url('/admin/ui/action?_surface=server.edit&_action=revokeConnectToken&id=' . $server->id);
    $mod = strtolower((string) $server->mod);
@endphp
<div class="flute-connect" @if(!empty($fragment)) data-flute-component="{{ $fragment }}" @endif>
    <ol class="flute-connect__steps">
        <li>
            {{ __('admin-server.plugins.link.step_install') }}
            <a class="flute-connect__docs" href="{{ \Flute\Admin\UI\Onboarding\Docs::url('start/servers') }}#link" target="_blank" rel="noopener">{{ __('admin-server.plugins.link.step_install_docs') }}<x-icon path="sl.linear.square-arrow-right-up" /></a>
            @include('admin-server::server-view.link-download', ['mod' => $mod])
        </li>
        <li>
            {{ __('admin-server.plugins.link.step_token') }}
            <div class="flute-connect__token-row">
                @if($hasToken)
                    <span class="flute-connect__token">
                        <span class="flute-dot flute-dot--success" aria-hidden="true"></span>
                        {{ __('admin-server.plugins.link.token_on') }}
                        <code class="flute-connect__token-prefix">{{ $server->connect_token_prefix }}…</code>
                    </span>
                    <form method="post" action="{{ $resetAction }}" data-flute-form="server-connect-reset">
                        <input type="hidden" name="x-csrf-token" value="{{ csrf_token() }}">
                        <button type="submit" class="flute-ui-button flute-ui-button--secondary flute-ui-button--small" data-confirm="{{ __('admin-server.connect.confirm_reset') }}">
                            <span>{{ __('admin-server.plugins.link.token_new') }}</span>
                        </button>
                    </form>
                    <form method="post" action="{{ $revokeAction }}" data-flute-form="server-connect-revoke">
                        <input type="hidden" name="x-csrf-token" value="{{ csrf_token() }}">
                        <button type="submit" class="flute-ui-button flute-ui-button--ghost flute-ui-button--small" data-confirm="{{ __('admin-server.connect.confirm_revoke') }}">
                            <span>{{ __('admin-server.connect.revoke') }}</span>
                        </button>
                    </form>
                @else
                    <form method="post" action="{{ $resetAction }}" data-flute-form="server-connect-reset">
                        <input type="hidden" name="x-csrf-token" value="{{ csrf_token() }}">
                        <button type="submit" class="flute-ui-button flute-ui-button--primary flute-ui-button--small">
                            <span>{{ __('admin-server.plugins.link.token_issue') }}</span>
                        </button>
                    </form>
                @endif
            </div>
        </li>
        <li>
            {{ __($hasToken ? 'admin-server.plugins.link.step_command_issued' : 'admin-server.plugins.link.step_command') }}
            @include('admin-server::server-view.link-setup', [
                'siteUrl' => $siteUrl,
                'token' => '<TOKEN>',
                'preview' => true,
                'mod' => $mod,
            ])
        </li>
        <li>{{ __('admin-server.plugins.link.step_done') }}</li>
    </ol>
</div>
