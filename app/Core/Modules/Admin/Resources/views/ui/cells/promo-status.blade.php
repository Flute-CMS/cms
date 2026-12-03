@php
    $status = (string) ($value ?? 'active');
    $map = [
        'active'   => ['tone' => 'success', 'icon' => 'sl.linear.check-circle', 'label' => 'admin-payment.status.active'],
        'expired'  => ['tone' => 'danger',  'icon' => 'sl.linear.stopwatch', 'label' => 'admin-payment.status.expired'],
        'depleted' => ['tone' => 'muted',   'icon' => 'sl.linear.forbidden-circle', 'label' => 'admin-payment.status.depleted'],
    ];
    $cfg = $map[$status] ?? $map['active'];
@endphp
<span class="flute-badge flute-badge--{{ $cfg['tone'] }}">
    <x-icon :path="$cfg['icon']" />
    {{ __($cfg['label']) }}
</span>
