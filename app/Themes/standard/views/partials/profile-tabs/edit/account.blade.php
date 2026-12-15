@php($paUser = $user ?? user()->getCurrentUser())
<div class="us-form" id="us-form-account" yoyo:ignore>
    <x-wire.form surface="profile.edit" action="saveAccount" data-us-dirty>
        <section class="us-group" id="account-credentials">
            <header class="us-group__head">
                <h3 class="us-group__title">{{ __('profile.edit.main.basic_information.title') }}</h3>
            </header>

            <div class="us-group__body">
                <div class="us-row">
                    <label class="us-row__label" for="us-login">
                        <span class="us-row__name">{{ __('profile.edit.main.basic_information.fields.login') }}</span>
                        <span class="us-row__hint">{{ __('profile.edit.main.basic_information.fields.login_info') }}</span>
                    </label>
                    <div class="us-row__control">
                        <x-fields.input name="login" id="us-login" value="{{ $paUser->login }}"
                            placeholder="{{ __('profile.edit.main.basic_information.fields.login_placeholder') }}"
                            data-field="login" autocomplete="username" />
                        <span class="field-error" data-field-error="login"></span>
                    </div>
                </div>

                <div class="us-row">
                    <label class="us-row__label" for="us-email">
                        <span class="us-row__name">
                            {{ __('profile.edit.main.basic_information.fields.email') }}
                            @if ($paUser->email && config('auth.registration.confirm_email'))
                                <x-chip :type="$paUser->verified ? 'success' : 'warning'" soft size="sm">
                                    {{ __($paUser->verified ? 'profile.edit.shell.email_verified' : 'profile.edit.shell.email_unverified') }}
                                </x-chip>
                            @endif
                        </span>
                    </label>
                    <div class="us-row__control">
                        <x-fields.input type="email" name="email" id="us-email" value="{{ $paUser->email }}" required
                            placeholder="{{ __('profile.edit.main.basic_information.fields.email_placeholder') }}"
                            data-field="email" autocomplete="email" />
                        <span class="field-error" data-field-error="email"></span>
                        @if ($paUser->email && !$paUser->verified && empty($paUser->pendingEmail) && config('auth.registration.confirm_email'))
                            <x-button type="tertiary" size="small" class="w-auto"
                                hx-post="{{ url('profile/verify-email') }}" hx-swap="none" hx-params="none">
                                {{ __('profile.edit.shell.email_send_confirmation') }}
                            </x-button>
                        @endif
                        @include('flute::partials.profile-tabs.edit.pending-email', ['user' => $paUser])
                    </div>
                </div>

                @if ($paUser->password)
                    {{-- Only asked for when the e-mail changes; user-settings.js reveals the row then. --}}
                    <div class="us-row" data-us-reveal-for="email" hidden>
                        <label class="us-row__label" for="us-account-current-password">
                            <span class="us-row__name">{{ __('profile.edit.main.change_password.fields.current_password') }}</span>
                            <span class="us-row__hint">{{ __('profile.edit.main.basic_information.fields.email_change_password_hint') }}</span>
                        </label>
                        <div class="us-row__control">
                            <x-fields.input type="password" name="current_password" id="us-account-current-password"
                                value="" autocomplete="current-password"
                                placeholder="{{ __('profile.edit.main.change_password.fields.current_password_placeholder') }}"
                                data-field="current_password" />
                            <span class="field-error" data-field-error="current_password"></span>
                        </div>
                    </div>
                @endif
            </div>
        </section>

        @include('flute::partials.profile-tabs.edit.savebar')
    </x-wire.form>

    @if ($paUser->login || $paUser->email)
        <x-wire.form surface="profile.edit" action="savePassword" data-us-dirty>
            <section class="us-group" id="password-settings">
                <header class="us-group__head">
                    <h3 class="us-group__title">{{ __('profile.edit.main.change_password.title') }}</h3>
                    <p class="us-group__desc">{{ __('profile.edit.main.change_password.description') }}</p>
                </header>

                <div class="us-group__body">
                    @if ($paUser->password)
                        <div class="us-row">
                            <label class="us-row__label" for="us-current-password">
                                <span class="us-row__name">{{ __('profile.edit.main.change_password.fields.current_password') }}</span>
                            </label>
                            <div class="us-row__control">
                                <x-fields.input type="password" name="current_password" id="us-current-password"
                                    value="" required autocomplete="current-password"
                                    placeholder="{{ __('profile.edit.main.change_password.fields.current_password_placeholder') }}"
                                    data-field="current_password" />
                                <span class="field-error" data-field-error="current_password"></span>
                            </div>
                        </div>
                    @endif

                    <div class="us-row">
                        <label class="us-row__label" for="us-new-password">
                            <span class="us-row__name">{{ __('profile.edit.main.change_password.fields.new_password') }}</span>
                        </label>
                        <div class="us-row__control">
                            <x-fields.input type="password" name="new_password" id="us-new-password"
                                value="" autocomplete="new-password"
                                placeholder="{{ __('profile.edit.main.change_password.fields.new_password_placeholder') }}"
                                data-field="new_password" />
                            <span class="field-error" data-field-error="new_password"></span>
                        </div>
                    </div>

                    <div class="us-row">
                        <label class="us-row__label" for="us-new-password-confirm">
                            <span class="us-row__name">{{ __('profile.edit.main.change_password.fields.confirm_new_password') }}</span>
                        </label>
                        <div class="us-row__control">
                            <x-fields.input type="password" name="new_password_confirmation" id="us-new-password-confirm"
                                value="" autocomplete="new-password"
                                placeholder="{{ __('profile.edit.main.change_password.fields.confirm_new_password_placeholder') }}"
                                data-field="new_password_confirmation" />
                            <span class="field-error" data-field-error="new_password_confirmation"></span>
                        </div>
                    </div>
                </div>
            </section>

            @include('flute::partials.profile-tabs.edit.savebar', [
                'label' => __('profile.edit.main.change_password.save_changes'),
            ])
        </x-wire.form>
    @endif

    @if (config('auth.two_factor.enabled'))
        <section class="us-group" id="security-settings">
            <header class="us-group__head">
                <h3 class="us-group__title">{{ __('profile.edit.shell.security_title') }}</h3>
            </header>
            <div class="us-group__body">
                @include('flute::partials.profile-tabs.edit.two-factor-native')
            </div>
        </section>
    @endif

    <section class="us-group" id="sessions-settings">
        <header class="us-group__head">
            <h3 class="us-group__title">{{ __('profile.overview.devices_section.title') }}</h3>
            <p class="us-group__desc">{{ __('profile.overview.devices_section.subtitle') }}</p>
        </header>
        <div class="us-group__body profile-overview__card">
            {!! $devices !!}
        </div>
    </section>

    <section class="us-group" id="data-export">
        <header class="us-group__head">
            <h3 class="us-group__title">{{ __('profile.edit.privacy.title') }}</h3>
            <p class="us-group__desc">{{ __('profile.edit.privacy.description') }}</p>
        </header>
        <x-wire.form surface="profile.edit" action="requestDataExport" class="us-group__body">
            <div class="us-row us-row--inline">
                <div class="us-row__label">
                    <span class="us-row__name">{{ __('profile.edit.privacy.export') }}</span>
                    <span class="us-row__hint">{{ __('profile.edit.privacy.export_hint') }}</span>
                </div>
                <x-button type="tertiary" size="small" class="w-auto" withLoading submit>
                    <x-icon path="sl.linear.download-minimalistic" />
                    {{ __('profile.edit.privacy.export_button') }}
                </x-button>
            </div>
        </x-wire.form>
    </section>

    @include('flute::partials.profile-tabs.edit.delete-account-native')
</div>
