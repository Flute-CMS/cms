@if(!empty($value))
    <span class="flute-badge flute-badge--success">{{ __($trueLabel ?? 'def.yes') }}</span>
@else
    <span class="flute-badge flute-badge--muted">{{ __($falseLabel ?? 'def.no') }}</span>
@endif
