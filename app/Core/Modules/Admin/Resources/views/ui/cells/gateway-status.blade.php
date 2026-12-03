@if(!empty($value) && !empty($row['noCurrency']))
    <span class="flute-badge flute-badge--muted">
        <x-icon path="sl.linear.eye-closed" />
        {{ __('admin-payment.status.no_currency') }}
    </span>
@elseif(!empty($value))
    <span class="flute-badge flute-badge--success">
        <x-icon path="sl.linear.check-circle" />
        {{ __($onLabel ?? 'admin-payment.status.active') }}
    </span>
@else
    <span class="flute-badge flute-badge--muted">
        <x-icon path="sl.linear.power" />
        {{ __($offLabel ?? 'admin-payment.status.inactive') }}
    </span>
@endif
