<div class="flute-empty-state">
    <span class="flute-empty-state__icon"><x-icon path="sl.linear.banknote" /></span>
    <p class="flute-empty-state__title">{{ __('admin-currency.empty.title') }}</p>
    <p class="flute-empty-state__desc">{{ __('admin-currency.empty.sub', [':unit' => config('lk.currency_view')]) }}</p>
    <div class="flute-empty-state__actions">
        <button type="button" class="flute-ui-button flute-ui-button--primary" data-flute-action="createCurrency">
            <x-icon path="sl.linear.add-circle" />
            <span>{{ __('admin-currency.buttons.add') }}</span>
        </button>
        <a class="flute-ui-button flute-ui-button--ghost" href="{{ \Flute\Admin\UI\Onboarding\Docs::url('start/payments#currencies') }}" target="_blank" rel="noopener noreferrer">
            <span>{{ __('admin-payment.docs') }}</span>
        </a>
    </div>
</div>
