{{-- The left panel's «Add block» mode. studio-palette-view.js adds the header, rows and group chips; studio-palette.js the rest. --}}
<div class="studio-palette" data-studio-palette>
    <div class="studio-palette__find">
        <x-search-field fullWidth id="studio-palette-input" class="studio-palette__input" role="combobox" autocomplete="off" placeholder="{{ __('studio-editor.palette.search') }}"
            aria-label="{{ __('studio-editor.palette.search') }}" aria-expanded="true" aria-controls="studio-palette-rows" />
        <div class="studio-palette__chips" role="group" aria-label="{{ __('studio-editor.palette.groups') }}"></div>
    </div>
    <p class="studio-palette__full" role="status" hidden>
        <x-icon path="sl.linear.danger-triangle" />
        <span class="studio-palette__full-text"></span>
    </p>
    <p class="studio-palette__only" hidden>
        <x-icon path="sl.linear.info-circle" />
        <span class="studio-palette__only-text"></span>
    </p>
    <div class="studio-palette__rows" id="studio-palette-rows" role="listbox" aria-label="{{ __('studio-editor.palette.title') }}"></div>
    <div class="studio-palette__miss" hidden>
        <p class="studio-palette__miss-title"></p>
        <p class="studio-palette__miss-text">{{ __('studio-editor.palette.no_match_hint') }}</p>
        <x-button type="secondary" size="sm" data-studio-palette-clear>{{ __('studio-editor.palette.clear_search') }}</x-button>
    </div>
    <div class="studio-palette__empty" hidden>
        <h3 class="studio-palette__empty-title">{{ __('studio-editor.palette.empty_title') }}</h3>
        <p class="studio-palette__empty-text">{{ __('studio-editor.palette.empty_text') }}</p>
        <x-button type="secondary" size="sm" :href="$boot['urls']['modules'] ?? ''" target="_blank" rel="noopener" data-studio-palette-modules>
            <x-icon path="sl.linear.square-arrow-right-up" />
            {{ __('studio-editor.palette.empty_action') }}
        </x-button>
    </div>
    <p class="studio-palette__keys" aria-hidden="true">
        <x-kbd>Enter</x-kbd> {{ __('studio-editor.palette.hint_insert') }}
        <x-kbd>⇧Enter</x-kbd> {{ __('studio-editor.palette.hint_edit') }}
    </p>
</div>
