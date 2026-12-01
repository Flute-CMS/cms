@php
    $text = is_scalar($value) ? (string) $value : '';
    $copy = !empty($copy ?? false);
@endphp
@if($text === '')
    <span class="flute-cell-muted">&mdash;</span>
@elseif($copy)
    <code class="flute-cell-code flute-copyable" data-flute-copy="{{ $text }}">{{ $text }}</code>
@else
    <code class="flute-cell-code">{{ $text }}</code>
@endif
