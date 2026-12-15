@php
    /** @var array<string, mixed> $row */
    $tone = ['ok' => 'success', 'warn' => 'warning', 'fail' => 'danger'];
    $health = array_filter((array) ($value ?? []));
@endphp
@if($health === [])
    <span class="text-muted">—</span>
@else
    <span class="flute-sv-badges">
        @foreach($health as $kind => $status)
            @php
                $label = $kind === 'link' && $status === 'warn'
                    ? __('admin-server.integrations.badge.link_waiting')
                    : __('admin-server.integrations.badge.' . $kind) . ' · ' . __('admin-server.integrations.badge.' . $status);
            @endphp
            <span class="flute-sv-badge flute-sv-badge--{{ $tone[$status] ?? 'muted' }}" data-tooltip="{{ $label }}" aria-label="{{ $label }}" role="img">
                <span class="flute-dot flute-dot--{{ $tone[$status] ?? 'muted' }}"></span>
                <span aria-hidden="true">{{ __('admin-server.integrations.badge.short.' . $kind) }}</span>
            </span>
        @endforeach
    </span>
@endif
