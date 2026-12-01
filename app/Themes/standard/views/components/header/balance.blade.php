{{-- Navbar wallet chip for signed-in users: balance at a glance, "+" opens top-up. --}}
@if (payments()->isTopUpAvailable())
    @php($u = user()->getCurrentUser())
    <li class="navbar__wallet" hx-boost="false">
        <x-topup class="navbar__wallet-chip" :data-tooltip="__('def.top_up')" :aria-label="__('def.top_up') . ': ' . __('def.balance') . ' ' . number_format((float) $u->balance, 2) . ' ' . config('lk.currency_view')">
            @include('flute::layouts.partials.balance-amount')
            <span class="navbar__wallet-plus" aria-hidden="true"><x-icon path="tb.outline.plus" /></span>
        </x-topup>
    </li>
@endif
