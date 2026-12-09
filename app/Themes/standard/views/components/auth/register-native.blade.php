<div class="auth-register-native" yoyo:ignore data-wire-surface="auth.register">
    {{-- novalidate: the server checks every field in one pass and paints all errors at once. --}}
    <x-wire.form surface="auth.register" action="register" class="auth-form" novalidate>
        @if(isset($formEvent))
            {!! $formEvent->renderSlot('beforeFields') !!}
        @endif

        {{-- Ids are prefixed: the login form lives in the same document. --}}
        <div class="auth-form__row">
            <x-forms.field>
                <x-forms.label for="register-name">@t('auth.name')</x-forms.label>
                <x-fields.input type="text" name="name" id="register-name" value="{{ $name ?? '' }}" required
                    autocomplete="name" placeholder="&nbsp;" data-field="name" />
            </x-forms.field>

            <x-forms.field>
                <x-forms.label for="register-login">@t('auth.user_login')</x-forms.label>
                <x-fields.input type="text" name="login" id="register-login" value="{{ $login ?? '' }}" required
                    autocomplete="username" placeholder="&nbsp;" data-field="login" />
            </x-forms.field>
        </div>

        <x-forms.field>
            <x-forms.label for="register-email">@t('auth.email')</x-forms.label>
            <x-fields.input type="email" name="email" id="register-email" value="{{ $email ?? '' }}" required
                autocomplete="email" placeholder="&nbsp;" data-field="email" />
        </x-forms.field>

        <x-forms.field>
            <x-forms.label for="register-password">@t('auth.password')</x-forms.label>
            <x-fields.input type="password" name="password" id="register-password" value="{{ $password ?? '' }}" toggle="true"
                required autocomplete="new-password" placeholder="&nbsp;" data-field="password"
                :help="__('auth.password_hint', ['min' => config('auth.validation.password.min_length')])" />
        </x-forms.field>

        <x-forms.field>
            <x-forms.label for="register-password-confirmation">@t('auth.password_confirmation')</x-forms.label>
            <x-fields.input type="password" name="password_confirmation" id="register-password-confirmation"
                value="{{ $password_confirmation ?? '' }}" toggle="true" required autocomplete="new-password" placeholder="&nbsp;" data-field="password_confirmation" />
        </x-forms.field>

        @if(isset($formEvent))
            {!! $formEvent->renderSlot('afterFields') !!}
        @endif

        <div class="auth-form__trap" aria-hidden="true">
            <input type="text" name="flute_hp" value="" tabindex="-1" autocomplete="off" />
        </div>

        @include('flute::components.captcha', ['action' => 'register'])

        @if(isset($formEvent))
            {!! $formEvent->renderSlot('beforeSubmit') !!}
        @endif

        <div>
            <x-button type="accent" class="w-100" withLoading submit>
                @t('def.register')
                <x-icon path="sl.linear.arrow-right" />
            </x-button>
        </div>

        @if(isset($formEvent))
            {!! $formEvent->renderSlot('afterSubmit') !!}
        @endif
    </x-wire.form>
</div>
