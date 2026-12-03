@php($items = is_array($value ?? null) ? $value : [])
@if(empty($items))
    <span class="text-muted">—</span>
@else
    <div class="flute-chips">
        @foreach($items as $item)
            <span class="flute-badge">{{ $item }}</span>
        @endforeach
    </div>
@endif
