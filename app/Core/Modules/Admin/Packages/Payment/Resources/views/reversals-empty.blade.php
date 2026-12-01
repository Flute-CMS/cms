<div class="flute-empty-state">
    <span class="flute-empty-state__icon"><x-icon path="sl.linear.undo-left" /></span>
    <p class="flute-empty-state__title">{{ __('admin-payment.chargebacks.empty') }}</p>
    <p class="flute-empty-state__desc">{{ __('admin-payment.chargebacks.empty_hint') }}</p>
    <div class="flute-empty-state__actions">
        <a class="flute-ui-button flute-ui-button--secondary" href="{{ url('/admin/payment/invoices') }}">
            <x-icon path="sl.linear.bill" />
            <span>{{ __('admin-payment.title.invoices') }}</span>
        </a>
        <a class="flute-ui-button flute-ui-button--ghost" href="{{ \Flute\Admin\UI\Onboarding\Docs::url('start/first-steps') }}" target="_blank" rel="noopener noreferrer">
            <span>{{ __('admin-payment.docs') }}</span>
        </a>
    </div>
</div>
