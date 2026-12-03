@props(['name' => 'otp', 'length' => 6, 'value' => '', 'variant' => null, 'groups' => null, 'disabled' => false, 'invalid' => false])
@php
    // Slot-group sizes ("3,3" renders 123-456); when set they are authoritative over $length.
    $groups = array_values(array_filter(array_map('intval', is_array($groups) ? $groups : preg_split('/\D+/', (string) $groups, -1, PREG_SPLIT_NO_EMPTY)), static fn ($size) => $size > 0));
    $length = $groups ? array_sum($groups) : (int) $length;
    $groups = $groups ?: [$length];
    $chars = str_split(str_pad($value, $length, ' '));
    $disabled = filter_var($disabled, FILTER_VALIDATE_BOOLEAN);
    $invalid = filter_var($invalid, FILTER_VALIDATE_BOOLEAN);
    $variantClass = $variant === 'secondary' ? ' input-otp--secondary' : '';
    $errorId = 'field-error-' . preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) $name) . '-' . random_int(1, PHP_INT_MAX);
    $offset = 0;
@endphp
<div data-field-root class="input-otp otp-input-wrapper{{ $variantClass }}" @if($disabled) data-disabled="true" @endif @if($invalid) data-invalid="true" @endif>
    @foreach($groups as $groupSize)
    @if(!$loop->first)<div class="input-otp__separator" data-slot="input-otp-separator" aria-hidden="true"></div>@endif
    <div data-field-group class="input-otp__group otp-input" data-otp-length="{{ $groupSize }}" @if($disabled) data-disabled="true" @endif @if($invalid) data-invalid="true" @endif>
        @for($i = $offset; $i < $offset + $groupSize; $i++)<input type="text" maxlength="1" inputmode="numeric" pattern="[0-9]" autocomplete="one-time-code" data-otp-index="{{ $i }}" data-slot="input-otp-slot" value="{{ trim($chars[$i] ?? '') }}" class="input-otp__slot otp-input__field" @if($disabled) data-disabled="true" @endif @if($invalid) data-invalid="true" aria-invalid="true" @endif @disabled($disabled)>@endfor
    </div>
    @php($offset += $groupSize)
    @endforeach
    <input type="hidden" name="{{ $name }}" data-field="{{ $name }}" id="{{ $attributes->get('id', $name) }}" value="{{ $value }}" @if($disabled) data-disabled="true" @endif @if($invalid) data-invalid="true" aria-invalid="true" aria-errormessage="{{ $errorId }}" aria-describedby="{{ $errorId }}" @endif @disabled($disabled) {{ $attributes->except('id') }}>
    <span id="{{ $errorId }}" class="field-error" data-slot="field-error" data-field-error="{{ $name }}" role="alert" aria-live="polite"></span>
</div>
