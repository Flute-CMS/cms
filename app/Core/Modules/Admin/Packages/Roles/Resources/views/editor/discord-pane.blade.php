@php
    /** @var bool $enabled */
    /** @var string $panel pre-rendered connection panel (sync on only) */
@endphp
<section id="roles-editor-pane" class="flute-role-pane" data-flute-component="roles-editor-pane">
    <header class="flute-role-pane__head">
        <a class="flute-role-pane__back" href="{{ url('/admin/roles') }}">
            <x-icon path="sl.linear.alt-arrow-left" />
            <span>{{ __('admin-roles.editor.back') }}</span>
        </a>
        <h2 class="flute-role-pane__heading">{{ __('admin-roles.discord_sync.title') }}</h2>
    </header>

    <form
        class="flute-perm flute-roles-discord__row"
        data-flute-form="discord-sync"
        data-dirty-guard
        method="post"
        action="{{ url('/admin/roles?_action=toggleDiscordSync') }}"
    >
        <input type="hidden" name="_form" value="discord-sync">
        <span class="flute-perm__text">
            <span class="flute-perm__name">{{ __('admin-roles.discord_sync.label') }}</span>
            <span class="flute-perm__desc">{{ __('admin-roles.discord_sync.help') }}</span>
        </span>
        <span class="flute-field flute-field--switch flute-perm__switch">
            <label class="flute-field__switch">
                <input type="hidden" name="discord_link_roles" value="0">
                <input
                    class="flute-field__control flute-field__control--switch"
                    type="checkbox"
                    name="discord_link_roles"
                    value="1"
                    aria-label="{{ __('admin-roles.discord_sync.label') }}"
                    @checked($enabled)
                >
            </label>
        </span>
    </form>

    @if($enabled)
        {!! $panel !!}
    @else
        <p class="flute-roles-discord__hint">{{ __('admin-roles.discord_sync.off_hint') }}</p>
    @endif

    @if(user()->can('admin.socials'))
        <div class="flute-roles-discord__hint">
            <a class="flute-ui-button flute-ui-button--secondary flute-ui-button--small" href="{{ url('/admin/discord') }}">
                <span class="flute-ui-button__label">{{ __('admin-roles.discord.bot_link') }}</span>
            </a>
        </div>
    @endif
</section>
