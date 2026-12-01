<div class="flute-empty-state">
    <p class="flute-empty-state__title">{{ __('admin-announcements.empty.title') }}</p>
    <p class="flute-empty-state__desc">{{ __('admin-announcements.empty.sub') }}</p>
    @if ($canWrite ?? false)
        <div class="flute-empty-state__actions">
            <a class="flute-ui-button flute-ui-button--primary" href="{{ url('/admin/announcements/new') }}">
                <span>{{ __('admin-announcements.buttons.add') }}</span>
            </a>
        </div>
    @endif
</div>
