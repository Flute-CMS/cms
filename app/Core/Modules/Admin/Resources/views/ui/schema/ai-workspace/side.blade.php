    <aside class="flute-aip__side" data-ai-side aria-label="{{ __('admin.shell.ai.dialogs') }}">
        <div class="flute-aip__side-head">
            <span class="flute-aip__side-title">{{ __('admin.shell.ai.dialogs') }}</span>
            <button
                type="button"
                class="flute-aip__iconbtn"
                data-ai-side-toggle
                data-tooltip="{{ __('admin.shell.ai.side_toggle') }}"
                aria-label="{{ __('admin.shell.ai.side_toggle') }}"
            >
                <x-icon path="sl.linear.sidebar-minimalistic" />
            </button>
        </div>

        <nav class="flute-aip__actions">
            <button type="button" class="flute-aip__action" data-ai-new>
                <x-icon path="sl.linear.pen-2" />
                <span>{{ __('admin.shell.ai.new_dialog') }}</span>
                <kbd>{{ __('admin.shell.ai.shortcut_new') }}</kbd>
            </button>
            <button type="button" class="flute-aip__action" data-ai-sched-open>
                <x-icon path="sl.linear.stopwatch" />
                <span>{{ __('admin.shell.ai.sched.title') }}</span>
                <em class="flute-aip__action-count" data-ai-sched-count hidden></em>
            </button>
            <button type="button" class="flute-aip__action" data-ai-memory-open>
                <x-icon path="sl.linear.notebook-minimalistic" />
                <span>{{ __('admin.shell.ai.memory.title') }}</span>
                <em class="flute-aip__action-count" data-ai-memory-badge hidden></em>
            </button>
        </nav>

        <div class="flute-aip__search">
            <x-icon path="sl.linear.magnifer" />
            <input type="text" data-ai-dialog-search placeholder="{{ __('admin.shell.ai.dialogs_search') }}" autocomplete="off" spellcheck="false" aria-label="{{ __('admin.shell.ai.dialogs_search') }}">
        </div>

        <div class="flute-aip__runs" data-ai-runs hidden></div>

        {{-- Before the list: the list flexes, so an empty state placed after it would sink. --}}
        <div class="flute-aip__empty" data-ai-dialogs-empty>{{ __('admin.shell.ai.no_dialogs') }}</div>
        <div class="flute-aip__list" data-ai-dialog-list></div>

        <template data-ai-dialog-tpl>
            <button type="button" class="flute-aip__item flute-shell__ai-dialog">
                <span class="flute-aip__item-title" data-ai-dialog-title></span>
                <time class="flute-aip__item-time" data-ai-dialog-time></time>
                <span class="flute-aip__item-acts">
                    <span class="flute-aip__item-act" data-ai-dialog-pin role="button" tabindex="0" data-tooltip="{{ __('admin.shell.ai.pin') }}" aria-label="{{ __('admin.shell.ai.pin') }}">
                        <x-icon path="lu.pin" />
                    </span>
                    <span class="flute-aip__item-act" data-ai-dialog-edit role="button" tabindex="0" data-tooltip="{{ __('admin.shell.ai.rename') }}" aria-label="{{ __('admin.shell.ai.rename') }}">
                        <x-icon path="sl.linear.pen-2" />
                    </span>
                    <span class="flute-aip__item-act is-danger" data-ai-dialog-del role="button" tabindex="0" data-tooltip="{{ __('admin.shell.ai.delete') }}" aria-label="{{ __('admin.shell.ai.delete') }}">
                        <x-icon path="sl.linear.trash-bin-trash" />
                    </span>
                </span>
            </button>
        </template>

        @if ($aiLinks !== [])
            <nav class="flute-aip__side-foot" aria-label="{{ __('admin.shell.ai.links') }}">
                @foreach ($aiLinks as $aiLink)
                    <a class="flute-aip__action" href="{{ url($aiLink['href']) }}" hx-get="{{ url($aiLink['href']) }}"
                        hx-target="#screen-container" hx-swap="outerHTML show:window:top" hx-push-url="true">
                        <x-icon :path="$aiLink['icon']" />
                        <span>{{ __($aiLink['label']) }}</span>
                    </a>
                @endforeach
            </nav>
        @endif
    </aside>
