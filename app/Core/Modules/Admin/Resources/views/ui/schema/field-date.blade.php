@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    $name     = (string) $component->getProp('name', $component->getId());
    $label    = $component->getProp('label');
    $required = (bool) $component->getProp('required', false);
    $help     = $component->getProp('help');
    $value    = (string) $component->getProp('value', $component->getProp('default', ''));
    $withTime = (bool) $component->getProp('withTime', false);
    $timeOnly = (bool) $component->getProp('timeOnly', false);
    // An empty box with only a calendar icon does not say what goes in it.
    $placeholder = $component->getProp('placeholder') ?: match (true) {
        $timeOnly => __('def.time_placeholder'),
        $withTime => __('def.datetime_choose'),
        default => __('def.date_choose'),
    };
    $fieldId  = 'field-' . $name;

    // Native Flute datepicker config (no flatpickr).
    $config = array_merge(
        $timeOnly
            ? ['enableTime' => true, 'noCalendar' => true, 'dateFormat' => 'H:i']
            : ($withTime
                ? ['enableTime' => true, 'dateFormat' => 'Y-m-d H:i']
                : ['dateFormat' => 'Y-m-d']),
        // A field named as an end (ends_at, until, expires_at) closes its day unless it says otherwise.
        preg_match('/(^|_)(ends?|until|expires?)(_|$)|Until$/', $name) === 1 ? ['defaultTime' => '23:59'] : [],
        (array) $component->getProp('config', []),
    );
@endphp
<div class="flute-field flute-field--date" data-field="{{ $name }}">
    @if($label)
        <label class="flute-field__label" for="{{ $fieldId }}">
            {{ __($label) }}
            @if($required)<span class="flute-field__required" aria-hidden="true">*</span>@endif
        </label>
    @endif
    @include('admin::ui.schema.partials.date-control', [
        'mode' => $timeOnly ? 'time' : 'date',
        'config' => $config,
        'id' => $fieldId,
        'name' => $name,
        'value' => $value,
        'clearable' => true,
        'attrs' => array_filter(['placeholder' => $placeholder ? (string) $placeholder : null, 'required' => $required ? 'required' : null]),
    ])
    @if($help)
        <small class="flute-field__help">{!! __($help) !!}</small>
    @endif
    <p class="flute-field__error" data-field-error="{{ $name }}" hidden></p>
</div>
