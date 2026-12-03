@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    /** @var callable $render */
    // A greeting and the way into search. Keep it free of date, icon and lead; a module may put one link above it.
    $id = $component->getId();
    $name = trim((string) $component->getProp('name', ''));

    $hour = (int) date('G');
    $greeting = __(match (true) {
        $hour >= 5 && $hour < 12 => 'admin-home.hero.morning',
        $hour >= 12 && $hour < 18 => 'admin-home.hero.afternoon',
        $hour >= 18 && $hour < 23 => 'admin-home.hero.evening',
        default => 'admin-home.hero.night',
    });
    $title = $name !== '' ? __('admin-home.hero.named', ['greeting' => $greeting, 'name' => $name]) : $greeting;
@endphp
<header class="flute-hero" @if($id) data-flute-component="{{ $id }}" @endif>
    @foreach($component->getChildren() as $child)
        {!! $render($child) !!}
    @endforeach
    <h1 class="flute-hero__title">{{ $title }}</h1>
    <button type="button" class="flute-hero__search fx-glow-line" data-flute-palette-open>
        <x-icon path="sl.linear.magnifer" />
        <span class="flute-hero__search-label">{{ __('admin.shell.top.search') }}</span>
        <span class="flute-hero__search-keys" aria-hidden="true">
            <kbd data-mod-key>Ctrl</kbd>
            <kbd>K</kbd>
        </span>
    </button>
</header>
