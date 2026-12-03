@php
    // Per-admin sidebar state lives in cookies so the first paint is already right
    // (no groups snapping shut, no pinned rows popping in after JS):
    //   nav-pins   = item keys, in pin order
    //   nav-groups = "key:1,key:0" — sections the admin opened/closed by hand
    $navCookie = static function (string $key): string {
        try {
            return (string) cookie()->get($key, '');
        } catch (\Throwable) {
            return '';
        }
    };
    $navPinned = array_values(array_filter(
        explode(',', $navCookie('nav-pins')),
        static fn (string $k): bool => preg_match('/^[\w.-]{1,64}$/', $k) === 1,
    ));
    $navGroupState = [];
    foreach (explode(',', $navCookie('nav-groups')) as $pair) {
        [$gk, $gv] = array_pad(explode(':', $pair, 2), 2, '');
        if ($gk !== '' && ($gv === '0' || $gv === '1')) {
            $navGroupState[$gk] = $gv === '1';
        }
    }

    $navByKey = [];
    foreach ($shellGroups as $g) {
        foreach ($g['items'] as $it) {
            $navByKey[$it['key']] ??= $it;
        }
    }
    $navPinnedItems = array_values(array_filter(array_map(static fn (string $k) => $navByKey[$k] ?? null, $navPinned)));
