@php
    $src = is_scalar($value) ? (string) $value : '';
@endphp
@if($src === '')
    <span class="flute-cell-muted">&mdash;</span>
@else
    <img class="flute-cell-avatar-frame" src="{{ $src }}" alt="">
@endif
