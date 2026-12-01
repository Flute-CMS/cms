    <aside class="flute-aip__aside" data-ai-aside aria-label="{{ __('admin.shell.ai.aside.title') }}">
        <div class="flute-aip__aside-head">
            <span class="flute-aip__aside-title">{{ __('admin.shell.ai.aside.title') }}</span>
            <button
                type="button"
                class="flute-aip__iconbtn"
                data-ai-aside-toggle
                data-tooltip="{{ __('admin.shell.ai.aside.toggle') }}"
                aria-label="{{ __('admin.shell.ai.aside.toggle') }}"
            >
                <x-icon path="lu.panel-right" />
            </button>
        </div>

        <div class="flute-aip__aside-body">
            <div class="flute-aip__aside-sec" data-ai-aside-plan-wrap hidden>
                <h3 class="flute-aip__aside-sec-title">{{ __('admin.shell.ai.aside.plan') }}</h3>
                <div data-ai-aside-plan></div>
            </div>

            <div class="flute-aip__aside-sec" data-ai-aside-agents-wrap hidden>
                <h3 class="flute-aip__aside-sec-title">{{ __('admin.shell.ai.aside.agents') }}</h3>
                <div class="flute-aip__agents" data-ai-aside-agents></div>
            </div>

            <div class="flute-aip__aside-sec" data-ai-aside-artifacts-wrap hidden>
                <h3 class="flute-aip__aside-sec-title">{{ __('admin.shell.ai.aside.artifacts') }}</h3>
                <div class="flute-aip__artifacts" data-ai-aside-artifacts></div>
            </div>

            <p class="flute-aip__aside-empty" data-ai-aside-empty>{{ __('admin.shell.ai.aside.empty') }}</p>
        </div>
    </aside>
