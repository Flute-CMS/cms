@if (\Flute\Core\Modules\Notifications\Services\TelegramNotifier::isConfigured())
    @php
        $tgChat = \Flute\Core\Modules\Notifications\Telegram\TelegramLinks::chatFor($user);
        $tgState = \Flute\Core\Modules\Notifications\Services\TelegramNotifier::chatIdFor($user) !== null
            ? 'linked'
            : (app(\Flute\Core\Modules\Notifications\Telegram\TelegramLinks::class)->pending($user->id) ? 'pending' : 'none');
        $tgBot = (string) config('app.telegram_bot_username', '');
    @endphp
    <section class="us-group us-connections">
        <header class="us-group__head">
            <h3 class="us-group__title">{{ __('profile.edit.social.bot_title') }}</h3>
            <p class="us-group__desc">{{ __('profile.edit.social.bot_description', ['bot' => $tgBot !== '' ? '@' . $tgBot : 'Telegram']) }}</p>
        </header>

        <ul class="us-conn-list" role="list">
            <li @class(['us-conn', 'is-linked' => $tgState === 'linked'])>
                <span class="us-conn__mark" aria-hidden="true"><x-icon path="si.brands.telegram" /></span>
                <div class="us-conn__body">
                    <span class="us-conn__name">Telegram</span>
                    <span class="us-conn__meta">{{ __('profile.telegram.profile.' . $tgState, [':account' => $tgChat?->username ? ' @' . $tgChat->username : '']) }}</span>
                </div>
                <div class="us-conn__action">
                    @if ($tgState !== 'linked')
                        <form method="post" action="{{ url('/telegram/link') }}" target="_blank" data-reload-on-return>
                            @csrf
                            <x-button type="tertiary" size="small" class="w-auto" submit>{{ __('profile.telegram.profile.connect') }}</x-button>
                        </form>
                    @elseif ($tgChat !== null)
                        <form method="post" action="{{ url('/telegram/unlink') }}">
                            @csrf
                            <x-button type="ghost" size="small" class="w-auto us-conn__unlink" submit>{{ __('profile.telegram.profile.disconnect') }}</x-button>
                        </form>
                    @endif
                </div>
            </li>
        </ul>
    </section>
@endif
