@php($items = is_array($value ?? null) ? $value : [])
@if(empty($items))
    <span class="text-muted">—</span>
@else
    <div class="flute-chips">
        @foreach($items as $name)
            <span class="flute-badge flute-badge--muted">{{ $name }}</span>
        @endforeach
    </div>
@endif
