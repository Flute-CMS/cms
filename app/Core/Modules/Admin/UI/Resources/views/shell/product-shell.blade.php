@php
    use Flute\Admin\UI\Shell\ProductShell;

    /**
     * Product Shell — the real /admin chrome, ported 1:1 from concept.html.
     *
     * Always on: this is the one chrome of the core admin panel. Legacy module
     * Screens (frozen Platform compat) keep the old admin::app wrap until they
     * are migrated.
     *
     * Optional view data:
     *   $shellTheme      string  'light'|'dark' — pins the theme; omit for OS auto.
     *   $shellContent    string  pre-rendered page schema HTML for the main region.
     *   $shellActivePath string  current path used to mark the active nav item.
     *   $shellUserEmail  string  account label shown in the top bar.
     *   $shellCan        callable(string):bool permission probe for nav gating.
     *   $shellBadges     array<string, array{count: ?int, hot?: bool}> nav badges.
     */
@endphp
@php
        $themeAttr = isset($shellTheme) && in_array($shellTheme, ['light', 'dark'], true)
            ? $shellTheme
            : null;

        // Persist the user's choice across full navigations: when the theme is not
        // pinned by the caller, fall back to the `theme` cookie written by the
        // toggle so first paint matches the stored preference (not the OS default).
        if ($themeAttr === null) {
            try {
                $cookieTheme = request()->cookies->get('theme');
            } catch (\Throwable) {
                $cookieTheme = null;
            }
            if (in_array($cookieTheme, ['light', 'dark'], true)) {
                $themeAttr = $cookieTheme;
            }
        }

        $shellCan = (isset($shellCan) && is_callable($shellCan)) ? $shellCan : static fn (string $cap): bool => true;

        // Core IA + surface contributions + legacy module sections, permission
        // filtered — same source the palette and search read.
        $shellGroups = ProductShell::navigationTree($shellCan);

        if (isset($shellBadges) && is_array($shellBadges)) {
            $shellGroups = ProductShell::withCounts($shellGroups, $shellBadges);
        }

        $shellActivePath = isset($shellActivePath) && is_string($shellActivePath)
            ? $shellActivePath
            : (function (): ?string {
                try {
                    $query = (string) request()->getQueryString();

                    return '/' . ltrim((string) request()->getPathInfo(), '/') . ( $query !== '' ? '?' . $query : '' );
                } catch (\Throwable) {
                    return null;
                }
            })();

        $shellBrand = (string) config('app.name', 'Flute');
        $shellUserEmail = isset($shellUserEmail) && is_string($shellUserEmail) ? $shellUserEmail : $shellBrand;
        $shellLogo = (string) config('app.logo', '') ?: 'assets/img/logo.svg';

        // Appearance cookies shared with the legacy chrome (customizer popover).
        $shellCookie = static function (string $key, string $default, array $allowed): string {
            try {
                $value = (string) cookie()->get($key, $default);
            } catch (\Throwable) {
                $value = $default;
            }

            return in_array($value, $allowed, true) ? $value : $default;
        };
        $shellScheme = $shellCookie('color-scheme', 'default', ['default', 'ember', 'amber', 'sage', 'ocean', 'mauve', 'ruby']);
        $shellWidth = $shellCookie('container-width', 'normal', ['normal', 'wide']);
        $shellScale = $shellCookie('ui-scale', 'normal', ['compact', 'normal', 'large']);
        $shellMotion = $shellCookie('reduced-motion', 'false', ['true', 'false']);
        // Desktop rail state is server-rendered from its cookie, so a collapsed
        // sidebar is collapsed on the first frame instead of snapping after JS.
        $navCollapsed = $shellCookie('nav-collapsed', '0', ['0', '1']) === '1';

        // "Where am I" for the top bar, resolved here so the crumb is painted with
        // the page instead of being filled in by script after first paint.
        // One decision for every "active" consumer below (rows, open section, crumb).
        $shellActiveHref = \Flute\Admin\UI\Shell\ProductShell::activeHref($shellGroups, $shellActivePath);
        $shellCrumbs = \Flute\Admin\UI\Shell\ShellCrumbs::trail($shellGroups, $shellActivePath, $crumbRecord ?? null, isset($title) ? (string) $title : null, $crumbParent ?? null);

        // The assistant is a deliberate grant (admin.ai / admin.boss), not part
        // of general admin access. Without it the entry point is not rendered
        // at all — /admin/ai enforces it server-side too.
        try {
            $shellCanAi = ai()->assistant();
        } catch (\Throwable) {
            $shellCanAi = false;
        }

        // Transcript cards and composer autocomplete rows are built in JS, so
        // their icons ship as SVG markup rather than as an <x-icon> path. One
        // bank: every card in the run uses the same leading icon for a type and
        // the same mark for a state.
        $aiMenuIcons = [];
        $aiCardIcons = [];

        if ($shellCanAi) {
            $aiIcons = app(\Flute\Core\Modules\Icons\Services\IconFinder::class);

            foreach ([
                'plan' => 'lu.list-checks',
                'sql' => 'lu.database',
                'perf' => 'lu.gauge',
                'logs' => 'lu.scroll-text',
                'module' => 'lu.package',
                'mention' => 'lu.at-sign',
            ] as $iconKey => $iconPath) {
                $aiMenuIcons[$iconKey] = (string) $aiIcons->loadFile($iconPath);
            }

            $aiCardIcons = \Flute\Admin\UI\Shell\AiKitConfig::cardIcons();
        }

        // Bell badge on first paint — a COUNT, not the feed: the list itself is
        // fetched (and the alert scan runs) only when the poll or the popover asks.
        try {
            $shellUnread = notification()->countUnread();
        } catch (\Throwable) {
            $shellUnread = 0;
        }

        // Mini-profile identity (guarded: shell renders in logic-only tests too).
        try {
            $shellAccount = user()->getCurrentUser();
        } catch (\Throwable) {
            $shellAccount = null;
        }

        // The announcement to show now (welcome, what's new, page intro) + the "Get started" dock.
        try {
            $shellOnboarding = app(\Flute\Admin\UI\Onboarding\ShellOnboarding::class)
                ->build('/' . ltrim((string) request()->getPathInfo(), '/'), $shellCan, $shellAccount);
        } catch (\Throwable) {
            $shellOnboarding = ['announce' => null, 'setup' => null, 'update' => null, 'release' => null];
        }
    @endphp
    <style>{!! file_get_contents(ProductShell::tokensStylesheetPath()) !!}</style>
    <div
        class="flute-ui flute-shell flute-shell--booting"
        data-flute-ui
        @if ($themeAttr) data-theme="{{ $themeAttr }}" @endif
        @if ($shellScheme !== 'default') data-color-scheme="{{ $shellScheme }}" @endif
        @if ($shellWidth !== 'normal') data-container-width="{{ $shellWidth }}" @endif
        @if ($shellScale !== 'normal') data-ui-scale="{{ $shellScale }}" @endif
        @if ($shellMotion === 'true') data-reduced-motion="true" @endif
        @if ($navCollapsed) data-nav-collapsed="true" @endif
    >
        <a class="flute-shell__skip" href="#admin-content">{{ __('def.skip_to_content') }}</a>
        <div id="shell-progress" class="flute-shell__progress" aria-hidden="true"><div class="flute-shell__progress-bar"></div></div>

        <div class="flute-shell__body">
            @php
                $coreGroups = array_values(array_filter($shellGroups, static fn (array $g): bool => !str_starts_with($g['key'], 'module-')));
                $moduleGroups = array_values(array_filter($shellGroups, static fn (array $g): bool => str_starts_with($g['key'], 'module-')));

                // Opening level: the module's own level when the current screen belongs to
                // a module, the root otherwise.
                $navPane = 'root';
                foreach ($moduleGroups as $probeGroup) {
                    foreach ($probeGroup['items'] as $probe) {
                        if ($shellActiveHref !== null && $probe['href'] === $shellActiveHref) {
                            $navPane = count($probeGroup['items']) > 1 ? $probeGroup['key'] : 'modules';

                            break 2;
                        }
                    }
                }
            @endphp
            <div class="flute-shell__nav-scrim" data-nav-scrim aria-hidden="true"></div>
    @include('admin-ui::shell.partials.nav')

            <main id="admin-content" class="flute-shell__main" tabindex="-1">
                <div class="flute-shell__aura" id="flute-shell-aura" data-shell-aura data-hr-keep data-src="{{ asset('assets/js/libs/paper-shaders.js') }}" aria-hidden="true"></div>
        @include('admin-ui::shell.partials.topbar')
                <div class="flute-shell__wrap">
                    @include('admin-ui::shell.partials.platform-key')
                    @include('admin-ui::shell.partials.module-licence')
                    {{-- htmx history restore (Back/Forward, historyCacheSize 0) fetches the
                         URL with HX-Request, gets the chrome-less page fragment and swaps it
                         into this element — without it the fragment replaced <body>. --}}
                    <div class="flute-shell__page" hx-history-elt>
                    @if (!empty($shellRawContent))
                        {{-- Mount legacy screen here so @push('scripts') reaches chrome. --}}
                        @if (!empty($shellScreenId))
                            <script @nonce>if (window.Yoyo) { Yoyo.url = {!! json_encode((string) url($shellScreenSlug ?? '')) !!}; }</script>
                            @yoyo($shellScreenId, ['slug' => $shellScreenSlug ?? ''])
                        @else
                            {!! $shellContent ?? '' !!}
                        @endif
                    @else
                        <div id="screen-container" class="flute-ui-page">
                            {!! $shellContent ?? '' !!}
                            @if ($shellOnboarding['announce'])
                                @include('admin-ui::shell.partials.announce', ['announce' => $shellOnboarding['announce']])
                            @endif
                            <div id="modals-container">@stack('modals-container')</div>
                        </div>
                    @endif
                    </div>
                </div>
        @include('admin-ui::shell.partials.footer')
            </main>
            @if ($shellCanAi)
                {{-- Flute AI dock: outside main, so htmx page swaps never touch
                     the conversation. Filled on first open (shell-ai-dock.js). --}}
                <aside class="flute-aidock" id="flute-ai-dock" data-ai-dock data-hr-keep data-src="{{ url('/admin/ai') }}" aria-label="Flute AI" hidden></aside>
            @endif
        </div>
    </div>

    <script @nonce>
    @include('admin-ui::shell.partials.shell-config')
    </script>
