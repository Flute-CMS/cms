@props(['name' => 'otp', 'length' => 6, 'value' => '', 'variant' => null, 'groups' => null])
@php
    // Slot-group sizes ("3,3" renders 123-456); when set they are authoritative over $length.
    $groups = array_values(array_filter(array_map('intval', is_array($groups) ? $groups : preg_split('/\D+/', (string) $groups, -1, PREG_SPLIT_NO_EMPTY)), static fn ($size) => $size > 0));
    $length = $groups ? array_sum($groups) : (int) $length;
    $groups = $groups ?: [$length];
    $chars = str_split(str_pad($value, $length, ' '));
    $variantClass = $variant === 'secondary' ? ' input-otp--secondary' : '';
    $offset = 0;
@endphp
<div class="otp-input-wrapper input-otp{{ $variantClass }}">
    @foreach($groups as $groupSize)
    @if(!$loop->first)<div class="input-otp__separator" data-slot="input-otp-separator" aria-hidden="true"></div>@endif
    <div class="otp-input input-otp__group" data-ui data-otp-length="{{ $groupSize }}">
        @for($i = $offset; $i < $offset + $groupSize; $i++)<input type="text" maxlength="1" inputmode="numeric" pattern="[0-9]" autocomplete="one-time-code" data-otp-index="{{ $i }}" data-slot="input-otp-slot" value="{{ trim($chars[$i] ?? '') }}" class="otp-input__field input-otp__slot">@endfor
    </div>
    @php($offset += $groupSize)
    @endforeach
    <input type="hidden" name="{{ $name }}" data-field="{{ $name }}" id="{{ $name }}" value="{{ $value }}" {{ $attributes }}>
    <span class="field-error" data-slot="field-error" data-field-error="{{ $name }}"></span>
</div>
