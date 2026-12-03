@php($text = trim((string) ($value ?? '')))
@if($text === '')
    <span class="text-muted">{{ __($emptyLabel ?? 'def.never') }}</span>
@else
    <span style="white-space: nowrap">{{ $text }}</span>
@endif
