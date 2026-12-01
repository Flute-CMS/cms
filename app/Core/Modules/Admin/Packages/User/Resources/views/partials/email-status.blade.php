@php
    /** @var \Flute\Core\Database\Entities\User $user */
    $hasPending = !empty($user->pendingEmail);
    $canVerify = !$user->verified && !empty($user->email) && !$hasPending;
    $mailReady = \Flute\Core\Services\EmailService::isConfigured();
@endphp
@if($hasPending || $canVerify || config('auth.registration.confirm_email'))
    <div class="flute-email-status">
        @if($hasPending)
            <div class="flute-alert flute-alert--warning">
                <span class="flute-alert__icon"><x-icon path="sl.linear.letter" /></span>
                <div class="flute-alert__body">
                    <p class="flute-alert__text">{{ __('admin-users.fields.email.pending', ['email' => $user->pendingEmail]) }}</p>
                    <div class="flute-email-status__actions">
                        <button
                            type="button"
                            class="flute-ui-button flute-ui-button--secondary flute-ui-button--small"
                            data-flute-action="applyPendingEmail"
                            data-row-id="{{ $user->id }}"
                            title="{{ __('admin-users.buttons.apply_pending_email_hint') }}"
                        >
                            <x-icon path="sl.linear.check-circle" />
                            <span>{{ __('admin-users.buttons.apply_pending_email') }}</span>
                        </button>
                        <button
                            type="button"
                            class="flute-ui-button flute-ui-button--ghost flute-ui-button--small"
                            data-flute-action="cancelPendingEmail"
                            data-row-id="{{ $user->id }}"
                        >
                            <x-icon path="sl.linear.close-circle" />
                            <span>{{ __('admin-users.buttons.cancel_pending_email') }}</span>
                        </button>
                    </div>
                </div>
            </div>
        @elseif(config('auth.registration.confirm_email'))
            <small class="flute-field__help">{{ __('admin-users.fields.email.confirm_enabled') }}</small>
        @endif

        @if($canVerify)
            <div class="flute-email-status__actions">
                <button
                    type="button"
                    class="flute-ui-button flute-ui-button--secondary flute-ui-button--small"
                    data-flute-action="verifyUserEmail"
                    data-row-id="{{ $user->id }}"
                    title="{{ __('admin-users.buttons.verify_email_hint') }}"
                >
                    <x-icon path="sl.linear.verified-check" />
                    <span>{{ __('admin-users.buttons.verify_email') }}</span>
                </button>
                @if($mailReady)
                    <button
                        type="button"
                        class="flute-ui-button flute-ui-button--ghost flute-ui-button--small"
                        data-flute-action="sendVerificationEmail"
                        data-row-id="{{ $user->id }}"
                    >
                        <x-icon path="sl.linear.letter" />
                        <span>{{ __('admin-users.buttons.send_verification') }}</span>
                    </button>
                @endif
            </div>
            @unless($mailReady)
                <small class="flute-field__help">
                    {{ __('admin-users.fields.email.mail_off') }}
                    @if(user()->can('admin.system'))
                        <a href="{{ \Flute\Admin\Packages\MainSettings\Support\SettingsPlacement::urlOf('mailing') }}~smtp">{{ __('admin-users.fields.email.mail_setup') }}</a>
                    @endif
                </small>
            @endunless
        @endif
    </div>
@endif
