<section class="us-group us-danger" id="delete-account">
    <header class="us-group__head">
        <h3 class="us-group__title">{{ __('profile.edit.shell.danger_zone') }}</h3>
        <p class="us-group__desc">{{ __('profile.edit.shell.danger_zone_desc') }}</p>
    </header>

    <x-wire.form surface="profile.edit" action="deleteAccount" class="us-danger__box"
        confirm="{{ __('profile.edit.main.delete_account.confirm_message') }}"
        data-wire-confirm-text="{{ __('profile.edit.main.delete_account.description') }}">
        <div class="us-row">
            <label class="us-row__label" for="us-delete-confirmation">
                <span class="us-row__name">{{ __('profile.edit.main.delete_account.title') }}</span>
                <span class="us-row__hint">{{ __('profile.edit.main.delete_account.description') }}</span>
            </label>
        </div>
        @if (!empty($user->password))
            <div class="us-row">
                <div class="us-row__control us-row__control--grow">
                    <x-fields.input type="password" name="current_password" id="us-delete-password" value=""
                        placeholder="{{ __('profile.edit.main.change_password.fields.current_password_placeholder') }}"
                        aria-label="{{ __('profile.edit.main.change_password.fields.current_password') }}"
                        data-field="current_password" autocomplete="current-password" required />
                    <span class="field-error" data-field-error="current_password"></span>
                </div>
            </div>
        @endif
        <div class="us-row us-row--inline">
            <div class="us-row__control us-row__control--grow">
                <x-fields.input type="text" name="delete_confirmation" id="us-delete-confirmation"
                    value="{{ $delete_confirmation ?? '' }}"
                    placeholder="{{ __(empty($user->login) ? 'profile.edit.main.delete_account.fields.confirmation_placeholder_name' : 'profile.edit.main.delete_account.fields.confirmation_placeholder') }}"
                    aria-label="{{ __('profile.edit.main.delete_account.fields.confirmation') }}"
                    data-field="delete_confirmation" autocomplete="off" required />
                <span class="field-error" data-field-error="delete_confirmation"></span>
            </div>
            <x-button type="danger-soft" size="small" class="w-auto" withLoading submit>
                {{ __('profile.edit.main.delete_account.delete_button') }}
            </x-button>
        </div>
    </x-wire.form>
</section>
