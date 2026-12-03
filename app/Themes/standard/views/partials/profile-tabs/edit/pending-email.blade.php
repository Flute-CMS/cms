<div data-wire-fragment="profile-pending-email" data-wire-surface="profile.edit">
    @if (!empty($user->pendingEmail))
        <div class="us-pending-email">
            <span class="us-row__hint">
                {{ __('profile.edit.main.basic_information.pending_email_notice', ['email' => $user->pendingEmail]) }}
            </span>
            <x-button type="tertiary" size="small" class="w-auto" yoyo:ignore
                data-wire-surface="profile.edit" data-wire-action="cancelPendingEmail">
                {{ __('profile.edit.main.basic_information.cancel_change') }}
            </x-button>
        </div>
    @endif
</div>
