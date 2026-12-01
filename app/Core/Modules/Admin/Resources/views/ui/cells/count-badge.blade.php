@php
    $count = is_numeric($value) ? (int) $value : 0;
@endphp
@if($count > 0)
    <span class="flute-badge flute-badge--primary">{{ $count }}</span>
@else
    <span class="flute-cell-muted">&mdash;</span>
@endif
