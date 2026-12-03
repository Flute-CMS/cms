@php($href = trim((string) ($value ?? '')))
@if($href === '')
    <span class="text-muted">—</span>
@else
    <a class="flute-link hover-accent" href="{{ $href }}" target="_blank" rel="noopener noreferrer">
        <span>{{ $href }}</span>
        <x-icon path="sl.linear.square-arrow-right-up" />
    </a>
@endif
