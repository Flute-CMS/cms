<div class="flute-empty-state ak-empty">
    <span class="flute-empty-state__icon"><x-icon path="sl.linear.key" /></span>
    <p class="flute-empty-state__title">{{ __('admin-apikey.empty.title') }}</p>
    <p class="flute-empty-state__desc">{{ __('admin-apikey.empty.sub') }}</p>
    <div class="flute-empty-state__actions">
        <button type="button" class="flute-ui-button flute-ui-button--primary" data-flute-action="openCreateApiKey">
            <x-icon path="sl.linear.add-circle" />
            <span class="flute-ui-button__label">{{ __('admin-apikey.buttons.add') }}</span>
        </button>
        <a class="flute-ui-button flute-ui-button--secondary" href="{{ url('/admin/servers') }}">
            <x-icon path="sl.linear.server" />
            <span class="flute-ui-button__label">{{ __('admin-apikey.empty.servers') }}</span>
        </a>
    </div>
</div>
