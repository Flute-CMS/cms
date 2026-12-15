{{-- 2FA vs credentials is server/session-only; data-wire-fragment for flute:component.reload. --}}
<div class="auth-login-native" yoyo:ignore data-wire-fragment="form" data-wire-surface="auth.login">
    @if ($showTwoFactor ?? false)
        <x-wire.form surface="auth.login" action="verifyTwoFactor" class="two-factor-verify" data-auth-step="two-factor">
            <x-icon path="sl.linear.shield-check" class="two-factor-verify__icon" />
            <h4 class="two-factor-verify__title">{{ __('auth.two_factor.enter_code') }}</h4>
            <p class="two-factor-verify__subtitle">{{ __('auth.two_factor.enter_code_description') }}</p>

            <x-forms.field class="two-factor-verify__input">
                <x-fields.otp-input name="twoFactorCode" id="twoFactorCode"
                    value="" placeholder="{{ __('auth.two_factor.verify_code_placeholder') }}"
                    maxlength="20" autocomplete="one-time-code" inputmode="numeric" pattern="[0-9]*"
                    data-field="twoFactorCode" />
            </x-forms.field>

            {{-- The app's code fits the six digit slots; a recovery code (A1B2C3D4-E5F6A7B8) does not. --}}
            <details class="two-factor-verify__recovery">
                <summary>{{ __('auth.two_factor.use_recovery_code') }}</summary>
                <x-fields.input name="recoveryCode" id="recoveryCode" value="" autocomplete="off"
                    placeholder="XXXXXXXX-XXXXXXXX" data-field="recoveryCode" />
            </details>

            <div class="two-factor-verify__actions">
                <x-button type="outline-primary"
                    data-wire-surface="auth.login" data-wire-action="cancelTwoFactor">
                    {{ __('def.back') }}
                </x-button>
                <x-button type="accent" withLoading submit>
                    {{ __('def.continue') }}
                    <x-icon path="sl.linear.arrow-right" />
                </x-button>
            </div>
        </x-wire.form>
    @else
        {{-- Inside the fragment: a parked step (2FA, consent) replaces the social buttons too. --}}
        @if (!empty(social()->getAll()))
            @include('flute::partials.social-login', ['variant' => count(social()->getAll()) > 3 ? 'icons' : 'stack'])
            <div class="auth-divider">@t('def.or')</div>
        @endif

        {{-- novalidate: empty fields get the server's message under the field, in the site's language. --}}
        <x-wire.form surface="auth.login" action="login" class="auth-form" data-auth-step="credentials" novalidate>
            @if(isset($formEvent))
                {!! $formEvent->renderSlot('beforeFields') !!}
            @endif

            <x-forms.field>
                <x-forms.label for="loginOrEmail">@t('auth.login_or_email')</x-forms.label>
                <x-fields.input autofocus name="loginOrEmail" id="loginOrEmail" value="{{ $loginOrEmail ?? '' }}" required autocomplete="username" placeholder="&nbsp;" data-field="loginOrEmail" />
            </x-forms.field>

            <x-forms.field>
                <x-forms.label for="password">
                    @t('auth.password')
                </x-forms.label>
                <x-fields.input type="password" name="password" id="password" value="{{ $password ?? '' }}" toggle="true"
                    required autocomplete="current-password" placeholder="&nbsp;" data-field="password" />
            </x-forms.field>

            @if(isset($formEvent))
                {!! $formEvent->renderSlot('afterFields') !!}
            @endif

            <div class="auth-form__meta">
                <x-fields.checkbox name="rememberMe" id="rememberMe" checked="{{ $rememberMe ?? '' }}"
                    label="{{ __('auth.remember_me') }}" />

                @if (config('auth.reset_password'))
                    <x-link class="auth__password-forgot" href="{{ url('/forgot-password') }}">@t('auth.forgot_password')</x-link>
                @else
                    <x-popover :id="'auth-forgot-' . uniqid()" variant="ghost" placement="top" class="auth__password-forgot"
                        :trigger="__('auth.forgot_password')">
                        <p class="auth__password-forgot-text">{{ __('auth.forgot_password_contact') }}</p>
                        @php($contacts = footer()->socials()->all())
                        @if (!empty($contacts))
                            <div class="auth__password-forgot-links">
                                @foreach ($contacts as $social)
                                    <a href="{{ \Flute\Core\Support\UrlSupport::external((string) $social->url) ?? url((string) $social->url) }}"
                                        target="_blank" rel="noopener noreferrer">
                                        <x-icon path="{{ $social->icon }}" aria-hidden="true" />
                                        {{ transValue($social->name) }}
                                    </a>
                                @endforeach
                            </div>
                        @endif
                    </x-popover>
                @endif
            </div>

            @include('flute::components.captcha', ['action' => 'login'])

            @if(isset($formEvent))
                {!! $formEvent->renderSlot('beforeSubmit') !!}
            @endif

            <x-button type="accent" class="w-100" withLoading submit>
                @t('def.login')
                <x-icon path="sl.linear.arrow-right" />
            </x-button>

            @if(isset($formEvent))
                {!! $formEvent->renderSlot('afterSubmit') !!}
            @endif
        </x-wire.form>
    @endif
</div>
