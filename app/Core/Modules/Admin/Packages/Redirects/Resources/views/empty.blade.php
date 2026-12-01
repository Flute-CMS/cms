<div class="flute-empty-state">
    <span class="flute-empty-state__icon"><x-icon path="sl.linear.arrow-right-down" /></span>
    <p class="flute-empty-state__title">{{ __('admin-redirects.empty.title') }}</p>
    <p class="flute-empty-state__desc">{{ __('admin-redirects.empty.sub') }}</p>
    <div class="flute-empty-state__actions">
        <button type="button" class="flute-ui-button flute-ui-button--primary" data-flute-action="createRedirect">
            <x-icon path="sl.linear.add-circle" />
            <span>{{ __('admin-redirects.buttons.add') }}</span>
        </button>
        <a class="flute-ui-button flute-ui-button--ghost" href="https://docs.flute-cms.com" target="_blank" rel="noopener noreferrer">
            <x-icon path="sl.linear.book" />
            <span>{{ __('admin-redirects.empty.docs') }}</span>
        </a>
    </div>
</div>
