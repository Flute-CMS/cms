<div class="flute-empty-state">
    <span class="flute-empty-state__icon"><x-icon path="sl.linear.ticket" /></span>
    <p class="flute-empty-state__title">{{ __('admin-payment.empty.promo_codes.title') }}</p>
    <p class="flute-empty-state__desc">{{ __('admin-payment.empty.promo_codes.sub') }}</p>
    <div class="flute-empty-state__actions">
        <button type="button" class="flute-ui-button flute-ui-button--primary" data-flute-surface-open="{{ \Flute\Admin\Packages\Payment\Surfaces\PromoCreateSurface::ID }}" data-surface-params='{"type":"modal","width":"md"}'>
            <x-icon path="sl.linear.add-circle" />
            <span>{{ __('admin-payment.buttons.add_promo') }}</span>
        </button>
        <a class="flute-ui-button flute-ui-button--ghost" href="{{ \Flute\Admin\UI\Onboarding\Docs::url('start/payments#promo-codes') }}" target="_blank" rel="noopener noreferrer">
            <span>{{ __('admin-payment.docs') }}</span>
        </a>
    </div>
</div>
