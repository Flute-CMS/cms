@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    $name     = (string) $component->getProp('name', $component->getId());
    $label    = $component->getProp('label');
    $required = (bool) $component->getProp('required', false);
    $help     = $component->getProp('help');
    $value    = (string) $component->getProp('value', $component->getProp('default', ''));
    $accept   = (string) $component->getProp('accept', 'image/*');
    $aspect   = (string) $component->getProp('aspect', '');
    $fieldId  = 'field-' . $name;
@endphp
<div class="flute-field flute-field--media" data-field="{{ $name }}">
    @if($label)
        <label class="flute-field__label" for="{{ $fieldId }}">
            {{ __($label) }}
            @if($required)<span class="flute-field__required" aria-hidden="true">*</span>@endif
        </label>
    @endif
    <div
        @class(['flute-media', 'flute-media--filled' => $value !== ''])
        data-flute-media
        data-media-accept="{{ $accept }}"
        @if($aspect !== '') data-media-aspect="{{ $aspect }}" @endif
        data-media-title="{{ __('admin.fieldkit.choose_media') }}"
        data-i18n-none="{{ __('admin.fieldkit.not_selected') }}"
        data-i18n-choose="{{ __('admin.fieldkit.choose_media') }}"
        data-i18n-replace="{{ __('admin.fieldkit.replace') }}"
    >
        <input type="hidden" name="{{ $name }}" value="{{ $value }}" data-flute-media-value @if($required) required data-msg-required="{{ __('admin.fieldkit.media_required') }}" @endif>
        <div class="flute-media__preview" data-flute-media-preview data-empty-icon>
            @if($value !== '')
                <img src="{{ url($value) }}" alt="">
            @else
                <x-icon path="sl.linear.gallery-wide" />
            @endif
        </div>
        <div class="flute-media__meta">
            <span class="flute-media__name" data-flute-media-name>{{ $value !== '' ? basename($value) : __('admin.fieldkit.not_selected') }}</span>
            <div class="flute-media__row">
                <button type="button" class="flute-media__pick" id="{{ $fieldId }}" data-flute-media-open>
                    <x-icon path="sl.linear.gallery-wide" />
                    <span data-flute-media-pick-label>{{ $value !== '' ? __('admin.fieldkit.replace') : __('admin.fieldkit.choose_media') }}</span>
                </button>
                <button type="button" class="flute-media__clear" data-flute-media-clear @if($value === '') hidden @endif>{{ __('def.clear') }}</button>
            </div>
        </div>
    </div>
    @if($help)
        <small class="flute-field__help">{!! __($help) !!}</small>
    @endif
    <p class="flute-field__error" data-field-error="{{ $name }}" hidden></p>
</div>
