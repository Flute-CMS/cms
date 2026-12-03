@php
    $row = $row ?? [];
    $status = (string) ($value ?? 'available');
    $needsUpdate = !empty($row['needsUpdate']);
    if ($needsUpdate) {
        $tone = 'warning';
        $label = 'admin-marketplace.status.update_available';
        $icon = 'sl.linear.refresh-circle';
    } else {
        [$tone, $label, $icon] = match ($status) {
            'active'       => ['success', 'admin-marketplace.status.active', 'sl.linear.check-circle'],
            'disabled'     => ['muted', 'admin-marketplace.status.disabled', 'sl.linear.pause-circle'],
            'installed'    => ['info', 'admin-marketplace.status.installed', 'sl.linear.box'],
            default        => ['neutral', 'admin-marketplace.status.available', 'sl.linear.cloud-download'],
        };
    }
@endphp
<span class="flute-badge flute-badge--{{ $tone }}">
    <x-icon :path="$icon" />
    {{ __($label) }}
</span>
