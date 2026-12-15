@php
    /** @var string $title */
    /** @var string $text */
    /** @var string $secret */
@endphp
<div class="ak-reveal-slot" data-secret-reveal><div class="ak-reveal" role="status">
    <div class="ak-reveal__head">
        <x-icon path="sl.linear.danger-circle" />
        <span class="ak-reveal__title">{{ $title }}</span>
        <button
            type="button"
            class="ak-reveal__close"
            data-ak-dismiss
            data-ak-confirm="{{ __('admin-apikey.created_alert.close_confirm') }}"
            data-ak-confirm-ok="{{ __('admin-apikey.created_alert.close_ok') }}"
            data-tooltip="{{ __('def.close') }}"
            aria-label="{{ __('def.close') }}"
        >
            <x-icon path="sl.linear.close-circle" />
        </button>
    </div>

    <p class="ak-reveal__text">{{ $text }}</p>

    <div class="ak-reveal__key">
        <code>{{ $secret }}</code>
        <button type="button" class="flute-ui-button flute-ui-button--primary" data-flute-copy="{{ $secret }}">
            <x-icon path="sl.linear.copy" />
            <span class="flute-ui-button__label">{{ __('def.copy') }}</span>
        </button>
    </div>
</div></div>
