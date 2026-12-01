@php
    try {
        $connected = \Flute\Core\Bots\Discord\DiscordApi::settings()['token'] !== '';
    } catch (\Throwable) {
        $connected = false;
    }
@endphp
<section class="flute-keyrow">
    <div class="flute-keyrow__body">
        <h3 class="flute-keyrow__title">
            {{ __('admin-main-settings.links.discord_title') }}
            <span class="flute-keyrow__state {{ $connected ? 'is-on' : '' }}">
                {{ __('admin-main-settings.links.' . ($connected ? 'connected' : 'not_connected')) }}
            </span>
        </h3>
        <p class="flute-keyrow__meta">{{ __('admin-main-settings.links.discord_text') }}</p>
    </div>
    <div class="flute-keyrow__actions">
        <a class="flute-ui-button flute-ui-button--secondary" href="{{ url('/admin/discord') }}">
            <span class="flute-ui-button__label">{{ __('admin-main-settings.links.' . ($connected ? 'open' : 'connect')) }}</span>
        </a>
    </div>
</section>
