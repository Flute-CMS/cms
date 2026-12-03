@php
    /** @var list<string> $steps @var ?string $href @var ?string $label */
@endphp
<div class="flute-provider-guide">
    <ol class="flute-provider-guide__steps">
        @foreach($steps as $step)
            <li>{{ $step }}</li>
        @endforeach
    </ol>
    @if(!empty($href))
        <a class="flute-ui-button flute-ui-button--secondary flute-ui-button--small" href="{{ $href }}" target="_blank" rel="noopener noreferrer">
            <x-icon path="sl.linear.square-arrow-right-up" />
            <span class="flute-ui-button__label">{{ $label }}</span>
        </a>
    @endif
</div>
