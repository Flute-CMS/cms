@php
    $status = (string) ($value ?? '');
    $map = [
        'active'       => ['tone' => 'success', 'icon' => 'sl.linear.check-circle', 'label' => 'admin-theme.status.active'],
        'disabled'     => ['tone' => 'warning', 'icon' => 'sl.linear.pause-circle', 'label' => 'admin-theme.status.inactive'],
        'notinstalled' => ['tone' => 'muted',   'icon' => 'sl.linear.download', 'label' => 'admin-theme.status.not_installed'],
    ];
    $meta = $map[$status] ?? ['tone' => 'muted', 'icon' => 'sl.linear.question-circle', 'label' => 'admin-theme.status.unknown'];
@endphp
<span class="flute-badge flute-badge--{{ $meta['tone'] }}">
    <x-icon :path="$meta['icon']" />
    {{ __($meta['label']) }}
</span>
