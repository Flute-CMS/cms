                <footer class="flute-shell__footer">
                    <div class="flute-shell__footer-in">
                        <div class="flute-shell__footer-brand">
                            <a class="flute-shell__footer-mark" href="https://github.com/flute-CMS/cms" target="_blank" rel="noopener">
                                <x-icon path="flute.logo" />
                                <span>Flute {{ \Flute\Core\App::VERSION }}</span>
                            </a>
                            <span>© {{ date('Y') }} {{ $shellBrand }}</span>
                            <span class="flute-shell__footer-dot" aria-hidden="true">·</span>
                            <a href="https://github.com/FlamesONE" target="_blank" rel="noopener">{{ __('admin.shell.footer.author') }} FlamesONE</a>
                        </div>
                        <div class="flute-shell__spring"></div>
                        <button type="button" class="flute-shell__footer-key" data-flute-palette-open>
                            <kbd data-mod-key>Ctrl</kbd><kbd>K</kbd>
                            <span>{{ rtrim(__('admin.shell.top.search'), '….') }}</span>
                        </button>
                        @if ($shellCanAi ?? false)
                            <span class="flute-shell__footer-key">
                                <kbd data-mod-key>Ctrl</kbd><kbd>J</kbd>
                                <span>{{ __('admin.shell.ai.title') }}</span>
                            </span>
                        @endif
                        <span class="flute-shell__perf" data-tooltip="{{ __('admin.shell.footer.render_time') }}">
                            <x-icon path="sl.linear.bolt" />
                            <span data-shell-perf>…</span>
                        </span>
                        <nav class="flute-shell__footer-links">
                            <a href="{{ url('/') }}" target="_blank" rel="noopener">
                                <x-icon path="sl.linear.global" />
                                <span>{{ __('admin.shell.footer.site') }}</span>
                            </a>
                            <a href="https://docs.flute-cms.com" target="_blank" rel="noopener">
                                <x-icon path="sl.linear.book" />
                                <span>{{ __('admin.shell.footer.docs') }}</span>
                            </a>
                            <a href="{{ url('/admin/about-system') }}" hx-get="{{ url('/admin/about-system') }}" hx-target="#screen-container" hx-swap="outerHTML show:window:top" hx-push-url="true">
                                <x-icon path="sl.linear.info-circle" />
                                <span>{{ __('admin.shell.footer.about') }}</span>
                            </a>
                        </nav>
                    </div>
                </footer>
