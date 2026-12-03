@php /** @var string $title @var string $text @var string $href */ @endphp
<section class="flute-keyrow">
    <div class="flute-keyrow__body">
        <h3 class="flute-keyrow__title">{{ __($title) }}</h3>
        <p class="flute-keyrow__meta">{{ __($text) }}</p>
    </div>
    <div class="flute-keyrow__actions">
        <a class="flute-ui-button flute-ui-button--secondary" href="{{ url($href) }}">
            <span class="flute-ui-button__label">{{ __('admin-main-settings.links.open') }}</span>
        </a>
    </div>
</section>
