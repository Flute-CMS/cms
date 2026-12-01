@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    $name        = (string) $component->getProp('name', $component->getId());
    $label       = $component->getProp('label');
    $required    = (bool) $component->getProp('required', false);
    $help        = $component->getProp('help');
    $placeholder = $component->getProp('placeholder');
    $rows        = (int) $component->getProp('rows', 4);
    $editor      = (string) $component->getProp('editor', '');
    $value       = $component->getProp('value', $component->getProp('default'));
    $format      = (string) $component->getProp('format', '');
    $variables   = (array) $component->getProp('variables', []);
    if ($variables !== [] && $editor === '') {
        $editor = 'richtext';
        $format = 'text';
    }
    $fieldId     = 'field-' . $name;
    $panes       = \Flute\Admin\UI\Form\LocalePanes::for($name, $value, $component->getProp('translatable') === true, $placeholder);
    $i18n        = $panes[0]['locale'] !== null;
@endphp
<div class="flute-field flute-field--textarea" data-field="{{ $name }}" @if($i18n) data-i18n-field @endif>
    @if($label)
        <label class="flute-field__label" for="{{ $fieldId }}">
            {{ $label }}
            @if($required)<span class="flute-field__required" aria-hidden="true">*</span>@endif
            @if($i18n) @include('admin::ui.schema.partials.i18n-tag') @endif
        </label>
    @endif
    @foreach($panes as $pane)
    @if($i18n)<div class="flute-field__pane" data-i18n-pane="{{ $pane['locale'] }}" @if($pane['hidden']) hidden @endif>@endif
    <textarea
        class="flute-field__control"
        id="{{ $pane['id'] }}"
        name="{{ $pane['name'] }}"
        rows="{{ $rows }}"
        @if($editor !== '') data-editor="{{ $editor }}" @endif
        @if($format !== '') data-format="{{ $format }}" @endif
        @if($component->getProp('height')) data-height="{{ (int) $component->getProp('height') }}" @endif
        @foreach((array) $component->getProp('data', []) as $dataKey => $dataValue) data-{{ $dataKey }}="{{ $dataValue }}" @endforeach
        @if($variables !== []) data-variables="{{ json_encode($variables, JSON_UNESCAPED_UNICODE) }}" data-variable-syntax="{{ $component->getProp('variableSyntax', 'brace') }}" @endif
        @if($pane['placeholder']) placeholder="{{ $pane['placeholder'] }}" @endif
        @if($component->getProp('ai') === false) data-ai="false" @endif
        @if($required && !$pane['hidden']) required @endif
    >{{ $pane['value'] }}</textarea>
    @if($i18n)</div>@endif
    @endforeach
    @if($help)
        <small class="flute-field__help">{!! __($help) !!}</small>
    @endif
    <p class="flute-field__error" data-field-error="{{ $name }}" hidden></p>
</div>
