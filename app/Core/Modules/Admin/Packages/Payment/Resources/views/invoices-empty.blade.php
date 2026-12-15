@php
    $ready = \Flute\Admin\UI\Home\Setup\SetupChecklist::paymentsReady();
@endphp
<div class="flute-empty-state">
    <span class="flute-empty-state__icon"><x-icon path="sl.linear.bill" /></span>
    <p class="flute-empty-state__title">{{ __($ready ? 'admin-payment.empty.invoices.title' : 'admin-payment.empty.invoices.not_ready_title') }}</p>
    <p class="flute-empty-state__desc">{{ __($ready ? 'admin-payment.empty.invoices.ready_sub' : 'admin-payment.empty.invoices.not_ready_sub') }}</p>
    <div class="flute-empty-state__actions">
        @if($ready)
            <a class="flute-ui-button flute-ui-button--secondary" href="{{ \Flute\Core\Modules\Payments\Gateway\PaymentUrls::topUp() }}" target="_blank" rel="noopener noreferrer">
                <x-icon path="sl.linear.wallet" />
                <span>{{ __('admin-payment.empty.invoices.open_topup') }}</span>
            </a>
        @else
            <a class="flute-ui-button flute-ui-button--primary" href="{{ url('/admin/payment/gateways/add') }}">
                <x-icon path="sl.linear.add-circle" />
                <span>{{ __('admin-payment.buttons.connect') }}</span>
            </a>
        @endif
        <a class="flute-ui-button flute-ui-button--ghost" href="{{ \Flute\Admin\UI\Onboarding\Docs::url('start/payments#invoices') }}" target="_blank" rel="noopener noreferrer">
            <span>{{ __('admin-payment.docs') }}</span>
        </a>
    </div>
</div>
