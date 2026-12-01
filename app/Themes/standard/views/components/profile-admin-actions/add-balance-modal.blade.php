<form class="profile-admin-modal" hx-post="{{ url('api/profile/' . $user->id . '/add-balance') }}"
    hx-swap="none" data-success-close="profile-add-balance-modal" data-success-reload="300">
    @csrf
    <input type="hidden" name="nonce" value="{{ bin2hex(random_bytes(12)) }}">
    <div class="profile-admin-modal__info">
        <div class="profile-admin-modal__user">
            {!! $user->getAvatar(true, ['class' => 'profile-admin-modal__avatar', 'size' => 48]) !!}
            <div class="profile-admin-modal__user-details">
                <span class="profile-admin-modal__name">{!! $user->getDisplayName() !!}</span>
                <span class="profile-admin-modal__balance" data-profile-balance>
                    @t('profile.admin_actions.current_balance'): <strong>{{ number_format($user->balance, 2) }}</strong>
                </span>
            </div>
        </div>
    </div>

    <div class="profile-admin-modal__field">
        <label for="add-balance-amount" class="profile-admin-modal__label">
            @t('profile.admin_actions.amount')
        </label>
        <x-fields.input type="number" name="amount" id="add-balance-amount" step="0.01" min="0.01"
            placeholder="{{ __('profile.admin_actions.amount_placeholder') }}" required />
    </div>

    <div class="profile-admin-modal__actions">
        <x-button type="outline-primary" data-a11y-dialog-hide>
            @t('def.cancel')
        </x-button>
        <x-button type="accent" submit withLoading>
            <x-icon path="tb.outline.plus" />
            @t('profile.admin_actions.add_balance')
        </x-button>
    </div>
</form>

