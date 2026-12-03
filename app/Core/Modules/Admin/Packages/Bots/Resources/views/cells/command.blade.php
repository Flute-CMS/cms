<div class="flute-identity">
    <span class="flute-identity__body">
        <span class="flute-identity__name">
            /{{ $row['name'] }}
            @if($row['staff'])
                <span class="flute-badge flute-badge--muted">{{ __('admin-bots.staff') }}</span>
            @endif
        </span>
        <span class="flute-identity__meta">{{ $row['description'] }}</span>
    </span>
</div>
