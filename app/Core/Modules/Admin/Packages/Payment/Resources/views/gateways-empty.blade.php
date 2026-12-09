<div class="flute-empty-state">
    <span class="flute-empty-state__icon"><x-icon path="sl.linear.card" /></span>
    <p class="flute-empty-state__title">{{ __('admin-payment.empty.gateways.title') }}</p>
    <p class="flute-empty-state__desc">{{ __('admin-payment.empty.gateways.sub') }}</p>
    <div class="flute-empty-state__actions">
        <a class="flute-ui-button flute-ui-button--primary" href="{{ url('/admin/payment/gateways/add') }}">
            <x-icon path="sl.linear.add-circle" />
            <span>{{ __('admin-payment.buttons.connect') }}</span>
        </a>
        <a class="flute-ui-button flute-ui-button--ghost" href="{{ \Flute\Admin\UI\Onboarding\Docs::url('start/payments#gateway') }}" target="_blank" rel="noopener noreferrer">
            <span>{{ __('admin-payment.docs') }}</span>
        </a>
    </div>
</div>
