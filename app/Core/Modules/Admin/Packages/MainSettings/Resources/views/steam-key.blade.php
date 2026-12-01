@php
    use Flute\Core\Integrations\ExternalApi;
    use Flute\Core\Integrations\Steam\SteamKeys;

    $result ??= null;
    $configured = (string) config('app.steam_api', '') !== '';
    $budget = $configured ? app(ExternalApi::class)->budget('steam') : ['limit' => 0, 'used' => 0, 'resets_at' => 0];
    $count = static fn(int $n): string => number_format($n, 0, '.', ' ');
    $states = $configured ? app(SteamKeys::class)->states() : [];
    $reserveCount = count((array) config('app.steam_api_keys', []));
@endphp
<section class="flute-keyrow flute-keyrow--stack" id="settings-steam-key" aria-labelledby="steam-keyrow-title">
    <div class="flute-keyrow__main">
        <div class="flute-keyrow__body">
            <h3 class="flute-keyrow__title" id="steam-keyrow-title">
                {{ __('admin-main-settings.steam_key.title') }}
                <span class="flute-keyrow__state {{ $configured ? 'is-on' : '' }}">
                    {{ __('admin-main-settings.steam_key.' . ($configured ? 'set' : 'not_set')) }}
                </span>
            </h3>
            <p class="flute-keyrow__meta">
                @if(!$configured)
                    {{ __('admin-main-settings.steam_key.no_key') }}
                @elseif($budget['limit'] > 0)
                    {{ __('admin-main-settings.steam_key.usage', ['used' => $count($budget['used']), 'limit' => $count($budget['limit'])]) }}@if($budget['used'] > 0){{ __('admin-main-settings.steam_key.restores', ['time' => date('H:i', $budget['resets_at'])]) }}@endif
                @else
                    {{ __('admin-main-settings.steam_key.hint') }}
                @endif
            </p>
            @if($result !== null && $configured)
                <p class="flute-keyrow__result {{ $result['ok'] ? 'is-ok' : 'is-bad' }}" role="status">{{ $result['text'] }}</p>
            @endif
        </div>
        <div class="flute-keyrow__actions">
            @if($configured)
                <button type="button" class="flute-ui-button flute-ui-button--ghost" data-flute-action="checkSteamKey">
                    <span class="flute-ui-button__label">{{ __('admin-main-settings.steam_key.' . (count($states) > 1 ? 'button_all' : 'button')) }}</span>
                </button>
            @endif
            <a class="flute-ui-button flute-ui-button--secondary" href="{{ url('/admin/socials') }}">
                <span class="flute-ui-button__label">{{ __('admin-main-settings.steam_key.' . ($configured ? 'change' : 'enter')) }}</span>
            </a>
        </div>
    </div>

    @if($configured)
        <details class="flute-keyrow__more" @if(count($states) > 1) open @endif>
            <summary>
                {{ count($states) > 1
                    ? __('admin-main-settings.steam_key.reserve_count', ['count' => count($states) - 1])
                    : __('admin-main-settings.steam_key.reserve_title') }}
            </summary>

            @if(count($states) > 1)
                <ul class="flute-keyrow__keys" role="list">
                    @foreach($states as $i => $state)
                        <li class="flute-keyrow__key">
                            <span class="flute-keyrow__mask">{{ $state['hint'] }}</span>
                            <span class="flute-keyrow__role">
                                {{ __('admin-main-settings.steam_key.' . ($i === 0 ? 'role_main' : 'role_reserve')) }}
                            </span>
                            <span class="flute-keyrow__keystate is-{{ $state['state'] }}">
                                @if($state['state'] === 'resting')
                                    {{ __('admin-main-settings.steam_key.state_resting_' . $state['reason'], ['time' => date('H:i', (int) $state['until'])]) }}
                                @else
                                    {{ __('admin-main-settings.steam_key.state_' . $state['state']) }}
                                @endif
                            </span>
                            @if($state['current'])
                                <span class="flute-keyrow__current">{{ __('admin-main-settings.steam_key.in_use') }}</span>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif

            <form class="flute-keyrow__form" data-flute-form="steam-reserve-keys" method="post" novalidate
                action="{{ url('/admin/main-settings') }}?_action=saveSteamKeys">
                <input type="hidden" name="x-csrf-token" value="{{ csrf_token() }}">
                <x-fields.textarea name="steam_api_keys" id="steam-reserve-keys" rows="3"
                    :label="__('admin-main-settings.steam_key.reserve_label')" value=""
                    :placeholder="__('admin-main-settings.steam_key.reserve_placeholder')"
                    spellcheck="false" autocomplete="off" data-ai="false" />
                <p class="flute-field__error" data-field-error="steam_api_keys" hidden></p>
                @if($reserveCount > 0)
                    <p class="flute-keyrow__help">{{ __('admin-main-settings.steam_key.reserve_hidden') }}</p>
                    <x-fields.checkbox name="steam_api_keys__clear" id="steam-reserve-keys-clear"
                        :label="__('def.clear_stored_secret')" />
                @endif
                <p class="flute-keyrow__help">{{ __('admin-main-settings.steam_key.reserve_help') }}</p>
                <div>
                    <button type="submit" class="flute-ui-button flute-ui-button--secondary">
                        <span class="flute-ui-button__label">{{ __('admin-main-settings.steam_key.reserve_save') }}</span>
                    </button>
                </div>
            </form>
        </details>
    @endif
</section>
