@php
    /** @var string $name */
    /** @var string $key */
@endphp
{{-- The plaintext exists only in this response; the card is loud and offers copy up front. --}}
<div class="ak-reveal" role="status">
    <div class="ak-reveal__head">
        <x-icon path="sl.linear.danger-circle" />
        <span class="ak-reveal__title">{{ __('admin-apikey.created_alert.title') }}</span>
        <button
            type="button"
            class="ak-reveal__close"
            data-ak-dismiss
            data-tooltip="{{ __('def.close') }}"
            aria-label="{{ __('def.close') }}"
        >
            <x-icon path="sl.linear.close-circle" />
        </button>
    </div>

    <p class="ak-reveal__text">{{ __('admin-apikey.created_alert.description', ['name' => $name]) }}</p>

    <div class="ak-reveal__key">
        <code>{{ $key }}</code>
        <button type="button" class="flute-ui-button flute-ui-button--primary" data-flute-copy="{{ $key }}">
            <x-icon path="sl.linear.copy" />
            <span class="flute-ui-button__label">{{ __('def.copy') }}</span>
        </button>
    </div>
</div>
