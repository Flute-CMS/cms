@php
    $version   = (string) ($value ?? ($row['version'] ?? ''));
    $installed = $row['installedVersion'] ?? null;
@endphp
@if($installed !== null && (string) $installed !== $version)
    <span class="flute-module-version">
        <span class="text-muted">{{ $installed }}</span>
        <x-icon path="sl.linear.arrow-right" />
        <span>{{ $version }}</span>
    </span>
@else
    <span class="flute-module-version">{{ $version }}</span>
@endif
