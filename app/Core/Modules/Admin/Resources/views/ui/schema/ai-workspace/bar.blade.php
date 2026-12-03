        <header class="flute-aip__bar">
            <a
                class="flute-aip__exit"
                href="{{ url('/admin') }}"
                hx-get="{{ url('/admin') }}"
                hx-target="#screen-container"
                hx-swap="outerHTML show:window:top"
                hx-push-url="true"
                data-tooltip="{{ __('admin.shell.ai.exit_hint') }}"
            >
                <x-icon path="sl.linear.alt-arrow-left" />
                <span>{{ __('admin.shell.ai.exit') }}</span>
            </a>
            <button
                type="button"
                class="flute-aip__iconbtn flute-aip__bar-side"
                data-ai-side-toggle
                data-tooltip="{{ __('admin.shell.ai.side_toggle') }}"
                aria-label="{{ __('admin.shell.ai.side_toggle') }}"
            >
                <x-icon path="sl.linear.sidebar-minimalistic" />
            </button>
            {{-- The title is the dialog's handle: rename, pin, export and delete hang off it, not only the rail's hover actions. --}}
            <h1 class="flute-aip__titlewrap flute-aip__popwrap">
                <button
                    type="button"
                    class="flute-aip__title"
                    data-ai-pop-toggle="ai-title"
                    aria-haspopup="true"
                    aria-expanded="false"
                >
                    <span data-ai-title-text>{{ __('admin.shell.ai.new_dialog') }}</span>
                    <x-icon path="lu.chevron-down" class="flute-aip__tool-caret" />
                </button>
                <div class="flute-shell__pop flute-aip__pop flute-aip__pop--left" data-ai-pop="ai-title" hidden>
                    <div class="flute-shell__pop-menu">
                        <button type="button" class="flute-shell__pop-item" data-ai-title-rename>
                            <x-icon path="sl.linear.pen-2" />
                            <span>{{ __('admin.shell.ai.rename') }}</span>
                        </button>
                        <button type="button" class="flute-shell__pop-item" data-ai-title-pin>
                            <x-icon path="lu.pin" />
                            <span data-ai-title-pin-label>{{ __('admin.shell.ai.pin') }}</span>
                        </button>
                        <button type="button" class="flute-shell__pop-item" data-ai-title-export>
                            <x-icon path="sl.linear.export" />
                            <span>{{ __('admin.shell.ai.export') }}</span>
                        </button>
                        <button type="button" class="flute-shell__pop-item is-danger" data-ai-title-del>
                            <x-icon path="sl.linear.trash-bin-trash" />
                            <span data-ai-title-del-label>{{ __('admin.shell.ai.delete') }}</span>
                        </button>
                    </div>
                </div>
            </h1>
            <div class="flute-shell__spring"></div>
            <div class="flute-aip__meta">
            <div class="flute-aip__popwrap" data-ai-plan-wrap hidden>
                <button type="button" class="flute-aip__tool flute-aip__plan" data-ai-pop-toggle="ai-plan" aria-haspopup="true" aria-expanded="false">
                    <i class="flute-shell__ai-top-dot" aria-hidden="true"></i>
                    <span data-ai-top-plan>{{ __('admin.shell.ai.plan_none') }}</span>
                    <x-icon path="lu.chevron-down" class="flute-aip__tool-caret" />
                </button>
                <div class="flute-shell__pop flute-aip__pop flute-aip__pop--right" data-ai-pop="ai-plan" hidden>
                    <div class="flute-shell__ai-usage-head">
                        <span class="flute-shell__pop-title">{{ __('admin.shell.ai.plan_sub_title') }}</span>
                        <span class="flute-shell__ai-plan-badge" data-ai-top-badge>{{ __('admin.shell.ai.plan_none') }}</span>
                    </div>
                    <div data-ai-top-usage hidden>
                        <div class="flute-shell__ai-usage-row">
                            <span>{{ __('admin.shell.ai.plan_usage') }}</span>
                            <small data-ai-top-used></small>
                        </div>
                        <div class="flute-shell__ai-usage-bar"><i data-ai-top-bar></i></div>
                    </div>
                    <small class="flute-shell__ai-plan-detail" data-ai-top-date hidden></small>
                    <p class="flute-shell__ai-top-note" data-ai-top-note hidden></p>
                    <div class="flute-shell__ai-plan-links">
                        <a class="flute-shell__ai-plan-cta" data-ai-top-topup href="#" target="_blank" rel="noopener" hidden>{{ __('admin.shell.ai.plan_topup') }}</a>
                        <a class="flute-shell__ai-plan-cta" data-ai-top-manage href="{{ ai()->offerUrl() }}" target="_blank" rel="noopener">{{ __('admin.shell.ai.plan_manage') }}</a>
                        <a class="flute-shell__ai-plan-cta is-ghost" href="{{ \Flute\Admin\Packages\MainSettings\Support\SettingsPlacement::urlOf('ai') }}">{{ __('admin.shell.ai.plan_settings') }}</a>
                    </div>
                </div>
            </div>
            </div>
            <button type="button" class="flute-aip__iconbtn" data-ai-export hidden data-tooltip="{{ __('admin.shell.ai.export') }}" aria-label="{{ __('admin.shell.ai.export') }}">
                <x-icon path="sl.linear.export" />
            </button>
            <button
                type="button"
                class="flute-aip__iconbtn flute-aip__bar-aside"
                data-ai-aside-toggle
                data-tooltip="{{ __('admin.shell.ai.aside.toggle') }}"
                aria-label="{{ __('admin.shell.ai.aside.toggle') }}"
            >
                <x-icon path="lu.panel-right" />
                <em class="flute-aip__bar-aside-dot" data-ai-aside-dot hidden></em>
            </button>
            <button type="button" class="flute-aip__iconbtn flute-aip__dockonly" data-ai-side-toggle data-tooltip="{{ __('admin.shell.ai.dock.history') }}" aria-label="{{ __('admin.shell.ai.dock.history') }}">
                <x-icon path="lu.history" />
            </button>
            <button type="button" class="flute-aip__iconbtn flute-aip__dockonly" data-ai-new data-tooltip="{{ __('admin.shell.ai.dock.new') }}" aria-label="{{ __('admin.shell.ai.dock.new') }}">
                <x-icon path="lu.square-pen" />
            </button>
            <button type="button" class="flute-aip__iconbtn flute-aip__dockonly" data-ai-dock-expand data-tooltip="{{ __('admin.shell.ai.dock.expand') }}" aria-label="{{ __('admin.shell.ai.dock.expand') }}">
                <x-icon path="lu.maximize-2" />
            </button>
            <button type="button" class="flute-aip__iconbtn flute-aip__dockonly" data-ai-dock-close data-tooltip="{{ __('admin.shell.ai.dock.close') }} · Esc" aria-label="{{ __('admin.shell.ai.dock.close') }}">
                <x-icon path="lu.x" />
            </button>
        </header>
