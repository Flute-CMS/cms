{{-- Global search in parts; they register into one namespace, so the order they run in does not matter. --}}
@bundle([
    'Core/Modules/GlobalSearch/Resources/assets/js/global-search-filters.js',
    'Core/Modules/GlobalSearch/Resources/assets/js/global-search-recents.js',
    'Core/Modules/GlobalSearch/Resources/assets/js/global-search-preview.js',
    'Core/Modules/GlobalSearch/Resources/assets/js/global-search-results.js',
    'Core/Modules/GlobalSearch/Resources/assets/js/global-search.js',
], 'js')
