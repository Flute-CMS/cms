@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    $name        = (string) $component->getProp('name', $component->getId());
    $label       = $component->getProp('label');
    $type        = $component->getProp('type', 'text');
    $required    = (bool) $component->getProp('required', false);
    $help        = $component->getProp('help');
    $placeholder = $component->getProp('placeholder');
    $value       = $component->getProp('value', $component->getProp('default'));
    $variables   = (array) $component->getProp('variables', []);
    $fieldId     = 'field-' . $name;
    $panes       = \Flute\Admin\UI\Form\LocalePanes::for($name, $value, $type !== 'password' && $component->getProp('translatable') === true, $placeholder);
    $i18n        = $panes[0]['locale'] !== null;
    $suffix      = (string) $component->getProp('suffix', '');
@endphp
<div class="flute-field flute-field--input" data-field="{{ $name }}" @if($i18n) data-i18n-field @endif>
    @if($label)
        <label class="flute-field__label" for="{{ $fieldId }}">
            {{ $label }}
            @if($required)<span class="flute-field__required" aria-hidden="true">*</span>@endif
            @if($i18n) @include('admin::ui.schema.partials.i18n-tag') @endif
        </label>
    @endif
    @if($type === 'password')
        <div class="flute-field__reveal-wrap">
            <input
                class="flute-field__control flute-field__control--reveal"
                id="{{ $fieldId }}"
                type="password"
                name="{{ $name }}"
                autocomplete="new-password"
                @if($placeholder) placeholder="{{ $placeholder }}" @endif
                @if($required) required @endif
                value="{{ $value }}"
            >
            <button type="button" class="flute-field__reveal" data-password-toggle
                aria-label="{{ __('def.show_password') }}">
                <x-icon class="icon-eye" path="sl.linear.eye" />
                <x-icon class="icon-eye-slash" path="sl.linear.eye-closed" style="display:none" />
            </button>
        </div>
    @else
        @foreach($panes as $pane)
        @if($i18n)<div class="flute-field__pane" data-i18n-pane="{{ $pane['locale'] }}" @if($pane['hidden']) hidden @endif>@endif
        @if($suffix !== '')<div class="flute-field__affix-wrap" style="--affix-ch: {{ mb_strlen($suffix) }}">@endif
        <input
            class="flute-field__control"
            id="{{ $pane['id'] }}"
            type="{{ $type }}"
            name="{{ $pane['name'] }}"
            {{-- Money, rates and percents are decimals; the browser default step=1 rejects 2.5. --}}
            @if($type === 'number') step="any" @foreach(['min', 'max'] as $bound) @if(is_numeric($component->getProp($bound))) {{ $bound }}="{{ $component->getProp($bound) }}" @endif @endforeach @elseif(is_int($component->getProp('maxlength'))) maxlength="{{ $component->getProp('maxlength') }}" @endif
            @if($variables !== []) data-editor="richtext" data-format="text" data-variables="{{ json_encode($variables, JSON_UNESCAPED_UNICODE) }}" data-variable-syntax="{{ $component->getProp('variableSyntax', 'brace') }}" @endif
            @if($pane['placeholder']) placeholder="{{ $pane['placeholder'] }}" @endif
            {{-- AI button: translatable text has it; other one-liners opt in with ->ai(). --}}
            @if($component->getProp('ai') === false) data-ai="false" @elseif($component->getProp('ai') === true || $component->getProp('translatable') === true) data-ai @endif
            @if($component->getProp('pattern')) pattern="{{ $component->getProp('pattern') }}" data-msg-pattern="{{ __((string) $component->getProp('patternMessage')) }}" @endif
            @if($component->getProp('list')) list="{{ $component->getProp('list') }}" autocomplete="off" @endif
            @if($required && !$pane['hidden']) required @if($component->getProp('requiredMessage')) data-msg-required="{{ __((string) $component->getProp('requiredMessage')) }}" @endif @endif
            value="{{ $pane['value'] }}"
        >
        @if($suffix !== '')<span class="flute-field__suffix" data-field-suffix aria-hidden="true">{{ $suffix }}</span></div>@endif
        @if($i18n)</div>@endif
        @endforeach
    @endif
    @if($help)
        <small class="flute-field__help">{!! __($help) !!}</small>
    @endif
    <p class="flute-field__error" data-field-error="{{ $name }}" hidden></p>
</div>
