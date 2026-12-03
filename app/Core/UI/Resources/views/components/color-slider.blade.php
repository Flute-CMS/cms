@props(['name' => '', 'value' => 0, 'min' => 0, 'max' => 360, 'step' => 1, 'label' => null, 'channel' => 'hue', 'color' => '#ff0000', 'disabled' => false, 'readOnly' => false, 'invalid' => false, 'error' => null, 'orientation' => 'horizontal'])
@php
    $channel = in_array($channel, ['hue', 'saturation', 'lightness', 'red', 'green', 'blue', 'alpha'], true) ? $channel : 'hue';
    // Non-hue channels default to their own range when only `channel` is set.
    if ($channel !== 'hue' && (float) $min === 0.0 && (float) $max === 360.0) {
        $max = in_array($channel, ['saturation', 'lightness', 'alpha'], true) ? 100 : 255;
    }
    $value = max((float) $min, min((float) $max, is_numeric($value) ? (float) $value : (float) $min));
    if ((float) $min === 0.0 && (float) $max === 360.0) $value = min($value, 359.999);
    $id = 'color-slider-' . bin2hex(random_bytes(6));

    $base = ltrim((string) ($color ?: '#ff0000'), '#');
    if (strlen($base) === 3) $base = preg_replace('/(.)/', '$1$1', $base);
    if (!ctype_xdigit($base) || strlen($base) < 6) $base = 'ff0000';
    [$R, $G, $B] = [hexdec(substr($base, 0, 2)), hexdec(substr($base, 2, 2)), hexdec(substr($base, 4, 2))];
    $rr = $R / 255; $gg = $G / 255; $bb = $B / 255;
    $mx = max($rr, $gg, $bb); $mn = min($rr, $gg, $bb); $d = $mx - $mn; $H = 0;
    if ($d > 0) {
        if ($mx === $rr) $H = fmod(($gg - $bb) / $d, 6);
        elseif ($mx === $gg) $H = ($bb - $rr) / $d + 2;
        else $H = ($rr - $gg) / $d + 4;
        $H = fmod($H * 60 + 360, 360);
    }
    $H = round($H);

    $dir = $orientation === 'vertical' ? 'to top' : 'to right';
    $trackBg = match ($channel) {
        'saturation' => "linear-gradient($dir,hsl($H 0% 50%),hsl($H 100% 50%))",
        'lightness'  => "linear-gradient($dir,#000,hsl($H 100% 50%),#fff)",
        'red'        => "linear-gradient($dir,rgb(0,$G,$B),rgb(255,$G,$B))",
        'green'      => "linear-gradient($dir,rgb($R,0,$B),rgb($R,255,$B))",
        'blue'       => "linear-gradient($dir,rgb($R,$G,0),rgb($R,$G,255))",
        'alpha'      => "linear-gradient($dir,transparent,rgb($R,$G,$B))",
        default      => "linear-gradient($dir,#f00,#ff0,#0f0,#0ff,#00f,#f0f,#f00)",
    };
    [$trackStart, $trackEnd] = match ($channel) {
        'saturation' => ["hsl($H 0% 50%)", "hsl($H 100% 50%)"],
        'lightness' => ['#000', '#fff'],
        'red' => ["rgb(0,$G,$B)", "rgb(255,$G,$B)"],
        'green' => ["rgb($R,0,$B)", "rgb($R,255,$B)"],
        'blue' => ["rgb($R,$G,0)", "rgb($R,$G,255)"],
        'alpha' => ['transparent', "rgb($R,$G,$B)"],
        default => ['#f00', '#f00'],
    };
    // Only the hue slider carries the native-input hex (used inside color-picker).
    $hue = fmod(max(0.0, min(360.0, $value)), 360.0);
    $hc = fn($n) => 0.5 - 0.5 * max(-1, min(fmod($n + $hue / 30, 12) - 3, 9 - fmod($n + $hue / 30, 12), 1));
    $hex = sprintf('#%02x%02x%02x', (int) round($hc(0) * 255), (int) round($hc(8) * 255), (int) round($hc(4) * 255));
    $ratio = ((float) $max - (float) $min) == 0.0 ? 0.0 : ($value - (float) $min) / ((float) $max - (float) $min);
    $thumbStyle = $orientation === 'vertical' ? 'left:50%;top:' . (1 - $ratio) * 100 . '%;translate:-50% -50%' : 'left:' . $ratio * 100 . '%;top:50%;translate:-50% -50%';
    $unit = $channel === 'hue' ? ' degrees' : ($channel === 'saturation' || $channel === 'lightness' || $channel === 'alpha' ? '%' : '');
    $ariaLabel = $label ?? ucfirst($channel);
@endphp
<div {{ $attributes->merge(['class' => 'color-slider']) }} data-ui-color-slider data-ui data-channel="{{ $channel }}" data-value="{{ $value }}" data-initial-value="{{ $value }}" data-min="{{ $min }}" data-max="{{ $max }}" data-step="{{ $step }}" data-orientation="{{ $orientation === 'vertical' ? 'vertical' : 'horizontal' }}" data-disabled="{{ $disabled ? 'true' : 'false' }}" data-readonly="{{ $readOnly ? 'true' : 'false' }}" data-invalid="{{ ($invalid || $error) ? 'true' : 'false' }}" role="slider" tabindex="{{ ($disabled || $readOnly) ? -1 : 0 }}" aria-label="{{ $ariaLabel }}" aria-orientation="{{ $orientation === 'vertical' ? 'vertical' : 'horizontal' }}" aria-valuemin="{{ $min }}" aria-valuemax="{{ $max }}" aria-valuenow="{{ $value }}" aria-valuetext="{{ $ariaLabel }} {{ $value }}{{ $unit }}" @if($disabled) aria-disabled="true" @endif @if($readOnly) aria-readonly="true" @endif @if($invalid || $error) aria-invalid="true" aria-errormessage="{{ $id }}-error" @endif>@if($label)<span data-slot="label">{{ $label }}</span>@endif<output class="color-slider__output">{{ $value }}</output><div class="color-slider__track" data-slider-track style="background:{{ $trackBg }};--track-start-color:{{ $trackStart }};--track-end-color:{{ $trackEnd }}"><span class="color-slider__thumb" data-slider-thumb style="{{ $thumbStyle }}"></span></div>@if($name && $channel === 'hue')<input data-color-native type="color" name="{{ $name }}" value="{{ $hex }}" hidden @disabled($disabled)>@endif</div>@if($name)<span id="{{ $id }}-error" class="field-error" data-field-error="{{ $name }}" role="alert" aria-live="polite">{{ $error }}</span>@endif
