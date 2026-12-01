<label class="flute-field__checkbox">
    <input type="checkbox" class="flute-field__control flute-field__control--checkbox" name="{{ $name }}[]" value="{{ $value }}"
        @checked(in_array((string) $value, $selected, true))>
    <span class="flute-field__label">{{ __((string) $option) }}</span>
</label>
