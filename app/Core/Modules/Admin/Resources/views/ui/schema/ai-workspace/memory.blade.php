@php
    $aiMemoryT = [];
    foreach (['empty', 'no_match', 'count', 'group_site', 'group_admin', 'edit', 'forget', 'save', 'cancel', 'fact', 'error', 'clear_confirm'] as $aiMemKey) {
        $aiMemoryT[lcfirst(str_replace('_', '', ucwords($aiMemKey, '_')))] = __('admin.shell.ai.memory.' . $aiMemKey);
    }
@endphp
        <div class="flute-aip__mem is-loading" data-ai-memory hidden data-ai-memory-t='@json($aiMemoryT)'>
            <div class="flute-aip__mem-inner">
                <header class="flute-aip__mem-head">
                    <h2>{{ __('admin.shell.ai.memory.title') }}</h2>
                    <p>{{ __('admin.shell.ai.memory.lead') }}</p>
                </header>

                <div class="flute-aip__mem-bar">
                    <div class="flute-aip__search flute-aip__mem-search">
                        <x-icon path="lu.search" />
                        <input type="text" data-ai-memory-search placeholder="{{ __('admin.shell.ai.memory.search') }}" autocomplete="off" spellcheck="false" aria-label="{{ __('admin.shell.ai.memory.search') }}">
                    </div>
                    <button type="button" class="flute-ui-button flute-ui-button--primary flute-ui-button--small" data-ai-memory-add @disabled(!$aiEnabled)>
                        <x-icon path="lu.plus" />
                        <span class="flute-ui-button__label">{{ __('admin.shell.ai.memory.add') }}</span>
                    </button>
                </div>

                <form class="flute-aip__mem-form" data-ai-memory-form hidden>
                    <textarea class="flute-aip__mem-input" name="content" rows="2" maxlength="500" required
                        aria-label="{{ __('admin.shell.ai.memory.fact') }}"
                        placeholder="{{ __('admin.shell.ai.memory.fact_ph') }}"></textarea>
                    <div class="flute-aip__mem-form-row">
                        <div class="flute-aip__mem-scope" role="radiogroup" aria-label="{{ __('admin.shell.ai.memory.scope') }}">
                            <label><input type="radio" name="scope" value="admin" checked><span>{{ __('admin.shell.ai.memory.scope_admin') }}</span></label>
                            <label data-ai-memory-site hidden><input type="radio" name="scope" value="site"><span>{{ __('admin.shell.ai.memory.scope_site') }}</span></label>
                        </div>
                        <span class="flute-aip__mem-error" data-ai-memory-error hidden></span>
                        <button type="button" class="flute-ui-button flute-ui-button--ghost flute-ui-button--small" data-ai-memory-cancel>{{ __('admin.shell.ai.memory.cancel') }}</button>
                        <button type="submit" class="flute-ui-button flute-ui-button--primary flute-ui-button--small">{{ __('admin.shell.ai.memory.remember') }}</button>
                    </div>
                </form>

                <div class="flute-aip__mem-list" data-ai-memory-list aria-live="polite"></div>
                <p class="flute-aip__mem-empty" data-ai-memory-empty hidden></p>

                <footer class="flute-aip__mem-foot">
                    <span data-ai-memory-count></span>
                    <button type="button" class="flute-aip__mem-clear" data-ai-memory-clear hidden>{{ __('admin.shell.ai.memory.clear') }}</button>
                </footer>
            </div>

            <template data-ai-memory-icons>
                <span data-i="edit"><x-icon path="sl.linear.pen-2" /></span>
                <span data-i="trash"><x-icon path="sl.linear.trash-bin-trash" /></span>
            </template>
        </div>
