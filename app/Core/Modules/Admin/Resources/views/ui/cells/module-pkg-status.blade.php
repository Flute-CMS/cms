@php($row = $row ?? [])
@if(!empty($row['needsAdaptation']))
    <span class="flute-badge flute-badge--warning">{{ __('admin-modules.legacy.status') }}</span>
@elseif(!empty($row['unlicensed']))
    <span class="flute-badge flute-badge--warning">{{ __('admin-modules.licence.status') }}</span>
@elseif(($row['status'] ?? '') === 'notinstalled')
    <span class="flute-badge flute-badge--muted">{{ __('admin-modules.status.not_installed') }}</span>
@else
    @include('admin::ui.cells.toggle', [
        'value' => ($row['status'] ?? '') === 'active',
        'row' => $row,
        'action' => 'toggleModule',
        'onLabel' => 'admin-modules.status.active',
        'offLabel' => 'admin-modules.status.disabled',
        'confirmOn' => $row['dependencyPrompt'] ?? null,
    ])
@endif
