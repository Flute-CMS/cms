{{-- A mouse-only shortcut: the keyboard reaches every tab by focus, which scrolls it into view. --}}
<button type="button" class="flute-list-tabs__step flute-list-tabs__step--{{ $dir }}" data-flute-strip-step="{{ $dir }}" tabindex="-1" aria-hidden="true">
    <x-icon path="sl.linear.alt-arrow-{{ $dir === 'prev' ? 'left' : 'right' }}" />
</button>
