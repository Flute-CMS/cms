{{-- Documents section: the texts themselves are edited on the Pages screen. --}}
<section class="flute-keyrow">
    <div class="flute-keyrow__body">
        <h3 class="flute-keyrow__title">{{ __('admin-main-settings.links.legal_title') }}</h3>
        <p class="flute-keyrow__meta">{{ __('admin-main-settings.links.legal_text') }}</p>
    </div>
    <div class="flute-keyrow__actions">
        <a class="flute-ui-button flute-ui-button--secondary" href="{{ url('/admin/pages/legal') }}">
            <span class="flute-ui-button__label">{{ __('admin-main-settings.links.legal_button') }}</span>
        </a>
    </div>
</section>
