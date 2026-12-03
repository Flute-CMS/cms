<div class="auth-reset-native" yoyo:ignore data-wire-fragment="reset-card" data-wire-surface="auth.password-reset">
    @if (!($success ?? false))
        <x-wire.form surface="auth.password-reset" action="reset" class="auth-form">
            <x-forms.field>
                <x-forms.label for="loginOrEmail">@t('auth.login_or_email')</x-forms.label>
                <x-fields.input name="loginOrEmail" id="loginOrEmail" data-field="loginOrEmail"
                    value="{{ $loginOrEmail ?? '' }}" required autofocus
                    placeholder="&nbsp;" />
            </x-forms.field>

            <div class="auth-form__trap" aria-hidden="true">
                <input type="text" name="flute_hp" value="" tabindex="-1" autocomplete="off" />
            </div>

            @include('flute::components.captcha', ['action' => 'password_reset'])

            <x-button type="accent" :submit="true" class="w-100" withLoading>
                @t('auth.reset.send_link')
            </x-button>
        </x-wire.form>
    @else
        <x-alert type="success" :withClose="false" class="auth-reset__success mb-0">
            {{ __('auth.reset.success_reset') }}
        </x-alert>
    @endif
</div>
