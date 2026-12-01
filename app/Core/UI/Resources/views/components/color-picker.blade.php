@props([
    'name' => '',
    'value' => '#000000',
    'label' => 'Color',
    'description' => null,
    'disabled' => false,
    'readOnly' => false,
    'required' => false,
    'invalid' => false,
    'error' => null,
    /** Compact = swatch-only trigger (cosmetics, toolbars). */
    'compact' => false,
])
@php
    $raw = strtolower(trim((string) $value));
    $color = preg_match('/^#?[0-9a-f]{3}$/', $raw)
        ? '#' . preg_replace('/(.)/', '$1$1', ltrim($raw, '#'))
        : (preg_match('/^#?[0-9a-f]{6}$/', $raw) ? '#' . ltrim($raw, '#') : '#000000');
    $id = 'color-picker-' . bin2hex(random_bytes(6));
    $hexShown = strtoupper($color);
    $isCompact = filter_var($compact, FILTER_VALIDATE_BOOLEAN);
    $rootClass = trim('color-picker' . ($isCompact ? ' color-picker--compact' : ''));
@endphp
<div
    {{ $attributes->merge(['class' => $rootClass]) }}
    data-ui-color-picker
    data-ui
    data-label="{{ $label }}"
    data-value="{{ $color }}"
    data-invalid="{{ ($invalid || $error) ? 'true' : 'false' }}"
    data-disabled="{{ $disabled ? 'true' : 'false' }}"
    data-readonly="{{ $readOnly ? 'true' : 'false' }}"
    @if ($isCompact) data-compact="true" @endif
>
    <button
        type="button"
        class="color-picker__trigger"
        data-color-picker-trigger
        aria-haspopup="dialog"
        aria-expanded="false"
        aria-controls="{{ $id }}"
        aria-label="{{ $label }}: {{ $color }}"
        @disabled($disabled || $readOnly)
    >
        <span
            data-color-preview
            class="color-picker__swatch color-swatch color-swatch--sm color-swatch--circle"
            style="--color-swatch-current:{{ $color }}"
            aria-hidden="true"
        ></span>
        @unless ($isCompact)
            <span class="color-picker__meta">
                <span data-slot="label" class="color-picker__label">{{ $label }}</span>
                <span class="color-picker__hex" data-color-hex>{{ $hexShown }}</span>
            </span>
            <span class="color-picker__caret" aria-hidden="true">
                <x-icon path="sl.linear.alt-arrow-down" />
            </span>
        @else
            <span data-slot="label" class="sr-only">{{ $label }}</span>
        @endunless
    </button>

    @if ($description && ! $isCompact)
        <span class="color-picker__description description" data-slot="description">{{ $description }}</span>
    @endif

    {{--
      popover=manual → native top layer (above <dialog> modals).
      Visibility is driven by showPopover()/hidePopover(), not [hidden].
    --}}
    <div
        id="{{ $id }}"
        class="color-picker__popover"
        data-color-picker-popover
        popover="manual"
        role="dialog"
        aria-label="{{ $label }}"
        tabindex="-1"
    >
        <div class="color-picker__panel">
            @include('ui::components.color-area', [
                'value' => $color,
                'disabled' => $disabled,
                'readOnly' => $readOnly,
                'label' => $label . ' saturation and lightness',
            ])

            @php
                $rr = hexdec(substr($color, 1, 2)) / 255;
                $gg = hexdec(substr($color, 3, 2)) / 255;
                $bb = hexdec(substr($color, 5, 2)) / 255;
                $mx = max($rr, $gg, $bb);
                $mn = min($rr, $gg, $bb);
                $dd = $mx - $mn;
                $hueVal = 0.0;
                if ($dd > 0) {
                    if ($mx === $rr) {
                        $hueVal = fmod(($gg - $bb) / $dd, 6);
                    } elseif ($mx === $gg) {
                        $hueVal = ($bb - $rr) / $dd + 2;
                    } else {
                        $hueVal = ($rr - $gg) / $dd + 4;
                    }
                    $hueVal = fmod($hueVal * 60 + 360, 360);
                }
            @endphp
            @include('ui::components.color-slider', [
                'channel' => 'hue',
                'value' => $hueVal,
                'color' => $color,
                'disabled' => $disabled,
                'readOnly' => $readOnly,
            ])

            <div class="color-picker__hex-row">
                <span
                    data-color-preview
                    class="color-picker__hex-swatch color-swatch color-swatch--sm color-swatch--circle"
                    style="--color-swatch-current:{{ $color }}"
                    aria-hidden="true"
                ></span>
                @include('ui::components.color-field', [
                    'name' => $name,
                    'value' => $color,
                    'label' => null,
                    'disabled' => $disabled,
                    'readOnly' => $readOnly,
                    'required' => $required,
                    'invalid' => $invalid,
                    'error' => $error,
                ])
            </div>
        </div>
    </div>
</div>
