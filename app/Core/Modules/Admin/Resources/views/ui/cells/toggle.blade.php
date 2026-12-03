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
    $ariaLabel = __($on ? ( $onLabel ?? 'def.toggle' ) : ( $offLabel ?? 'def.toggle' ));
@endphp
<span class="flute-field flute-field--switch flute-toggle-cell">
    <input
        type="checkbox"
        class="flute-field__control flute-field__control--switch"
        role="switch"
        aria-label="{{ $ariaLabel }}"
        data-tooltip="{{ $ariaLabel }}"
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
</span>
