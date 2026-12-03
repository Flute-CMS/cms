@props(['name' => '', 'options' => [], 'value' => null, 'icons' => false])
{{-- Compat alias: group value carrier owns `$name`; child toggle-buttons must not. --}}
<x-toggle-button-group :name="$name" selection-mode="single" {{ $attributes }}>
    @foreach($options as $key => $option)
        <x-toggle-button :value="$key" :selected="$key == $value">{{ is_array($option) ? ($option['label'] ?? $key) : $option }}</x-toggle-button>
    @endforeach
</x-toggle-button-group>
