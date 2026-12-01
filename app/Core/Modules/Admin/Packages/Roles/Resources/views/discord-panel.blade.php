@php
    /** @var array{available:bool,mode:string,guildId:?string,hasToken:bool,mapped:int,total:int} $status */
    /** @var array|null $probe */
    /** @var array|null $sync */
    /** @var bool $canEditKeys */
    $probe = $probe ?? null;
    $sync = $sync ?? null;
@endphp
<section class="flute-dsc" id="discord-panel" data-flute-component="discord-panel">
    <header class="flute-dsc__head">
        <span class="flute-dsc__title">{{ __('admin-roles.discord.panel_title') }}</span>
        <span class="flute-dsc__mode">{{ __('admin-roles.discord.mode.' . $status['mode']) }}</span>
        <span class="flute-dsc__mapped">{{ __('admin-roles.discord.mapped_short', [
            'mapped' => $status['mapped'],
            'total' => $status['total'],
        ]) }}</span>

        <span class="flute-dsc__buttons">
            <button
                type="button"
                class="flute-ui-button flute-ui-button--secondary flute-ui-button--small"
                data-flute-action="testDiscordConnection"
            >
                {{ __('admin-roles.discord.test') }}
            </button>
            <button
                type="button"
                class="flute-ui-button flute-ui-button--secondary flute-ui-button--small"
                data-flute-action="syncDiscordRoles"
                data-confirm="{{ __('admin-roles.discord.sync_confirm') }}"
            >
                {{ __('admin-roles.discord.sync') }}
            </button>
        </span>
    </header>

    @if($canEditKeys)
        <details class="flute-disclosure" @if(!$status['hasToken'] || !$status['guildId']) open @endif>
        <summary class="flute-disclosure__summary">
            <x-icon path="sl.linear.alt-arrow-right" class="flute-disclosure__chevron" />
            <span>{{ __('admin-roles.discord.bot_credentials') }}</span>
        </summary>
        <div class="flute-disclosure__body">
        <form
            class="flute-dsc__keys"
            data-flute-form="discord-keys"
            method="post"
            action="{{ url('/admin/roles?_action=saveDiscordKeys') }}"
        >
            <input type="hidden" name="x-csrf-token" value="{{ csrf_token() }}">

            {{-- Guild id goes first and the secret is new-password: a leading password field makes browsers treat the pair as a login form. --}}
            <label class="flute-dsc__field">
                <span class="flute-dsc__label">{{ __('admin-roles.discord.guild') }}</span>
                <input
                    class="flute-dsc__input"
                    type="text"
                    name="discord_guild_id"
                    value="{{ $status['guildId'] }}"
                    inputmode="numeric"
                    autocomplete="off"
                    data-1p-ignore
                    data-lpignore="true"
                    placeholder="{{ __('admin-roles.discord.guild_placeholder') }}"
                >
            </label>

            <label class="flute-dsc__field">
                <span class="flute-dsc__label">{{ __('admin-roles.discord.token') }}</span>
                <input
                    class="flute-dsc__input"
                    type="password"
                    name="discord_token"
                    value=""
                    autocomplete="new-password"
                    data-1p-ignore
                    data-lpignore="true"
                    placeholder="{{ $status['hasToken']
                        ? __('admin-roles.discord.token_kept')
                        : __('admin-roles.discord.token_placeholder') }}"
                >
            </label>

            <button type="submit" class="flute-ui-button flute-ui-button--secondary flute-ui-button--small">
                {{ __('admin-roles.buttons.save') }}
            </button>
        </form>
        </div>
        </details>
    @endif

    @if($probe !== null)
        <ul class="flute-dsc__checks">
            @foreach($probe['checks'] as $check)
                <li class="flute-dsc__check flute-dsc__check--{{ $check['state'] }}">
                    <x-icon
                        :path="$check['state'] === 'ok'
                            ? 'sl.linear.check-circle'
                            : ($check['state'] === 'warn' ? 'sl.linear.info-circle' : 'sl.linear.close-circle')"
                        class="flute-dsc__check-icon"
                    />
                    <span>
                        {{ __('admin-roles.discord.checks.' . $check['key'] . '.' . $check['state']) }}
                        @if($check['detail'] !== '')
                            <span class="flute-dsc__check-detail">{{ $check['detail'] }}</span>
                        @endif
                    </span>
                </li>
            @endforeach
        </ul>
    @endif

    @if($sync !== null)
        <div class="flute-dsc__sync">
            <p class="flute-dsc__sync-line">
                {{ __('admin-roles.discord.sync_report', [
                    'done' => $sync['processed'],
                    'total' => $sync['total'],
                    'ok' => $sync['synced'],
                    'failed' => $sync['failed'],
                ]) }}
            </p>
            @if($sync['remaining'] > 0)
                <button
                    type="button"
                    class="flute-ui-button flute-ui-button--secondary flute-ui-button--small"
                    data-flute-action="syncDiscordRoles"
                    data-action-params='@json(['offset' => $sync['nextOffset']])'
                >
                    {{ __('admin-roles.discord.sync_continue', ['count' => $sync['remaining']]) }}
                </button>
            @endif
        </div>
    @endif

    <p class="flute-dsc__hint">{{ __('admin-roles.discord.map_hint') }}</p>
</section>
