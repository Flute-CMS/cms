@php
    /**
     * One sidebar row for every destination level: the htmx wiring and the active rule live here so they cannot drift.
     * $item             array   navigation item from ProductShell
     * $navLabel         ?string label override (module levels title the row with the section name)
     * $navIcon          ?string icon override
     * $navPinned        ?array  keys the admin pinned (from the `nav-pins` cookie)
     * $navCopy          ?bool   true for the copy shown under "Pinned"
     */
    $rowHref = (string) ( $item['href'] ?? '' );
    $rowAlso = (array) ( $item['also'] ?? [] );
    $rowIcon = (string) ( $navIcon ?? ( $item['icon'] ?? '' ) );
    $rowKey = (string) $item['key'];
    // Resolved once by ProductShell::activeHref() (exact or longest-prefix match).
    $rowActive = ( $shellActiveHref ?? null ) !== null && $shellActiveHref === $rowHref;
    $rowGo = \Flute\Admin\UI\Shell\ShellNavigation::SHORTCUTS[$rowKey] ?? null;
    $rowPinned = in_array($rowKey, $navPinned ?? [], true);
    $rowLabel = $navLabel ?? __($item['label']);
@endphp
<div class="flute-shell__row" data-nav-row="{{ $rowKey }}" @if (!empty($navCopy)) data-nav-copy @endif>
    <a
        class="flute-shell__menu-item {{ $rowActive ? 'is-active' : '' }}"
        href="{{ $rowHref }}"
        data-nav-key="{{ $rowKey }}"
        @if ($rowGo) data-nav-go="{{ $rowGo }}" @endif
        @if ($rowAlso !== []) data-nav-also="{{ implode(',', $rowAlso) }}" @endif
        @if (empty($item['external']))
            hx-get="{{ $rowHref }}"
            hx-target="#screen-container"
            hx-swap="outerHTML show:window:top"
            hx-push-url="true"
        @endif
        @if ($rowActive) aria-current="page" @endif
        aria-keyshortcuts="ArrowRight"
        @if (!empty($item['advanced'])) data-mode="advanced" @endif
    >
        @if ($rowIcon !== '')
            <x-icon :path="$rowIcon" class="flute-shell__menu-icon" />
        @endif
        <span class="flute-shell__menu-label">{{ $rowLabel }}</span>
        @if (!empty($item['external']))
            <span class="flute-shell__count flute-shell__external" role="img" aria-label="{{ __('admin.shell.nav.on_site') }}" data-tooltip="{{ __('admin.shell.nav.on_site') }}"><x-icon path="sl.linear.arrow-right-up" /></span>
        @endif
        @if (( $item['count'] ?? null ) !== null)
            <span class="flute-shell__count {{ !empty($item['hot']) ? 'is-hot' : '' }}">{{ $item['count'] }}</span>
        @endif
    </a>
    <button
        type="button"
        class="flute-shell__pin {{ $rowPinned ? 'is-pinned' : '' }}"
        data-nav-pin="{{ $rowKey }}"
        tabindex="-1"
        data-label-pin="{{ __('admin.shell.nav.pin') }}"
        data-label-unpin="{{ __('admin.shell.nav.unpin') }}"
        aria-pressed="{{ $rowPinned ? 'true' : 'false' }}"
        aria-label="{{ $rowPinned ? __('admin.shell.nav.unpin') : __('admin.shell.nav.pin') }}: {{ $rowLabel }}"
        data-tooltip="{{ $rowPinned ? __('admin.shell.nav.unpin') : __('admin.shell.nav.pin') }}"
    >
        <x-icon path="sl.linear.pin" />
    </button>
</div>
