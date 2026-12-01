@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    $name     = (string) $component->getProp('name', $component->getId());
    $label    = $component->getProp('label');
    $required = (bool) $component->getProp('required', false);
    $help     = $component->getProp('help');
    $value    = (string) $component->getProp('value', $component->getProp('default', ''));
    // `pack` or `pack.style`: the style half preselects a style chip in the picker.
    [$package, $style] = array_pad(explode('.', (string) $component->getProp('package', 'sl.linear'), 2), 2, '');
    $fieldId  = 'field-' . $name;
    // Human name for the key ("sl.linear.home-2" → "Home 2"; Phosphor repeats its style: "-bold").
    $_parts   = explode('.', $value);
    $_base    = (string) end($_parts);
    if (count($_parts) > 2 && $_parts[0] === 'ph' && str_ends_with($_base, '-' . $_parts[1])) {
        $_base = substr($_base, 0, -strlen('-' . $_parts[1]));
    }
    $human    = ucfirst(str_replace('-', ' ', $_base));
@endphp
<div class="flute-field flute-field--icon" data-field="{{ $name }}">
    @if($label)
        <label class="flute-field__label" for="{{ $fieldId }}">
            {{ __($label) }}
            @if($required)<span class="flute-field__required" aria-hidden="true">*</span>@endif
        </label>
    @endif
    <div
        @class(['flute-iconpick', 'is-filled' => $value !== ''])
        data-flute-icon
        data-icon-package="{{ $package }}"
        @if($style !== '') data-icon-style="{{ $style }}" @endif
        data-icon-title="{{ __('admin.fieldkit.choose_icon') }}"
    >
        <template data-flute-icon-empty><x-icon path="sl.linear.gallery-minimalistic" /></template>
        <input type="hidden" name="{{ $name }}" value="{{ $value }}" data-flute-icon-value @if($required) required @endif>
        <button type="button" class="flute-iconpick__btn" id="{{ $fieldId }}" data-flute-icon-open>
            <span class="flute-iconpick__preview" data-flute-icon-preview>
                @if($value !== '')
                    <x-icon :path="$value" />
                @else
                    <x-icon path="sl.linear.gallery-minimalistic" />
                @endif
            </span>
            <span class="flute-iconpick__name" data-flute-icon-name @if($value !== '') title="{{ $value }}" @endif>{{ $value !== '' ? $human : __('admin.fieldkit.choose_icon') }}</span>
        </button>
        <button type="button" class="flute-iconpick__clear" data-flute-icon-clear @if($value === '') hidden @endif aria-label="{{ __('def.delete') }}">✕</button>
    </div>
    @if($help)
        <small class="flute-field__help">{!! __($help) !!}</small>
    @endif
    <p class="flute-field__error" data-field-error="{{ $name }}" hidden></p>
</div>
