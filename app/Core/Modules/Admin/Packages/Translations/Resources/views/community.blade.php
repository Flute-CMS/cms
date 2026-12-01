@php
    /** @var bool $on */
    /** @var int|null $last */
@endphp
<div class="flute-i18n-community">
    <label class="flute-field flute-field--switch">
        <span class="flute-field__label">{{ __('admin-translations.community.toggle') }}</span>
        <span class="flute-field__switch">
            <input type="checkbox" class="flute-field__control flute-field__control--switch" role="switch"
                @if($on) checked @endif
                data-flute-action="toggleCommunitySync" data-row-id="community"
                aria-label="{{ __('admin-translations.community.toggle') }}">
        </span>
    </label>
    <button type="button" class="flute-ui-button flute-ui-button--secondary" data-flute-action="syncCommunityNow">
        <span class="flute-ui-button__label">{{ __('admin-translations.community.sync_now') }}</span>
    </button>
    @if($last !== null)
        <span class="flute-i18n-community__last">{{ __('admin-translations.community.last', [':time' => date('d.m.Y H:i', $last)]) }}</span>
    @endif
</div>
