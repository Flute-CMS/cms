@php
    /** @var array<string, mixed> $row */
    $isActive = !empty($row['isActive']);
    $masked = (string) ($row['masked'] ?? '');
    $scopes = (int) ($row['scopes'] ?? 0);
    $permissions = (int) ($row['permissions'] ?? 0);
    $lastUsed = (string) ($row['lastUsedAt'] ?? '');
@endphp
<article class="ak-row @if(!$isActive) is-off @endif">
    <span class="ak-row__dot" aria-hidden="true"></span>

    <div class="ak-row__id">
        <div class="ak-row__name">
            <span class="ak-row__title">{{ $row['name'] }}</span>
            @if(!$isActive)
                <span class="ak-row__state">{{ __('admin-apikey.status.disabled') }}</span>
            @endif
        </div>
        <div class="ak-row__meta">
            <span class="ak-row__key">{{ $masked }}</span>
            <span class="ak-row__sep" aria-hidden="true">·</span>
            <span>{{ __('admin-apikey.row.created', ['date' => $row['createdAt'] ?: '—']) }}</span>
            <span class="ak-row__sep" aria-hidden="true">·</span>
            <span @class(['ak-row__never' => $lastUsed === ''])>
                {{ $lastUsed !== ''
                    ? __('admin-apikey.row.last_used', ['date' => $lastUsed])
                    : __('admin-apikey.row.never_used') }}
            </span>
        </div>
    </div>

    <div class="ak-row__grants">
        @if($scopes > 0)
            <span class="ak-grant">
                <x-icon path="sl.linear.shield-check" />
                {{ __('admin-apikey.row.scopes', ['count' => $scopes]) }}
            </span>
        @else
            <span class="ak-grant ak-grant--muted">{{ __('admin-apikey.row.no_scopes') }}</span>
        @endif
        @if($permissions > 0)
            <span class="ak-grant ak-grant--muted">{{ __('admin-apikey.row.legacy', ['count' => $permissions]) }}</span>
        @endif
    </div>

    <div class="ak-row__actions">
        @include('admin::ui.cells.toggle', [
            'value' => $isActive,
            'row' => $row,
            'action' => 'toggleApiKey',
            'onLabel' => 'admin-apikey.status.active',
            'offLabel' => 'admin-apikey.status.disabled',
            'confirmOff' => 'admin-apikey.confirms.disable_key',
        ])

        <button
            type="button"
            class="ak-iconbtn"
            data-flute-action="regenerateApiKey"
            data-row-id="{{ $row['id'] }}"
            data-confirm="{{ __('admin-apikey.confirms.regenerate_key') }}"
            data-tooltip="{{ __('admin-apikey.buttons.regenerate') }}"
            aria-label="{{ __('admin-apikey.buttons.regenerate') }}"
        >
            <x-icon path="sl.linear.refresh" />
        </button>

        <button
            type="button"
            class="ak-iconbtn ak-iconbtn--danger"
            data-flute-action="deleteApiKey"
            data-row-id="{{ $row['id'] }}"
            data-confirm="{{ __('admin-apikey.confirms.delete_key') }}"
            data-tooltip="{{ __('admin-apikey.buttons.delete') }}"
            aria-label="{{ __('admin-apikey.buttons.delete') }}"
        >
            <x-icon path="sl.linear.trash-bin-trash" />
        </button>
    </div>
</article>
