        @if (config('app.auth_enabled', true))
            <div class="navbar__separator"></div>

            @if (!config('auth.only_social', false) || (config('auth.only_social') && social()->isEmpty()))
                @if (config('auth.only_modal'))
                    <li>
                        <button type="button" class="link navbar__actions-login" data-modal-open="auth-modal">
                            @t('def.login')
                        </button>
                    </li>
                    @if (!config('app.maintenance_mode'))
                        <li>
                            <x-button data-modal-open="auth-modal" data-auth-tab="register" size="tiny">
                                @t('def.register')
                            </x-button>
                        </li>
                    @endif
                @else
                    <li>
                        <x-link class="navbar__actions-login" href="{{ url('login') }}">
                            @t('def.login')
                        </x-link>
                    </li>
                    @if (!config('app.maintenance_mode'))
                        <li>
                            <x-button href="{{ url('register') }}" size="tiny">
                                @t('def.register')
                            </x-button>
                        </li>
                    @endif
                @endif
            @endif

            @if (config('auth.only_social', false) && sizeof(social()->getAll()) === 1)
                @php
                    $item = social()->toDisplay();
                    $key = key($item);
                    $icon = $item[$key];
                @endphp

                <li>
                    <x-button href="{{ url('social/' . $key) }}" size="tiny" hx-boost="false">
                        @t('auth.social.auth_via', [':social' => $key])
                    </x-button>
                </li>
            @elseif(config('auth.only_social', false) && sizeof(social()->getAll()) > 1)
                <li>
                    @if (config('auth.only_modal'))
                        <x-button class="navbar__actions-login" size="tiny"
                            data-modal-open="auth-modal">
                            @t('def.login')
                        </x-button>
                    @else
                        <x-button href="{{ url('login') }}" size="tiny">
                            @t('def.login')
                        </x-button>
                    @endif
                </li>
            @endif
        @endif
