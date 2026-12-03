@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    $name     = (string) $component->getProp('name', $component->getId());
    $label    = $component->getProp('label');
    $required = (bool) $component->getProp('required', false);
    $help     = $component->getProp('help');
    $value    = (string) $component->getProp('value', $component->getProp('default', ''));
    $options  = (array) $component->getProp('options', []);
    $hints    = (array) $component->getProp('hints', []);
    $stacked  = array_filter($options, 'is_array') !== [] || $hints !== [];
    $previews = (array) $component->getProp('previews', []);
@endphp
<div class="flute-field flute-field--radio" data-field="{{ $name }}">
    @if($label)
        <span class="flute-field__label">{{ __($label) }}@if($required)<span class="flute-field__required">*</span>@endif</span>
    @endif
    <div @class(['flute-field__radio-group', 'flute-field__radio-group--stack' => $stacked]) role="radiogroup">
        @foreach($options as $optValue => $optLabel)
            @php
                $rid = 'field-' . $name . '-' . $loop->index;
                [$optText, $optDesc] = is_array($optLabel) ? [$optLabel[0], $optLabel[1] ?? ''] : [$optLabel, (string) ($hints[$optValue] ?? '')];
            @endphp
            <label class="flute-field__radio" for="{{ $rid }}">
                <input
                    class="flute-field__control flute-field__control--radio"
                    id="{{ $rid }}"
                    type="radio"
                    name="{{ $name }}"
                    value="{{ $optValue }}"
                    @if((string) $optValue === $value) checked @endif
                    @if($required) required @endif
                >
                <span>{{ __($optText) }}@if($optDesc !== '')<small>{{ __($optDesc) }}</small>@endif
                    @isset($previews[$optValue])
                        <span class="flute-field__radio-preview" aria-hidden="true">
                            @forelse ((array) ($previews[$optValue]['srcs'] ?? []) as $src)
                                <img src="{{ $src }}" alt="" width="24" height="24" loading="lazy" decoding="async">
                            @empty
                                {{ $previews[$optValue]['text'] ?? '' }}
                            @endforelse
                        </span>
                    @endisset
                </span>
            </label>
        @endforeach
    </div>
    @if($help)
        <small class="flute-field__help">{!! __($help) !!}</small>
    @endif
    <p class="flute-field__error" data-field-error="{{ $name }}" hidden></p>
</div>
