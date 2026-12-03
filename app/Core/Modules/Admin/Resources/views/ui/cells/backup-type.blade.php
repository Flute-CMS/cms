@php
    $type = is_scalar($value ?? null) ? (string) $value : '';
    $isDir = !empty($row['is_directory'] ?? false);
    $variants = [
        'module'   => 'primary',
        'theme'    => 'info',
        'modules'  => 'success',
        'themes'   => 'warning',
        'cms'      => 'danger',
        'full'     => 'accent',
        'vendor'   => 'accent',
        'composer' => 'warning',
    ];
    $variant = $variants[$type] ?? 'muted';
    $label = $type === '' ? __('def.unknown') : __('admin-backup.types.' . $type);
@endphp
<span class="flute-badge flute-badge--{{ $variant }}">
    @if($isDir)<x-icon class="me-1" path="sl.linear.folder" />@endif
    {{ $label }}
</span>
