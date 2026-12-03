@props(['name' => '', 'colors' => [], 'value' => '', 'size' => 'md', 'shape' => 'circle', 'disabled' => false, 'readOnly' => false, 'invalid' => false, 'error' => null, 'label' => 'Choose color'])
@php
    $groupId = 'color-swatches-' . bin2hex(random_bytes(6));
    $selectedRaw = strtolower(trim((string) $value));
    $selectedColor = preg_match('/^#?[0-9a-f]{3}$/', $selectedRaw) ? '#' . preg_replace('/(.)/', '$1$1', ltrim($selectedRaw, '#')) : (preg_match('/^#?[0-9a-f]{6}$/', $selectedRaw) ? '#' . ltrim($selectedRaw, '#') : '');
@endphp
<div {{ $attributes->merge(['class' => 'color-swatch-picker color-swatch-picker--' . $shape . ($size !== 'md' ? ' color-swatch-picker--' . $size : '')]) }} data-ui-color-swatch-picker data-ui data-disabled="{{ $disabled ? 'true' : 'false' }}" data-readonly="{{ $readOnly ? 'true' : 'false' }}" data-invalid="{{ ($invalid || $error) ? 'true' : 'false' }}" role="radiogroup" aria-label="{{ $label }}" @if($invalid || $error) aria-invalid="true" aria-errormessage="{{ $groupId }}-error" @endif>
@foreach($colors as $index => $entry)
    @php
        $raw = strtolower(trim((string) (is_array($entry) ? ($entry['value'] ?? '') : $entry)));
        $color = preg_match('/^#?[0-9a-f]{3}$/', $raw) ? '#' . preg_replace('/(.)/', '$1$1', ltrim($raw, '#')) : (preg_match('/^#?[0-9a-f]{6}$/', $raw) ? '#' . ltrim($raw, '#') : '#000000');
        $selected = $selectedColor === $color;
        $itemId = $groupId . '-' . $index;
        $itemLabel = is_array($entry) ? ($entry['label'] ?? $entry['name'] ?? $color) : $color;
    @endphp
    <label for="{{ $itemId }}" class="color-swatch-picker__item" data-color-swatch-item data-selected="{{ $selected ? 'true' : 'false' }}" data-disabled="{{ $disabled ? 'true' : 'false' }}" style="--color-swatch-current:{{ $color }}">
        <input id="{{ $itemId }}" class="sr-only" type="radio" name="{{ $readOnly ? '' : $name }}" value="{{ $color }}" aria-label="{{ $itemLabel }}" @checked($selected) @disabled($disabled || $readOnly)>
        <span class="color-swatch color-swatch-picker__swatch" style="--color-swatch-current:{{ $color }}"></span><span class="color-swatch-picker__indicator" aria-hidden="true"><span>✓</span></span>
    </label>
    @if($readOnly && !$disabled && $selected)<input type="hidden" name="{{ $name }}" value="{{ $color }}">@endif
@endforeach
</div><span id="{{ $groupId }}-error" class="field-error" data-field-error="{{ $name }}" role="alert" aria-live="polite">{{ $error }}</span>
