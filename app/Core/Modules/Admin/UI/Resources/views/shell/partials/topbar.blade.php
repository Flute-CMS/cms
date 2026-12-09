                <header class="flute-shell__bar" data-shell-bar>
                    <div class="flute-shell__bar-start">
                        <button
                            type="button"
                            class="flute-shell__navtoggle"
                            data-nav-toggle
                            aria-label="{{ __('admin.shell.nav.label') }}"
                            aria-expanded="false"
                            aria-controls="shell-nav"
                        >
                            <x-icon path="sl.linear.hamburger-menu" class="flute-shell__navtoggle-icon" />
                        </button>
                        <nav class="flute-shell__crumbnav" aria-label="{{ __('admin.shell.top.breadcrumb') }}" data-shell-crumbs>
                            @include('admin-ui::shell.partials.crumbs', ['crumbs' => $shellCrumbs])
                        </nav>
                    </div>
                    <div class="flute-shell__bar-end">
                        <a
                            class="flute-shell__tbtn flute-shell__site"
                            href="{{ url('/') }}"
                            target="_blank"
                            rel="noopener"
                        >
                            <span>{{ __('admin.shell.top.site') }}</span>
                            <x-icon path="sl.linear.arrow-right-up" class="flute-shell__site-arrow" />
                        </a>
                        <button
                            type="button"
                            class="flute-shell__tbtn flute-shell__tbtn--icon flute-shell__barsearch"
                            data-flute-palette-open
                            data-tooltip="{{ __('admin.shell.top.search') }} · Ctrl+K"
                            aria-label="{{ __('admin.shell.top.search') }}"
                        >
                            <x-icon path="sl.linear.magnifer" class="flute-shell__tbtn-icon" />
                        </button>
            @if ($shellCanAi)
            <button
                type="button"
                class="flute-shell__tbtn flute-shell__tbtn--ai"
                data-ai-dock-toggle
                data-tooltip="{{ __('admin.shell.ai.dock.toggle') }} · Ctrl+J"
                aria-label="{{ __('admin.shell.ai.dock.toggle') }}"
                aria-expanded="false"
            >
                <x-icon path="flute.ai" class="flute-shell__tbtn-icon" />
                <span>{{ __('admin.shell.ai.dock.tip') }}</span>
            </button>
            @endif
            <span class="flute-shell__bar-sep" aria-hidden="true"></span>
            <div class="flute-shell__popwrap">
                <button
                    type="button"
                    class="flute-shell__tbtn flute-shell__tbtn--icon flute-shell__tbtn--customizer"
                    data-shell-pop-toggle="customizer"
                    data-tooltip="{{ __('admin.customization') }}"
                    aria-haspopup="true"
                    aria-expanded="false"
                    aria-label="{{ __('admin.customization') }}"
                >
                    <x-icon path="sl.linear.tuning-2" class="flute-shell__tbtn-icon" />
                </button>
                <div class="flute-shell__pop flute-shell__customizer" data-shell-pop="customizer" hidden>
                    <div class="flute-shell__pop-title">
                        <x-icon path="sl.linear.tuning-2" />
                        <span>{{ __('admin.customization') }}</span>
                    </div>

                    <div class="flute-shell__pop-section">
                        <span class="flute-shell__pop-label">
                            <x-icon path="sl.linear.monitor" />
                            <span>{{ __('admin.theme_mode') }}</span>
                        </span>
                        <div class="flute-shell__seg" data-shell-pref="theme">
                            <button type="button" class="flute-shell__seg-btn" data-pref-value="light">
                                <x-icon path="sl.linear.sun-2" />
                                <span>{{ __('admin.light') }}</span>
                            </button>
                            <button type="button" class="flute-shell__seg-btn" data-pref-value="dark">
                                <x-icon path="sl.linear.moon" />
                                <span>{{ __('admin.dark') }}</span>
                            </button>
                        </div>
                    </div>

                    <div class="flute-shell__pop-section">
                        <span class="flute-shell__pop-label">
                            <x-icon path="sl.linear.palette-round" />
                            <span>{{ __('admin.color_scheme') }}</span>
                        </span>
                        <div class="flute-shell__swatches" data-shell-pref="color-scheme">
                            @foreach ([
                                'default' => '#d97757',
                                'ember' => '#c65f3f',
                                'ruby' => '#cf5d5d',
                                'amber' => '#d9a05a',
                                'sage' => '#8fa387',
                                'ocean' => '#6f93ad',
                                'mauve' => '#a586a0',
                            ] as $schemeKey => $schemeColor)
                                <button
                                    type="button"
                                    class="flute-shell__swatch {{ $shellScheme === $schemeKey ? 'is-active' : '' }}"
                                    data-pref-value="{{ $schemeKey }}"
                                    style="--swatch: {{ $schemeColor }}"
                                    aria-label="{{ __('admin.color_schemes.' . $schemeKey) }}"
                                ></button>
                            @endforeach
                        </div>
                    </div>

                    <div class="flute-shell__pop-section">
                        <span class="flute-shell__pop-label">
                            <x-icon path="sl.linear.transfer-horizontal" />
                            <span>{{ __('admin.container_width') }}</span>
                        </span>
                        <div class="flute-shell__seg" data-shell-pref="container-width">
                            <button type="button" class="flute-shell__seg-btn {{ $shellWidth === 'normal' ? 'is-active' : '' }}" data-pref-value="normal">{{ __('admin.normal') }}</button>
                            <button type="button" class="flute-shell__seg-btn {{ $shellWidth === 'wide' ? 'is-active' : '' }}" data-pref-value="wide">{{ __('admin.wide') }}</button>
                        </div>
                    </div>

                    <div class="flute-shell__pop-section">
                        <span class="flute-shell__pop-label">
                            <x-icon path="sl.linear.text" />
                            <span>{{ __('admin.ui_scale') }}</span>
                        </span>
                        <div class="flute-shell__seg" data-shell-pref="ui-scale">
                            <button type="button" class="flute-shell__seg-btn {{ $shellScale === 'compact' ? 'is-active' : '' }}" data-pref-value="compact">{{ __('admin.compact') }}</button>
                            <button type="button" class="flute-shell__seg-btn {{ $shellScale === 'normal' ? 'is-active' : '' }}" data-pref-value="normal">{{ __('admin.normal') }}</button>
                            <button type="button" class="flute-shell__seg-btn {{ $shellScale === 'large' ? 'is-active' : '' }}" data-pref-value="large">{{ __('admin.large') }}</button>
                        </div>
                    </div>

                    <div class="flute-shell__pop-section">
                        <button type="button" class="flute-shell__pop-row" data-shell-pref="reduced-motion" aria-pressed="{{ $shellMotion === 'true' ? 'true' : 'false' }}">
                            <span class="flute-shell__pop-row-text">
                                <x-icon path="sl.linear.spedometer-low" />
                                <span>{{ __('admin.reduce_motion') }}</span>
                            </span>
                            <span class="flute-shell__switch {{ $shellMotion === 'true' ? 'is-on' : '' }}" aria-hidden="true"></span>
                        </button>
                    </div>
                </div>
            </div>
            <div class="flute-shell__popwrap">
                <button
                    type="button"
                    class="flute-shell__tbtn flute-shell__tbtn--icon flute-shell__tbtn--bell"
                    data-shell-pop-toggle="notifs"
                    data-tooltip="{{ __('admin.shell.notifications.title') }}"
                    aria-haspopup="true"
                    aria-expanded="false"
                    aria-label="{{ __('admin.shell.notifications.title') }}"
                >
                    <x-icon path="sl.linear.bell" class="flute-shell__tbtn-icon" />
                    <span class="flute-shell__bell-badge" data-shell-notif-badge @if ($shellUnread < 1) hidden @endif>{{ $shellUnread > 9 ? '9+' : $shellUnread }}</span>
                </button>
                <div class="flute-shell__pop flute-shell__notifs" data-shell-pop="notifs" hidden>
                    <div class="flute-shell__notifs-head">
                        <span class="flute-shell__pop-title">
                            <x-icon path="sl.linear.bell" />
                            <span>{{ __('admin.shell.notifications.title') }}</span>
                        </span>
                        <button type="button" class="flute-shell__notifs-readall" data-shell-notif-readall>
                            <x-icon path="sl.linear.check-read" />
                            <span>{{ __('admin.shell.notifications.mark_all') }}</span>
                        </button>
                    </div>
                    <div class="flute-shell__notifs-list" data-shell-notif-list>
                        <div class="flute-shell__notifs-empty">{{ __('admin.shell.notifications.loading') }}</div>
                    </div>
                    <div class="flute-shell__notifs-foot">
                        <a href="{{ url('/admin/notification-templates') }}" hx-get="{{ url('/admin/notification-templates') }}" hx-target="#screen-container" hx-swap="outerHTML show:window:top" hx-push-url="true">
                            <x-icon path="sl.linear.settings" />
                            <span>{{ __('admin.shell.notifications.settings') }}</span>
                        </a>
                    </div>
                </div>
            </div>
                    </div>
                </header>
