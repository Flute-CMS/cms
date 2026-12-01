@php
    use Flute\Admin\Packages\Telegram\Support\TelegramState;
    use Flute\Admin\Packages\Telegram\Surfaces\TelegramDisconnectSurface;

    $connected = TelegramState::connected();
    [$tone, $health] = $connected ? TelegramState::health() : ['muted', null];
    $me = $connected ? TelegramState::me() : 'none';
@endphp
<section class="flute-keyrow" data-flute-component="settings-telegram" aria-labelledby="flute-telegram-title">
    <div class="flute-keyrow__body">
        <h3 class="flute-keyrow__title" id="flute-telegram-title">
            {{ __('admin-telegram.row.title') }}
            <span class="flute-keyrow__state {{ $connected ? 'is-on' : '' }}">
                {{ __('admin-telegram.row.' . ($connected ? 'on' : 'off')) }}
            </span>
        </h3>
        <p class="flute-keyrow__meta">
            @if($connected)
                <span>{{ '@' . TelegramState::bot() }}</span>
            @else
                {{ __('admin-telegram.row.off_text') }}
            @endif
        </p>
        @if($connected)
            <p class="flute-keyrow__meta">
                <span><span class="flute-dot flute-dot--{{ $tone }}" aria-hidden="true"></span> {{ __($health) }}</span>
            </p>
            <div class="flute-keyrow__meta">
                <span>{{ __('admin-telegram.row.me', [':state' => __('admin-telegram.me.' . $me)]) }}</span>
                @if($me !== 'linked')
                    @include('admin-telegram::link-me', ['pending' => $me === 'pending', 'variant' => 'ghost flute-ui-button--small'])
                @endif
            </div>
        @endif
    </div>
    <div class="flute-keyrow__actions">
        @if($connected)
            <a class="flute-ui-button flute-ui-button--secondary" href="{{ TelegramState::stepUrl('setup') }}">
                <span class="flute-ui-button__label">{{ __('admin-telegram.row.check') }}</span>
            </a>
            <a class="flute-ui-button flute-ui-button--secondary" href="{{ TelegramState::stepUrl('bot') }}">
                <span class="flute-ui-button__label">{{ __('admin-telegram.row.change') }}</span>
            </a>
            <button type="button" class="flute-ui-button flute-ui-button--ghost"
                data-flute-surface-open="{{ TelegramDisconnectSurface::ID }}" data-surface-params='{{ json_encode(['type' => 'modal']) }}'>
                <span class="flute-ui-button__label">{{ __('admin-telegram.row.disconnect') }}</span>
            </button>
        @else
            <a class="flute-ui-button flute-ui-button--primary" href="{{ url(TelegramState::URL) }}">
                <span class="flute-ui-button__label">{{ __('admin-telegram.row.connect') }}</span>
            </a>
        @endif
    </div>
</section>
