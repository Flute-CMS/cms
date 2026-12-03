@props(['selected' => false, 'removable' => false, 'size' => 'md', 'variant' => 'default', 'value' => '', 'disabled' => false])
@php
    $selected = filter_var($selected, FILTER_VALIDATE_BOOLEAN);
    $classes = 'tag tag--' . (in_array($size, ['sm', 'md', 'lg'], true) ? $size : 'md') . ' tag--' . ($variant === 'surface' ? 'surface' : 'default');
@endphp
<span {{ $attributes->merge(['class' => $classes]) }} data-ui-tag data-value="{{ $value }}" data-selected="{{ $selected ? 'true' : 'false' }}" @if($disabled) data-disabled="true" @endif><button type="button" data-tag-select aria-pressed="{{ $selected ? 'true' : 'false' }}" @disabled($disabled)>{{ $slot }}</button>@if(filter_var($removable, FILTER_VALIDATE_BOOLEAN))<button type="button" class="tag__remove-button" data-tag-remove aria-label="Remove {{ trim((string) $slot) }}" @disabled($disabled)><x-icon path="tb.outline.x" /></button>@endif</span>
