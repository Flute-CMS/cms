@php($result ??= null)
<section class="flute-keyrow" id="settings-storage-check" aria-labelledby="storage-check-title">
    <div class="flute-keyrow__body">
        <h3 class="flute-keyrow__title" id="storage-check-title">{{ __('admin-main-settings.storage_check.title') }}</h3>
        <p class="flute-keyrow__meta">{{ __('admin-main-settings.storage_check.hint') }}</p>
        @if($result !== null)
            <p class="flute-keyrow__result {{ $result['ok'] ? 'is-ok' : 'is-bad' }}" role="status">{{ $result['text'] }}</p>
            @if(isset($result['snippet']))
                <pre class="flute-keyrow__code">{{ $result['snippet'] }}</pre>
            @endif
        @endif
    </div>
    <div class="flute-keyrow__actions">
        <button type="button" class="flute-ui-button flute-ui-button--secondary" data-flute-action="checkStorage">
            <span class="flute-ui-button__label">{{ __('admin-main-settings.storage_check.button') }}</span>
        </button>
    </div>
</section>
