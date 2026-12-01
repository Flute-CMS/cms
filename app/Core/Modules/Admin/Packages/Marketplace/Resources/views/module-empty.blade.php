<div class="flute-empty-state mp-empty">
    <span class="flute-empty-state__icon"><x-icon path="sl.linear.box" /></span>
    <p class="flute-empty-state__title">{{ __('admin-marketplace.labels.no_modules_found') }}</p>
    <p class="flute-empty-state__desc">{{ __('admin-marketplace.empty.hint') }}</p>
    <div class="flute-empty-state__actions">
        <a class="flute-ui-button flute-ui-button--secondary" href="{{ url('/admin/marketplace') }}">
            <x-icon path="sl.linear.broom" />
            <span class="flute-ui-button__label">{{ __('admin-marketplace.labels.clear_filters') }}</span>
        </a>
        <button type="button" class="flute-ui-button flute-ui-button--primary" data-flute-action="refreshCatalog">
            <x-icon path="sl.linear.refresh" />
            <span class="flute-ui-button__label">{{ __('admin-marketplace.labels.refresh') }}</span>
        </button>
    </div>
</div>