@endphp
            <aside id="shell-nav" class="flute-shell__nav" aria-label="{{ __('admin.shell.nav.label') }}">
              <div class="flute-shell__navhead">
                <div class="flute-shell__popwrap flute-shell__brandwrap">
                    <button
                        type="button"
                        class="flute-shell__navbrand"
                        data-shell-pop-toggle="site"
                        aria-haspopup="true"
                        aria-expanded="false"
                    >
                        <img class="flute-shell__logo-img" src="@asset($shellLogo)" alt="">
                        <span class="flute-shell__acct-email">{{ $shellBrand }}</span>
                        <x-icon path="sl.linear.sort-vertical" class="flute-shell__brand-chev" />
                    </button>
                    <div class="flute-shell__pop flute-shell__sitemenu" data-shell-pop="site" hidden>
                        <div class="flute-shell__pop-menu">
                            <a class="flute-shell__pop-item" href="{{ url('/') }}" target="_blank" rel="noopener">
                                <x-icon path="sl.linear.global" />
                                <span>{{ __('admin.shell.nav.open_site') }}</span>
                                <x-icon path="sl.linear.square-arrow-right-up" class="flute-shell__pop-item-out" />
                            </a>
                            @if ($shellCan('admin.system'))
                                <a class="flute-shell__pop-item" href="{{ url('/admin/main-settings') }}" hx-get="{{ url('/admin/main-settings') }}" hx-target="#screen-container" hx-swap="outerHTML show:window:top" hx-push-url="true">
                                    <x-icon path="sl.linear.settings" />
                                    <span>{{ __('admin.shell.nav.site_settings') }}</span>
                                </a>
                            @endif
                            @if ($shellCan('admin.boss'))
                                <a class="flute-shell__pop-item" href="{{ url('/admin/update') }}" hx-get="{{ url('/admin/update') }}" hx-target="#screen-container" hx-swap="outerHTML show:window:top" hx-push-url="true">
                                    <x-icon path="sl.linear.refresh-circle" />
                                    <span>{{ __('admin.shell.nav.update') }}</span>
                                </a>
                                <a class="flute-shell__pop-item" href="{{ url('/admin/about-system') }}" hx-get="{{ url('/admin/about-system') }}" hx-target="#screen-container" hx-swap="outerHTML show:window:top" hx-push-url="true">
                                    <x-icon path="sl.linear.info-circle" />
                                    <span>{{ __('admin.shell.nav.about') }}</span>
                                </a>
                            @endif
                        </div>
                    </div>
                </div>
                <button
                    type="button"
                    class="flute-shell__tsearch"
                    data-flute-palette-open
                    aria-label="{{ __('admin.shell.top.search') }}"
                >
                    <x-icon path="sl.linear.magnifer" class="flute-shell__tsearch-icon" />
                    <span class="flute-shell__tsearch-label">{{ __('admin.shell.top.search') }}</span>
                    <span class="flute-shell__tsearch-keys" aria-hidden="true">
                        <kbd class="flute-shell__tsearch-kbd" data-mod-key>Ctrl</kbd>
                        <kbd class="flute-shell__tsearch-kbd">K</kbd>
                    </span>
                </button>
              </div>
              <div class="flute-shell__nav-stack" data-nav-stack data-nav-pane="{{ $navPane }}">
                <nav class="flute-shell__menu" data-pane="root" @if ($navPane !== 'root') hidden @endif>
                    {{-- Pinned: hidden while empty; rows are copies, the original stays in its section. --}}
                    <div class="flute-shell__group flute-shell__group--pinned" data-nav-pinned @if ($navPinnedItems === []) hidden @endif>
                        <div class="flute-shell__group-label"><span>{{ __('admin.shell.nav.pinned') }}</span></div>
                        @foreach ($navPinnedItems as $item)
                            @include('admin-ui::shell.nav-item', ['item' => $item, 'navCopy' => true])
                        @endforeach
                    </div>

                    @foreach ($coreGroups as $group)
                        @php
                            // A section holding the current screen opens no matter what
                            // it (or the admin's stored choice) says.
                            $groupActive = false;
                            foreach ($group['items'] as $probeItem) {
                                if (($shellActiveHref ?? null) !== null && ($probeItem['href'] ?? null) === $shellActiveHref) {
                                    $groupActive = true;

                                    break;
                                }
                            }
                            $groupOpen = $groupActive || ($navGroupState[$group['key']] ?? empty($group['collapsed']));
                        @endphp
                        @if ($group['key'] === 'home')
                            <div class="flute-shell__group">
                                @foreach ($group['items'] as $item)
                                    @include('admin-ui::shell.nav-item', ['item' => $item])
                                @endforeach
                            </div>
                        @else
                            <details class="flute-shell__group" data-nav-group="{{ $group['key'] }}" @if ($groupOpen) open @endif>
                                <summary class="flute-shell__group-label">
                                    <span>{{ __($group['label']) }}</span>
                                    <x-icon path="sl.linear.alt-arrow-down" class="flute-shell__group-chev" />
                                </summary>
                                @foreach ($group['items'] as $item)
                                    @include('admin-ui::shell.nav-item', ['item' => $item])
                                @endforeach
                            </details>
                        @endif
                    @endforeach

                    @if ($moduleGroups !== [])
                        <div class="flute-shell__group flute-shell__group--modules">
                            <button type="button" class="flute-shell__menu-item flute-shell__drill" data-nav-to="modules">
                                <x-icon path="sl.linear.widget-4" class="flute-shell__menu-icon" />
                                <span class="flute-shell__menu-label">{{ __('admin.shell.nav.modules') }}</span>
                                <span class="flute-shell__count">{{ count($moduleGroups) }}</span>
                                <x-icon path="sl.linear.alt-arrow-right" class="flute-shell__drill-chev" />
                            </button>
                        </div>
                    @endif
                </nav>

                @if ($moduleGroups !== [])
                    <nav class="flute-shell__menu" data-pane="modules" @if ($navPane !== 'modules') hidden @endif>
                        <button type="button" class="flute-shell__nav-back" data-nav-to="root">
                            <x-icon path="sl.linear.alt-arrow-left" class="flute-shell__back-chev" />
                            <span>{{ __('admin.shell.nav.label') }}</span>
                        </button>
                        <div class="flute-shell__group">
                            <div class="flute-shell__group-label">{{ __('admin.shell.nav.modules') }}</div>

                            @foreach ($moduleGroups as $group)
                                @if (count($group['items']) === 1)
                                    @include('admin-ui::shell.nav-item', [
                                        'item' => $group['items'][0],
                                        'navLabel' => __($group['label']),
                                        'navIcon' => $group['icon'] ?? 'sl.linear.widget',
                                    ])
                                @else
                                    <button type="button" class="flute-shell__menu-item flute-shell__drill" data-nav-to="{{ $group['key'] }}">
                                        <x-icon :path="$group['icon'] ?? 'sl.linear.widget'" class="flute-shell__menu-icon" />
                                        <span class="flute-shell__menu-label">{{ __($group['label']) }}</span>
                                        <x-icon path="sl.linear.alt-arrow-right" class="flute-shell__drill-chev" />
                                    </button>
                                @endif
                            @endforeach
                        </div>
                    </nav>

                    @foreach ($moduleGroups as $group)
                        @continue(count($group['items']) === 1)
                        <nav class="flute-shell__menu" data-pane="{{ $group['key'] }}" @if ($navPane !== $group['key']) hidden @endif>
                            <button type="button" class="flute-shell__nav-back" data-nav-to="modules">
                                <x-icon path="sl.linear.alt-arrow-left" class="flute-shell__back-chev" />
                                <span>{{ __('admin.shell.nav.modules') }}</span>
                            </button>
                            <div class="flute-shell__group">
                                <div class="flute-shell__group-label">{{ __($group['label']) }}</div>

                                @foreach ($group['items'] as $item)
                                    @include('admin-ui::shell.nav-item', ['item' => $item])
                                @endforeach
                            </div>
                        </nav>
                    @endforeach
                @endif
              </div>
              @include('admin-ui::shell.partials.setup-dock', ['setup' => $shellOnboarding['setup'] ?? null, 'update' => $shellOnboarding['update'] ?? null])
              @include('admin-ui::shell.partials.nav-account')
            </aside>
