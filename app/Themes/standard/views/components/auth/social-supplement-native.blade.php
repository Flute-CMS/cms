<div class="auth-social-native" yoyo:ignore data-wire-surface="auth.social-supplement">
    <x-wire.form surface="auth.social-supplement" action="complete" class="auth-form">
        <x-forms.field>
            <x-forms.label for="login">@t('auth.user_login')</x-forms.label>
            <x-fields.input type="text" name="login" id="login" value="{{ $login ?? '' }}" required autofocus placeholder="&nbsp;" data-field="login" />
        </x-forms.field>

        <x-forms.field>
            <x-forms.label for="email">@t('auth.email')</x-forms.label>
            @if (($emailFromSocial ?? false) && ($email ?? ''))
                <x-fields.input type="email" name="email" id="email" value="{{ $email }}" readonly placeholder="&nbsp;" data-field="email" />
            @else
                <x-fields.input type="email" name="email" id="email" value="{{ $email ?? '' }}" placeholder="&nbsp;" data-field="email" />
                <small class="form-text text-muted">@t('auth.supplement.email_hint')</small>
            @endif
        </x-forms.field>

        <x-forms.field>
            <x-forms.label for="password">@t('auth.password')</x-forms.label>
            <x-fields.input type="password" name="password" id="password" value="{{ $password ?? '' }}" toggle="true" placeholder="&nbsp;" data-field="password" />
            <small class="form-text text-muted">@t('auth.supplement.password_hint')</small>
        </x-forms.field>

        <x-forms.field>
            <x-forms.label for="password_confirmation">@t('auth.password_confirmation')</x-forms.label>
            <x-fields.input type="password" name="password_confirmation" id="password_confirmation"
                value="{{ $password_confirmation ?? '' }}" toggle="true" placeholder="&nbsp;" data-field="password_confirmation" />
        </x-forms.field>

        <x-legal-consent :documents="app(\Flute\Core\Legal\Consents::class)->required()" id="supplement-legal-consent" />

        <div>
            <x-button type="accent" class="w-100" withLoading submit>
                @t('auth.supplement.complete_button')
                <x-icon path="sl.linear.arrow-right" />
            </x-button>
        </div>
    </x-wire.form>
</div>
