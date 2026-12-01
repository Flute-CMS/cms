@php
    /** @var array<string, mixed> $row */
    $tone = ['ok' => 'success', 'warn' => 'warning', 'fail' => 'danger'];
    $icons = ['link' => 'sl.linear.plug-circle', 'db' => 'sl.linear.database', 'panel' => 'sl.linear.server-square'];
    $health = array_filter((array) ($value ?? []));
@endphp
@if($health === [])
    <span class="text-muted">—</span>
@else
    <span class="flute-sv-badges">
        @foreach($health as $kind => $status)
            @php
                $label = __('admin-server.integrations.badge.' . $kind) . ' · ' . __('admin-server.integrations.badge.' . $status);
            @endphp
            <span class="flute-sv-badge" data-tooltip="{{ $label }}" aria-label="{{ $label }}" role="img">
                <x-icon :path="$icons[$kind]" />
                <span class="flute-dot flute-dot--{{ $tone[$status] ?? 'muted' }}"></span>
            </span>
        @endforeach
    </span>
@endif
