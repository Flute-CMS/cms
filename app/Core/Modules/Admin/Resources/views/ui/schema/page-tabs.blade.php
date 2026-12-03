@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    $tabs = (array) $component->getProp('tabs', []);
    $current = request()->getPathInfo();
@endphp
<nav
    class="flute-list-tabs flute-page-tabs"
    aria-label="{{ __('admin.tabs.sections') }}"
    @if($component->getId()) data-flute-component="{{ $component->getId() }}" @endif
>
    @include('admin::ui.schema.partials.strip-step', ['dir' => 'prev'])
    <div class="flute-list-tabs__scroll">
    @foreach($tabs as $tab)
        @php
            $href = (string) ($tab['href'] ?? '#');
            // `exact` for a tab whose URL is a prefix of a sibling's (/x vs /x/y): under its address it stays
            // active only where no sibling is, so a record page (/x/5) still shows the list it belongs to.
            $under = str_starts_with($current, $href . '/');
            $claimed = !empty($tab['exact']) && array_filter($tabs, static fn(array $other): bool =>
                (string) ($other['href'] ?? '') !== $href
                && ($current === ($other['href'] ?? '') || str_starts_with($current, ($other['href'] ?? '#') . '/')));
            $active = $current === $href || ($under && !$claimed);
            $url = url($href) . (empty($tab['query']) ? '' : '?' . http_build_query((array) $tab['query']));
        @endphp
        <a
            class="flute-list-tabs__tab @if($active) is-active @endif"
            href="{{ $url }}"
            hx-get="{{ $url }}"
            hx-target="#screen-container"
            hx-swap="outerHTML show:window:top"
            hx-push-url="true"
            @if($active) aria-current="page" @endif
        >
            <span>{{ __((string) ($tab['label'] ?? '')) }}</span>
            @if($active)<span class="flute-list-tabs__ink" aria-hidden="true"></span>@endif
        </a>
    @endforeach
    </div>
    @include('admin::ui.schema.partials.strip-step', ['dir' => 'next'])
</nav>
