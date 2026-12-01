@php($row = $row ?? [])
@if(!empty($row['fileMissing']))
    <span class="flute-badge flute-badge--warning">{{ __('admin-avatar-frames.status.no_file') }}</span>
@elseif(!empty($value))
    <span class="flute-badge flute-badge--success">{{ __('admin-avatar-frames.status.active') }}</span>
@else
    <span class="flute-badge flute-badge--muted">{{ __('admin-avatar-frames.status.inactive') }}</span>
@endif
