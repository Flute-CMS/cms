@props(['name' => '', 'value' => '', 'label' => null, 'description' => null, 'invalid' => false, 'disabled' => false])
<x-date-picker :name="$name" :value="$value" :label="$label" :description="$description" :invalid="$invalid" :disabled="$disabled" {{ $attributes->merge(['class' => 'date-field']) }} />
