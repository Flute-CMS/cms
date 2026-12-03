@if (payments()->isTopUpAvailable() && app(\Flute\Core\Modules\Payments\Recipients\PaymentRecipients::class)->guestEnabled())
    <li class="navbar__guest-topup" hx-boost="false">
        <x-topup class="lk-guest-topup" :aria-label="__('def.top_up')">
            <x-icon path="sl.linear.wallet" aria-hidden="true" />
            <span class="lk-guest-topup__label">{{ __('def.top_up') }}</span>
        </x-topup>
    </li>
@endif
