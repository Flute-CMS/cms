@props([
    'name' => 'duration',
    'value' => null,
    'label' => null,
    'description' => null,
    'presets' => [],
    'max' => 0,
    'forever' => false,
    'units' => null,
    'required' => false,
    'disabled' => false,
    'invalid' => false,
    'error' => null,
    'unitAttributes' => [],
])
@php
    $max = max(0, (int) $max);
    $forever = filter_var($forever, FILTER_VALIDATE_BOOLEAN);
    $disabled = filter_var($disabled, FILTER_VALIDATE_BOOLEAN);
    $required = filter_var($required, FILTER_VALIDATE_BOOLEAN);
    $invalid = filter_var($invalid, FILTER_VALIDATE_BOOLEAN) || ($error !== null && $error !== '');

    $unitSizes = array_filter(
        is_array($units) ? array_intersect_key(\Flute\Core\UI\Duration::UNITS, array_flip($units)) : \Flute\Core\UI\Duration::UNITS,
        static fn(int $size): bool => $max === 0 || $size <= $max,
    ) ?: ['minutes' => \Flute\Core\UI\Duration::UNITS['minutes']];

    $seconds = $value === null || $value === '' ? null : max(0, (int) $value);
    [$amount, $unit] = match (true) {
        $seconds === null, $seconds === 0 && !$forever => ['', isset($unitSizes['days']) ? 'days' : array_key_last($unitSizes)],
        default => \Flute\Core\UI\Duration::split($seconds, $unitSizes),
    };

    $amount = $unit === \Flute\Core\UI\Duration::FOREVER ? '' : $amount;

    $options = [];
    foreach (array_keys($unitSizes) as $key) {
        $options[$key] = __('def.duration.units.' . $key);
    }
    if ($forever) {
        $options[\Flute\Core\UI\Duration::FOREVER] = __('def.duration.forever');
    }

    $chips = [];
    foreach (array_unique(array_map('intval', (array) $presets)) as $preset) {
        if ($preset > 0 && ($max === 0 || $preset <= $max)) {
            $chips[$preset] = \Flute\Core\UI\Duration::split($preset, $unitSizes) + [2 => \Flute\Core\UI\Duration::label($preset)];
        }
    }
    if ($forever && $chips !== []) {
        $chips[0] = [0, \Flute\Core\UI\Duration::FOREVER, __('def.duration.forever')];
    }

    $id = (string) $attributes->get('id', $name);
    $limit = $max > 0 ? __('def.duration.max', ['limit' => \Flute\Core\UI\Duration::label($max)]) : null;
    // Caps of a year or more are not shown as a hint; they appear only in the error.
    $hint = $description ?? ($max > 0 && $max < 365 * 86400 ? $limit : null);
    $describedBy = trim(($hint !== null ? $id . '-description ' : '') . ($invalid ? $id . '-error' : ''));
@endphp
<div {{ $attributes->except('id')->merge(['class' => 'duration-field']) }} data-field-root data-duration-field data-max-seconds="{{ $max }}" data-max-message="{{ $limit }}" @if ($disabled) data-disabled="true" @endif @if ($invalid) data-invalid="true" @endif>
    @if ($label !== null)<label @class(['label', 'label--required' => $required]) data-slot="label" for="{{ $id }}_amount">{{ $label }}</label>@endif
    @if ($chips !== [])
        <div class="duration-field__presets" role="group" aria-label="{{ __('def.duration.presets') }}" data-duration-presets hidden>
            @foreach ($chips as $preset => [$presetAmount, $presetUnit, $presetLabel])
                <button type="button" class="toggle-button toggle-button--sm toggle-button--default" data-duration-preset="{{ $preset }}" data-amount="{{ $presetAmount }}" data-unit="{{ $presetUnit }}" data-selected="{{ $seconds === $preset ? 'true' : 'false' }}" aria-pressed="{{ $seconds === $preset ? 'true' : 'false' }}" @disabled($disabled)>{{ $presetLabel }}</button>
            @endforeach
            <button type="button" class="toggle-button toggle-button--sm toggle-button--default" data-duration-custom data-selected="false" aria-pressed="false" @disabled($disabled)>{{ __('def.duration.custom') }}</button>
        </div>
    @endif
    <div class="duration-field__group" data-field-group data-duration-group>
        <input type="number" class="input duration-field__amount" id="{{ $id }}_amount" name="{{ $name }}_amount" value="{{ $amount }}" min="1" step="1" inputmode="numeric" data-slot="input" data-duration-amount aria-label="{{ __('def.duration.amount') }}" @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif @if ($invalid) aria-invalid="true" @endif @if ($required) required @endif @disabled($disabled || $unit === \Flute\Core\UI\Duration::FOREVER)>
        <span class="select__native-wrap duration-field__unit">
            <select class="select__trigger" name="{{ $name }}_unit" data-duration-unit aria-label="{{ __('def.duration.unit') }}" @foreach ((array) $unitAttributes as $attribute => $attributeValue) {{ $attribute }}="{{ $attributeValue }}" @endforeach @disabled($disabled)>
                @foreach ($options as $key => $text)<option value="{{ $key }}" @selected($key === $unit)>{{ $text }}</option>@endforeach
            </select>
            <span class="select__indicator" data-slot="select-default-indicator" aria-hidden="true"><x-icon path="sl.linear.alt-arrow-down" /></span>
        </span>
        <input type="hidden" name="{{ $name }}" value="{{ $seconds }}" data-duration-value disabled>
    </div>
    @if ($hint !== null)<span id="{{ $id }}-description" class="description" data-slot="description">{{ $hint }}</span>@endif
    <span id="{{ $id }}-error" class="field-error" data-slot="field-error" data-field-error="{{ $name }}" role="alert" aria-live="polite" @if ($error !== null && $error !== '') data-visible="true" @endif>{{ $error }}</span>
</div>
