@props(['name' => '', 'value' => '#000000', 'label' => null, 'description' => null, 'invalid' => false, 'disabled' => false, 'readOnly' => false, 'required' => false, 'nativeAttributes' => null, 'error' => null])
@php
    $raw = strtolower(trim((string) $value));
    $color = preg_match('/^#?[0-9a-f]{3}$/', $raw) ? '#' . preg_replace('/(.)/', '$1$1', ltrim($raw, '#')) : (preg_match('/^#?[0-9a-f]{6}$/', $raw) ? '#' . ltrim($raw, '#') : '#000000');
    $id = 'color-field-' . bin2hex(random_bytes(6));
    $errorId = $id . '-error';
    $nativeName = $readOnly ? '' : $name;
@endphp
<div {{ $attributes->merge(['class' => 'color-field']) }} data-ui-color-field data-ui data-value="{{ $color }}" data-invalid="{{ ($invalid || $error) ? 'true' : 'false' }}" data-disabled="{{ $disabled ? 'true' : 'false' }}" data-readonly="{{ $readOnly ? 'true' : 'false' }}">
    @if($label)<label data-slot="label" for="{{ $id }}-native">{{ $label }}</label>@endif
    <div class="color-input-group" data-invalid="{{ ($invalid || $error) ? 'true' : 'false' }}" data-disabled="{{ $disabled ? 'true' : 'false' }}">
        <input id="{{ $id }}-native" data-color-native type="color" name="{{ $nativeName }}" value="{{ $color }}" @disabled($disabled || $readOnly) @if($required && !$readOnly) required @endif @if($readOnly) aria-readonly="true" @endif @if($invalid || $error) aria-invalid="true" aria-errormessage="{{ $errorId }}" @endif {{ $nativeAttributes ?? '' }}>
        <input class="color-input-group__input" data-color-text value="{{ $color }}" aria-label="{{ ($label ?? 'Color') . ' hex value' }}" @disabled($disabled) @readonly($readOnly) @if($invalid || $error) aria-invalid="true" aria-errormessage="{{ $errorId }}" @endif>
    </div>
    @if($readOnly && !$disabled)<input type="hidden" name="{{ $name }}" value="{{ $color }}">@endif
    @if($description)<span class="description" data-slot="description">{{ $description }}</span>@endif
    <span id="{{ $errorId }}" class="field-error" data-slot="field-error" data-field-error="{{ $name }}" role="alert" aria-live="polite">{{ $error }}</span>
</div>
