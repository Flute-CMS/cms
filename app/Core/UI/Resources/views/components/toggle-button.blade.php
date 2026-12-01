@props(['selected' => false, 'size' => 'md', 'variant' => 'default', 'name' => '', 'value' => '1', 'disabled' => false, 'iconOnly' => false])
@php
    $selected = filter_var($selected, FILTER_VALIDATE_BOOLEAN);
    $classes = trim('toggle-button toggle-button--' . (in_array($size, ['sm', 'md', 'lg'], true) ? $size : 'md') . ' toggle-button--' . ($variant === 'ghost' ? 'ghost' : 'default') . ($iconOnly ? ' toggle-button--icon-only' : ''));
@endphp
{{-- No wrapper: vendor rounds :first-child/:last-child of the group; button must be direct child. --}}
<button type="button" {{ $attributes->merge(['class' => $classes]) }} data-ui data-ui-toggle data-value="{{ $value }}" data-selected="{{ $selected ? 'true' : 'false' }}" aria-pressed="{{ $selected ? 'true' : 'false' }}" @disabled($disabled)><span class="toggle-button-group__separator" aria-hidden="true"></span>{{ $slot }}</button>@if($name !== '')<input type="hidden" name="{{ $name }}" value="{{ $selected ? $value : '' }}" data-toggle-value>@endif
