@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    $name     = (string) $component->getProp('name', $component->getId());
    $label    = $component->getProp('label');
    $required = (bool) $component->getProp('required', false);
    $help     = $component->getProp('help');
    $value    = (string) $component->getProp('value', $component->getProp('default', ''));
    $presets  = (array) $component->getProp('presets', []);
    $fieldId  = 'field-' . $name;
@endphp
<div class="flute-field flute-field--color" data-field="{{ $name }}">
    @if($label)
        <label class="flute-field__label" for="{{ $fieldId }}">
            {{ __($label) }}
            @if($required)<span class="flute-field__required" aria-hidden="true">*</span>@endif
        </label>
    @endif
    {{-- inline-pickr: .color-inline-swatch + .color-inline-picker share data-input-id. --}}
    <div class="flute-color" data-flute-color>
        <div class="flute-color__row">
            <div class="flute-color__field">
                <button
                    type="button"
                    class="flute-color__swatch color-inline-swatch"
                    data-input-id="{{ $fieldId }}"
                    style="--swatch-color: {{ $value !== '' ? $value : 'transparent' }}"
                    aria-label="{{ __($label ?? 'def.color') }}"
                ></button>
                <input
                    class="flute-field__control flute-color__text"
                    id="{{ $fieldId }}"
                    type="text"
                    name="{{ $name }}"
                    value="{{ $value }}"
                    placeholder="{{ __((string) ($component->getProp('placeholder') ?: 'def.no_color')) }}"
                    spellcheck="false"
                    autocomplete="off"
                    data-flute-color-text
                    @if($required) required @endif
                >
            </div>
            @if($presets !== [])
                <div class="flute-color__presets">
                    @foreach($presets as $preset)
                        <button
                            type="button"
                            class="flute-color__preset"
                            data-flute-color-preset="{{ $preset }}"
                            style="--swatch-color: {{ $preset }}"
                            aria-label="{{ $preset }}"
                        ></button>
                    @endforeach
                </div>
            @endif
        </div>
        <div class="flute-color__pop color-inline-picker is-collapsed" data-input-id="{{ $fieldId }}"></div>
    </div>
    @if($help)
        <small class="flute-field__help">{!! __($help) !!}</small>
    @endif
    <p class="flute-field__error" data-field-error="{{ $name }}" hidden></p>
</div>
