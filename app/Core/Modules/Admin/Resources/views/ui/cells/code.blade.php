@php
    $text = is_scalar($value) ? (string) $value : '';
    $copy = !empty($copy ?? false);
    $max = isset($max) ? max(8, min(80, (int) $max)) : null;
    $clip = $max ? 'flute-cell-clip' : '';
@endphp
@if($text === '')
    <span class="flute-cell-muted">&mdash;</span>
@elseif($copy)
    <code class="flute-cell-code flute-copyable {{ $clip }}" data-flute-copy="{{ $text }}" data-tooltip="{{ $max ? $text : __('def.copy') }}" @if($max) style="max-width: {{ $max }}ch" @endif>{{ $text }}</code>
@else
    <code class="flute-cell-code {{ $clip }}" @if($max) title="{{ $text }}" style="max-width: {{ $max }}ch" @endif>{{ $text }}</code>
@endif
