@php
    $version   = (string) ($value ?? ($row['version'] ?? ''));
    $installed = $row['installedVersion'] ?? null;
@endphp
@if($installed !== null && (string) $installed !== $version)
    <span class="flute-module-version">
        <code class="text-muted">{{ $installed }}</code>
        <x-icon path="sl.linear.arrow-right" />
        <code>{{ $version }}</code>
    </span>
@else
    <code>{{ $version }}</code>
@endif
