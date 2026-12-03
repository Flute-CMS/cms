@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    $icons = array_filter((array) $component->getProp('icons', []), 'is_string');
@endphp
<a class="flute-hero__pill" href="{{ url((string) $component->getProp('href', '')) }}" data-flute-component="{{ $component->getId() }}">
    <span class="flute-hero__pill-label">{{ __((string) $component->getProp('label', '')) }}</span>
    @if ($icons !== [])
        <span class="flute-hero__pill-icons" aria-hidden="true">
            @foreach ($icons as $icon)
                <x-icon :path="$icon" />
            @endforeach
        </span>
    @endif
    <x-icon path="sl.linear.alt-arrow-right" class="flute-hero__pill-go" />
</a>
