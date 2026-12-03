{{-- Balance transfer modal body (GET /wallet/transfer). $recipient is set when opened from someone's profile. --}}
<form class="profile-admin-modal" hx-post="{{ url('wallet/transfer') }}" hx-swap="none"
    data-success-reload="400">
    @csrf
    @if ($recipient)
        <div class="profile-admin-modal__info">
            <div class="profile-admin-modal__user">
                {!! $recipient->getAvatar(true, ['class' => 'profile-admin-modal__avatar', 'size' => 48]) !!}
                <div class="profile-admin-modal__user-details">
                    <span class="profile-admin-modal__name">{!! $recipient->getDisplayName() !!}</span>
                    <span class="profile-admin-modal__balance">@t('wallet.transfer.recipient')</span>
                </div>
            </div>
            <input type="hidden" name="recipient" value="{{ $recipient->id }}">
        </div>
    @endif

    <span class="profile-admin-modal__balance">
        @t('profile.admin_actions.current_balance'):
        <strong>{{ number_format((float) user()->getCurrentUser()->balance, 2) }} {{ config('lk.currency_view') }}</strong>
    </span>

    @unless ($recipient)
        <div class="profile-admin-modal__field">
            <label for="wallet-transfer-recipient" class="profile-admin-modal__label">@t('wallet.transfer.recipient')</label>
            <x-fields.input name="recipient" id="wallet-transfer-recipient" autocomplete="off"
                placeholder="{{ __('wallet.transfer.recipient_placeholder') }}" required />
        </div>
    @endunless

    <div class="profile-admin-modal__field">
        <label for="wallet-transfer-amount" class="profile-admin-modal__label">@t('wallet.transfer.amount')</label>
        <x-fields.input type="number" name="amount" id="wallet-transfer-amount" step="0.01" min="0.01" required />
        @if ($feePercent > 0)
            <span class="profile-admin-modal__hint">
                {{ __('wallet.transfer.fee_hint', [':percent' => rtrim(rtrim(number_format($feePercent, 2, '.', ''), '0'), '.')]) }}
            </span>
        @endif
    </div>

    @if ($needsCode)
        <div class="profile-admin-modal__field">
            <label for="wallet-transfer-code" class="profile-admin-modal__label">@t('wallet.transfer.code')</label>
            <x-fields.input name="code" id="wallet-transfer-code" inputmode="numeric" autocomplete="one-time-code"
                maxlength="6" required />
        </div>
    @endif

    <div class="profile-admin-modal__actions">
        <x-button type="outline-primary" data-a11y-dialog-hide>@t('def.cancel')</x-button>
        <x-button type="accent" submit withLoading>
            <x-icon path="sl.linear.plain" />
            @t('wallet.transfer.submit')
        </x-button>
    </div>
</form>
