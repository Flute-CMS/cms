{{-- Notifications section: the texts of notifications live on their own screen. --}}
<section class="flute-keyrow">
    <div class="flute-keyrow__body">
        <h3 class="flute-keyrow__title">{{ __('admin-main-settings.links.templates_title') }}</h3>
        <p class="flute-keyrow__meta">{{ __('admin-main-settings.links.templates_text') }}</p>
    </div>
    <div class="flute-keyrow__actions">
        <a class="flute-ui-button flute-ui-button--secondary" href="{{ url('/admin/notification-templates') }}">
            <span class="flute-ui-button__label">{{ __('admin-main-settings.links.open') }}</span>
        </a>
    </div>
</section>
