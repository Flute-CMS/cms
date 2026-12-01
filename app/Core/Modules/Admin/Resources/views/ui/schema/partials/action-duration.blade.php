{{-- A view of its own: compiling the site's `ui::partials.fields` here would bind its `<x-fields.*>` tags to admin components for the site too.
     The amount is not `required`: admin forms are not `novalidate`, and an empty term must come back as the field error, not a browser bubble. --}}
@php $id = $idPrefix . $field->name; @endphp
<div class="flute-field flute-field--duration" data-field="{{ $field->name }}">
    <label class="flute-field__label" for="{{ $id }}_amount">
        {{ __($field->label) }}
        @if ($field->required)<span class="flute-field__required" aria-hidden="true">*</span>@endif
    </label>
    <x-duration-field :name="$field->name" :id="$id" :value="$field->value"
        :presets="array_values(array_filter(array_keys($field->options)))" :forever="array_key_exists(0, $field->options)" :max="(int) $field->max"
        :description="$field->description !== '' ? __($field->description) : null"
        :unit-attributes="['data-select' => '', 'data-mode' => 'static', 'data-searchable' => 'false', 'data-positioning' => 'dropdown']" />
</div>
