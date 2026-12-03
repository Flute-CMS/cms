@props(['name' => '', 'value' => '', 'rows' => 4, 'variant' => 'primary', 'fullWidth' => false, 'readOnly' => false, 'invalid' => false, 'error' => null, 'mentions' => false])
@php
    $disabled = filter_var($readOnly, FILTER_VALIDATE_BOOLEAN) || $attributes->has('disabled');
    $invalid = filter_var($invalid, FILTER_VALIDATE_BOOLEAN) || ($error !== null && $error !== '');
    $fullWidth = filter_var($fullWidth, FILTER_VALIDATE_BOOLEAN);
    // `@login` hints (kit/mentions.js) answer only a signed-in writer.
    $mentionsUrl = filter_var($mentions, FILTER_VALIDATE_BOOLEAN) && user()->getCurrentUser() !== null ? route('editor.mentions') : null;
    $errorId = 'field-error-' . preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) $name) . '-' . random_int(1, PHP_INT_MAX);
    // Vendor tv() emits base + variant + full-width; textfield--full-width only reaches
    // the control through data-slot="textarea", so both the shell and the slot are load-bearing.
    $class = 'textarea textarea--' . ($variant === 'secondary' ? 'secondary' : 'primary') . ($fullWidth ? ' textarea--full-width' : '');
@endphp
<div class="textfield{{ $fullWidth ? ' textfield--full-width' : '' }}" data-field-root @if($invalid) data-invalid="true" @endif @if($disabled) data-disabled="true" @endif>
    <textarea name="{{ $name }}" data-field="{{ $name }}" data-slot="textarea" id="{{ $attributes->get('id', $name) }}" rows="{{ $rows }}" @if($invalid) data-invalid="true" aria-invalid="true" aria-errormessage="{{ $errorId }}" @endif @if($disabled) data-disabled="true" @endif @disabled($disabled) @if($mentionsUrl) data-mentions="{{ $mentionsUrl }}" data-mentions-label="{{ __('editor.kit.mentions') }}" data-mentions-empty="{{ __('editor.kit.mentions_empty') }}" @endif {{ $attributes->except('id')->merge(['class' => $class]) }}>{{ $value ?: $slot }}</textarea>
    <span id="{{ $errorId }}" class="field-error" data-slot="field-error" data-field-error="{{ $name }}" role="alert" aria-live="polite">{{ $error }}</span>
</div>
