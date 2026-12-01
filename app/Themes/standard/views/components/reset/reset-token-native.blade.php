<div class="auth-reset-token-native" yoyo:ignore data-wire-fragment="reset-token-card" data-wire-surface="auth.password-reset-token">
    <x-wire.form surface="auth.password-reset-token" action="reset" class="auth-form">
        <input type="hidden" name="token" value="{{ $token }}">

        <x-forms.field>
            <x-forms.label for="password">@t('auth.password')</x-forms.label>
            <x-fields.input type="password" name="password" id="password" data-field="password"
                value="{{ $password ?? '' }}" toggle="true" required
                placeholder="&nbsp;" />
        </x-forms.field>

        <x-forms.field>
            <x-forms.label for="password_confirmation">@t('auth.password_confirmation')</x-forms.label>
            <x-fields.input type="password" name="password_confirmation" id="password_confirmation"
                data-field="password_confirmation" value="{{ $password_confirmation ?? '' }}" toggle="true" required
                placeholder="&nbsp;" />
        </x-forms.field>

        <x-button type="accent" :submit="true" class="w-100" withLoading>
            @t('auth.reset.reset_password')
        </x-button>
    </x-wire.form>
</div>
