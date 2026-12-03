@php
    $full = trim((string) $value);
    $first = mb_strimwidth((string) strtok($full, "\n"), 0, 120, '…');
    // A stack trace or exception class from the plugin says nothing to the owner: name it, keep the text for support.
    $technical = preg_match('/\b[\w.$]*(Exception|Error)\b|^\s*at [\w.$]+\(/m', $full) === 1;
@endphp
@if($full === '')
    <span class="text-muted">—</span>
@elseif($technical)
    <span title="{{ $full }}">{{ __('admin-server.connect.plugin_error') }}</span>
@else
    <span @if($first !== $full) title="{{ $full }}" @endif>{{ $first }}</span>
@endif
