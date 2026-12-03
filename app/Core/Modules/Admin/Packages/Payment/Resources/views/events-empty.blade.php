<div class="flute-empty-state">
    <span class="flute-empty-state__icon"><x-icon path="sl.linear.bell" /></span>
    <p class="flute-empty-state__title">{{ __('admin-payment.events.empty') }}</p>
    <p class="flute-empty-state__desc">{{ __('admin-payment.events.empty_hint') }}</p>
    <div class="flute-empty-state__actions">
        <a class="flute-ui-button flute-ui-button--secondary" href="{{ url('/admin/payment/gateways') }}">
            <x-icon path="sl.linear.card" />
            <span>{{ __('admin-payment.accept.title') }}</span>
        </a>
    </div>
</div>
