{{-- The visible field is text in the site's format, the named hidden field carries the ISO value the server reads;
     without scripts the native control in <noscript> comes later in the form, so its value wins. --}}
@php
    $type = in_array($type ?? 'date', ['date', 'time', 'datetime-local'], true) ? $type : 'date';
    $value = (string) ($value ?? '');
    $name = (string) ($name ?? '');
    $disabled = filter_var($disabled ?? false, FILTER_VALIDATE_BOOLEAN);
    $readOnly = filter_var($readOnly ?? false, FILTER_VALIDATE_BOOLEAN);
    $required = filter_var($required ?? false, FILTER_VALIDATE_BOOLEAN);
    $invalid = filter_var($invalid ?? false, FILTER_VALIDATE_BOOLEAN);
    $datePattern = __('def.date_pattern');
    [$pattern, $placeholder] = match ($type) {
        'time' => ['hh:mm', __('def.time_placeholder')],
        'datetime-local' => [$datePattern . ' hh:mm', __('def.date_placeholder') . ' ' . __('def.time_placeholder')],
        default => [$datePattern, __('def.date_placeholder')],
    };
    $iso = '';
    $display = '';
    if (preg_match('/^(?:(\d{4})-(\d{2})-(\d{2}))?[T ]?(?:(\d{2}):(\d{2}))?/', $value, $m)) {
        $hasDate = ($m[1] ?? '') !== '' && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
        $hasTime = ($m[4] ?? '') !== '' && (int) $m[4] < 24 && (int) $m[5] < 60;
        $date = $hasDate ? str_replace(['dd', 'mm', 'yyyy'], [$m[3], $m[2], $m[1]], $datePattern) : '';
        [$iso, $display] = match (true) {
            $type === 'date' && $hasDate => [$m[1] . '-' . $m[2] . '-' . $m[3], $date],
            $type === 'time' && $hasTime => [$m[4] . ':' . $m[5], $m[4] . ':' . $m[5]],
            $type === 'datetime-local' && $hasDate && $hasTime => [$m[1] . '-' . $m[2] . '-' . $m[3] . 'T' . $m[4] . ':' . $m[5], $date . ' ' . $m[4] . ':' . $m[5]],
            default => ['', ''],
        };
    }
    $message = __($type === 'time' ? 'def.time_invalid' : 'def.date_invalid');
@endphp
<input type="text" inputmode="numeric" autocomplete="off" @if(!empty($inputId)) id="{{ $inputId }}" @endif class="date-input-group__input" data-slot="date-input-group-input" data-date-input="{{ $type }}" data-date-pattern="{{ $pattern }}" data-date-message="{{ $message }}" data-date-range-message="{{ __('def.date_out_of_range') }}" @if($name !== '') data-field="{{ $name }}" @endif value="{{ $display }}" placeholder="{{ $placeholder }}" size="{{ mb_strlen($placeholder) + 1 }}" @if(!empty($inputSlot)) slot="{{ $inputSlot }}" @endif @disabled($disabled) @readonly($readOnly) @if($required) required @endif @if(!empty($min)) min="{{ $min }}" @endif @if(!empty($max)) max="{{ $max }}" @endif @if($invalid) aria-invalid="true" @endif {{ $extra ?? '' }}><input type="hidden" name="{{ $name }}" value="{{ $iso }}" data-date-value @disabled($disabled)><noscript><input type="{{ $type }}" class="date-input-group__input" name="{{ $name }}" value="{{ $iso }}" @disabled($disabled) @readonly($readOnly) @if($required) required @endif @if(!empty($min)) min="{{ $min }}" @endif @if(!empty($max)) max="{{ $max }}" @endif></noscript>
