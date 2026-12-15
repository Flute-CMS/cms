@php
    /** @var string $token */
    /** @var string $mod the server's game: picks the one setup command it needs */
    $known = \Flute\Admin\Packages\Server\Support\LinkPluginCatalog::commands($mod, '', '') !== [];
    $siteUrl = rtrim((string) url('/'), '/');
@endphp
<div class="flute-token-modal">
    @if($token !== '')
        <p class="flute-token-modal__desc">{{ __('admin-server.connect.token_modal_desc') }}</p>
        @if(!$known)
        <div class="flute-token-modal__field">
            <code>{{ $token }}</code>
            <button type="button" class="flute-ui-button flute-ui-button--secondary flute-ui-button--small" data-copy-text="{{ $token }}">
                <span>{{ __('admin-server.connect.token_copy') }}</span>
            </button>
        </div>
        @endif
        <section class="flute-token-modal__section">
            <p class="flute-token-modal__label">{{ __('admin-server.link.setup_head.' . ($known ? 'command' : 'config')) }}</p>
            @include('admin-server::server-view.link-setup', ['siteUrl' => $siteUrl, 'token' => $token, 'mod' => $mod])
            @if($known)
                <details class="flute-token-modal__other">
                    <summary>{{ __('admin-server.link.setup_other') }}<x-icon path="sl.linear.alt-arrow-down" /></summary>
                    @include('admin-server::server-view.link-setup', ['siteUrl' => $siteUrl, 'token' => $token, 'mod' => $mod, 'config' => true])
                </details>
            @endif
        </section>
        <p class="flute-token-modal__note">
            <span class="flute-dot flute-dot--warning" aria-hidden="true"></span>
            <span>{{ __('admin-server.connect.token_modal_once') }}</span>
        </p>
    @else
        <p class="flute-token-modal__desc">{{ __('admin-server.connect.token_gone') }}</p>
    @endif
</div>
