@php($items = is_array($value ?? null) ? $value : [])
@if(empty($items))
    <span class="text-muted">—</span>
@else
    <div class="flute-chips">
        @foreach($items as $item)
            @if(is_array($item))
                <span class="flute-badge" @if(!empty($item['tooltip'])) data-tooltip="{{ $item['tooltip'] }}" @endif>{{ $item['label'] ?? '' }}</span>
            @else
                <span class="flute-badge">{{ $item }}</span>
            @endif
        @endforeach
    </div>
@endif
