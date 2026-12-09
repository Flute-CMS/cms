@php
    /** @var mixed $value */
    /** @var array<string, mixed> $row */
    // Same switch chrome as form fields, so tables and forms share one control.
    $on = filter_var($value, FILTER_VALIDATE_BOOLEAN);
    $actionName = $action ?? null;
    $rowId = $row['id'] ?? null;
    $lockedRow = isset($lockedKey) ? (bool) ( $row[$lockedKey] ?? false ) : false;
    $inert = $actionName === null || $rowId === null || $lockedRow;
    $confirmText = $on ? ( $confirmOff ?? null ) : ( $confirmOn ?? null );
    $ariaLabel = __($on ? ( $onLabel ?? 'def.toggle' ) : ( $offLabel ?? 'def.toggle' ), $labelParams ?? []);
    // A disabled control gets no hover, so the reason it is locked sits on the wrapper.
    $lockedTip = $lockedRow && isset($lockedLabel) ? __($lockedLabel) : null;
@endphp
<label class="flute-field flute-field--switch flute-toggle-cell" @if($lockedTip) data-tooltip="{{ $lockedTip }}" @endif>
    <input
        type="checkbox"
        class="flute-field__control flute-field__control--switch"
        role="switch"
        aria-label="{{ $lockedTip ?? $ariaLabel }}"
        @unless($lockedTip) data-tooltip="{{ $ariaLabel }}" @endunless
        @if($on) checked @endif
        @if($inert)
            disabled
        @else
            data-flute-action="{{ $actionName }}"
            data-row-id="{{ $rowId }}"
            @if($confirmText !== null)
                data-confirm="{{ __($confirmText) }}"
            @endif
        @endif
    >
    @if($lockedTip)<x-icon path="sl.linear.lock" class="flute-toggle-cell__lock" aria-hidden="true" />@endif
</label>
