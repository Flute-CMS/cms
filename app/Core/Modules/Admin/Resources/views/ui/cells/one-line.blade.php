@php
    $text = trim((string) ($value ?? ''));
    $max = isset($max) ? max(8, min(80, (int) $max)) : null;
@endphp
<span class="flute-cell-clip" title="{{ $text }}" @if($max) style="max-width: {{ $max }}ch" @endif>{{ $text }}</span>
