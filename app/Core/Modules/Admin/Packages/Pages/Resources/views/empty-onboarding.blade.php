<div class="flute-empty-state">
    <span class="flute-empty-state__icon"><x-icon path="sl.linear.file-text" /></span>
    <p class="flute-empty-state__title">{{ __('admin-pages.empty.title') }}</p>
    <p class="flute-empty-state__desc">{{ __('admin-pages.empty.sub') }}</p>
    <div class="flute-empty-state__actions">
        <button
            type="button"
            class="flute-ui-button flute-ui-button--primary"
            data-flute-surface-open="pages.form"
            data-surface-params='{"type":"modal"}'
        >
            <x-icon path="sl.linear.add-circle" />
            <span>{{ __('admin-pages.buttons.add_page') }}</span>
        </button>
        <a class="flute-ui-button flute-ui-button--ghost" href="{{ \Flute\Admin\UI\Onboarding\Docs::url('site/pages') }}" target="_blank" rel="noopener noreferrer">
            <x-icon path="sl.linear.book" />
            <span>{{ __('admin-pages.empty.docs') }}</span>
        </a>
    </div>
</div>
