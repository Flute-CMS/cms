@props(['name' => null, 'value' => '1', 'checked' => false, 'label' => '', 'description' => null, 'disabled' => false, 'invalid' => false, 'variant' => 'primary'])
@php
    $disabled = filter_var($disabled, FILTER_VALIDATE_BOOLEAN);
    $invalid = filter_var($invalid, FILTER_VALIDATE_BOOLEAN);
    // Per-instance id: a group repeats one $name, and a `static` counter does not survive anonymous-component renders.
    $slug = preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) $name) . '-' . random_int(1, PHP_INT_MAX);
    $errorId = 'field-error-' . $slug;
    $descriptionId = 'field-description-' . $slug;
    $describedBy = trim(($description !== null ? $descriptionId . ' ' : '') . ($invalid ? $errorId : ''));
    // Caller's attributes go to the <input> only: nested <x-icon> glyphs would copy id/class onto their svg.
    $inputId = $attributes->get('id', $name);
    $inputAttributes = $attributes->except(['class', 'id']);
    $attributes = new \Illuminate\View\ComponentAttributeBag();
@endphp
{{-- Secondary skin is on this element (no group CSS); aria-invalid on input, data-invalid on root for flute-ui. --}}
<label class="checkbox checkbox--{{ $variant === 'secondary' ? 'secondary' : 'primary' }}" data-slot="checkbox" data-ui data-field-root data-selected="{{ $checked ? 'true' : 'false' }}" @if($disabled) data-disabled="true" @endif @if($invalid) data-invalid="true" @endif>
    <input type="checkbox" name="{{ $name }}" data-field="{{ $name }}" id="{{ $inputId }}" value="{{ $value }}" @checked($checked) @disabled($disabled) @if($invalid) data-invalid="true" aria-invalid="true" aria-errormessage="{{ $errorId }}" @endif @if($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif {{ $inputAttributes }}>
    <span data-slot="checkbox-content" class="checkbox__row">
        <span class="checkbox__control"><span class="checkbox__indicator" aria-hidden="true"><x-icon path="sl.linear.unread" data-slot="checkbox-default-indicator--checkmark" /><x-icon path="tb.outline.minus" data-slot="checkbox-default-indicator--indeterminate" /></span></span>
        @if($label)<span class="checkbox__content"><span class="label" data-slot="label">{{ $label }}</span></span>
        @elseif(trim((string) $slot) !== '')<span class="checkbox__content"><span class="label" data-slot="label">{{ $slot }}</span></span>@endif
    </span>
    @if($description !== null)<span id="{{ $descriptionId }}" class="description" data-slot="description">{{ $description }}</span>@endif
    <span id="{{ $errorId }}" class="field-error" data-slot="field-error" data-field-error="{{ $name }}" role="alert" aria-live="polite"></span>
</label>
