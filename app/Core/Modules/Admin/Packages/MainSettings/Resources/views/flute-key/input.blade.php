@php
    /** @var bool $pending a key is saved but was never bound — an empty field re-sends it */
    /** @var string $domain */
@endphp
<div class="flute-key__field" data-field="flute_key">
    <label class="flute-key__label" for="field-flute_key">{{ __('admin-main-settings.flute_key.field') }}</label>
    <div class="flute-key__control">
        <input
            class="flute-key__input"
            id="field-flute_key"
            name="flute_key"
            type="text"
            inputmode="text"
            autocomplete="off"
            autocapitalize="off"
            spellcheck="false"
            placeholder="{{ __('admin-main-settings.flute_key.' . ($pending ? 'placeholder_saved' : 'placeholder')) }}"
            aria-describedby="flute-key-hint"
            data-flute-key-input
            @unless($pending) required @endunless
        >
        <button type="button" class="flute-key__paste" data-flute-key-paste>
            <x-icon path="sl.linear.clipboard" />
            <span>{{ __('admin-main-settings.flute_key.paste') }}</span>
        </button>
    </div>
    <p class="flute-key__checking" role="status">{{ __('admin-main-settings.flute_key.checking') }}</p>
    <p class="flute-field__error" data-field-error="flute_key" hidden></p>
    <p class="flute-key__hint" id="flute-key-hint">
        {{ __('admin-main-settings.flute_key.hint') }}
        <a class="flute-key__link" href="https://flute-cms.com" target="_blank" rel="noopener noreferrer">{{ __('admin-main-settings.flute_key.get_key') }}<x-icon path="sl.linear.square-arrow-right-up" /></a>
        <span class="flute-key__domain">{!! __('admin-main-settings.flute_key.domain_hint', ['domain' => e($domain)]) !!}</span>
        <a class="flute-key__link" href="{{ url('/admin/platform/connect') }}" hx-boost="false">{{ __('admin-main-settings.flute_key.by_account') }}</a>
    </p>
</div>
