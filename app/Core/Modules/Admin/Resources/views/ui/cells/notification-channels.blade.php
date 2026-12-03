@php($items = is_array($value ?? null) ? $value : [])
@if(empty($items))
    <span class="text-muted">—</span>
@else
    <div class="flute-chips">
        @foreach($items as $channel)
            <span class="flute-badge flute-badge--neutral" title="{{ $channel['label'] ?? '' }}">
                <x-icon :path="$channel['icon'] ?? 'sl.linear.bell'" />
                {{ $channel['label'] ?? '' }}
            </span>
        @endforeach
    </div>
@endif
