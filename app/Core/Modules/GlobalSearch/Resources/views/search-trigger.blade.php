@include('global-search::scripts')

@php
    $gsDropdown = in_array(config('search.display_mode', 'modal'), ['modal', 'dropdown'], true)
        && config('search.display_mode', 'modal') === 'dropdown';
@endphp

@if ($gsDropdown)
    <li class="global-search-trigger global-search-trigger--input" data-global-search-open>
        <x-icon path="sl.linear.magnifer" class="global-search-trigger__icon" />
        <input
            type="search"
            id="global-search-trigger-input"
            class="global-search-trigger__input"
            placeholder="{{ __('search_module.ui.search') }}"
            autocomplete="off"
            autocorrect="off"
            autocapitalize="off"
            spellcheck="false"
            role="combobox"
            aria-expanded="false"
            aria-controls="global-search-results"
            aria-label="{{ __('search_module.ui.search') }}"
        />
        <span class="global-search-trigger__shortcut">
            <x-kbd>⌘K</x-kbd>
        </span>
    </li>
@else
    <li class="global-search-trigger" role="button" data-tooltip="{{ __('search_module.ui.search') }}" tabindex="0"
        aria-label="{{ __('search_module.ui.search') }}" data-global-search-open>
        <x-icon path="sl.linear.magnifer" class="global-search-trigger__icon" />
        <span class="global-search-trigger__label">{{ __('search_module.ui.search') }}</span>
        <span class="global-search-trigger__shortcut">
            <x-kbd>⌘K</x-kbd>
        </span>
    </li>
@endif
