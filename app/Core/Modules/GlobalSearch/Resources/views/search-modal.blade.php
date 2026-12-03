@php
    use Nette\Utils\Validators;

    $gsNav = [];
    try {
        foreach (app(\Flute\Core\Services\NavbarService::class)->all() as $gsItem) {
            if (!is_array($gsItem)) {
                continue;
            }
            $gsTitle = trim((string) transValue($gsItem['title'] ?? ''));
            $gsUrl = isset($gsItem['url']) ? (string) $gsItem['url'] : '';
            if ($gsTitle === '' || $gsTitle === '{}' || $gsTitle === '[]' || $gsUrl === '' || $gsUrl === '#') {
                continue;
            }
            $gsNav[] = [
                'title' => $gsTitle,
                'url' => $gsUrl,
                'desc' => trim((string) transValue($gsItem['description'] ?? '')),
                'icon' => is_string($gsItem['icon'] ?? null) ? $gsItem['icon'] : null,
                'new_tab' => (bool) ($gsItem['new_tab'] ?? false),
            ];
            if (count($gsNav) >= 10) {
                break;
            }
        }
    } catch (\Throwable $e) {
        logs()->warning('Search navigation failed: ' . $e->getMessage());
        $gsNav = [];
    }

    $gsSuggestions = config('search.suggestions');
    $gsSuggestions = is_array($gsSuggestions)
        ? array_values(array_filter(array_map('strval', $gsSuggestions), static fn ($t) => trim($t) !== ''))
        : [];

    $gsActions = [];
    if (user()->isLoggedIn() && config('app.profile_enabled', true)) {
        $gsActions[] = [
            'title' => __('search_module.ui.landing.my_profile'),
            'url' => url(route('profile.show', ['id' => user()->getUrl()])),
            'icon' => 'sl.linear.user-circle',
        ];
    }
    foreach ((array) config('search.quick_actions', []) as $gsAction) {
        if (is_array($gsAction) && !empty($gsAction['url']) && !empty($gsAction['title'])) {
            $gsActions[] = [
                'title' => (string) $gsAction['title'],
                'url' => (string) $gsAction['url'],
                'icon' => is_string($gsAction['icon'] ?? null) ? $gsAction['icon'] : 'sl.linear.arrow-right',
            ];
        }
    }
@endphp

@if (filter_var(config('search.thumbnails.enabled', true), FILTER_VALIDATE_BOOLEAN))
    @at(path('app/Core/Modules/GlobalSearch/Resources/assets/js/page-thumbs.js'))
@endif

<div class="global-search" id="global-search" aria-hidden="true" role="dialog" aria-modal="true" aria-label="{{ __('search_module.ui.search') }}"
    data-mode="{{ in_array(config('search.display_mode', 'modal'), ['modal', 'dropdown'], true) ? config('search.display_mode', 'modal') : 'modal' }}"
    data-thumbs-ttl="{{ (int) config('search.thumbnails.ttl_days', 7) }}"
    data-thumbs-width="{{ (int) config('search.thumbnails.width', 640) }}">
    <div class="global-search__backdrop" data-global-search-close></div>

    <div class="global-search__container">
        <header class="global-search__header">
            <div class="global-search__bar search-field__group" data-field-root data-empty="true">
                <span class="global-search__bar-icon" aria-hidden="true"><x-icon path="sl.linear.magnifer" /></span>
                <x-spinner size="sm" color="current" class="global-search__spinner" aria-hidden="true" />
                <input
                    type="search"
                    class="global-search__input search-field__input"
                    id="global-search-input"
                    placeholder="{{ __('search_module.ui.placeholder') }}"
                    autocomplete="off"
                    autocorrect="off"
                    autocapitalize="off"
                    spellcheck="false"
                    aria-label="{{ __('search_module.ui.search') }}"
                />
                <span class="global-search__esc" aria-hidden="true"><x-kbd>Esc</x-kbd></span>
                <button type="button" class="global-search__clear" data-global-search-clear aria-label="{{ __('def.clear') }}">
                    <x-icon path="tb.outline.x" />
                </button>
                <button type="button" class="global-search__close-mobile" data-global-search-close aria-label="{{ __('def.close') }}">
                    {{ __('search_module.ui.cancel') }}
                </button>
            </div>
        </header>

        <nav class="global-search__scopes">
            <div class="global-search__filters" id="global-search-filters" role="tablist" aria-label="{{ __('search_module.ui.landing.categories') }}">
                <button type="button" class="global-search__filter" data-filter="all" data-selected="true" role="tab" aria-selected="true">
                    <span class="global-search__filter-label">{{ __('search_module.ui.filters.all') }}</span>
                </button>
            </div>
        </nav>

        <div class="global-search__panel">

            <div class="global-search__content">
                <div class="global-search__list" id="global-search-body">
                    <div class="global-search__landing" id="global-search-empty">
                        <section class="global-search__section" id="global-search-recents" hidden>
                            <h4 class="global-search__section-title">{{ __('search_module.ui.landing.recent') }}</h4>
                            <div class="global-search__rows" id="global-search-recents-chips"></div>
                        </section>

                        @if (!empty($gsNav))
                            <section class="global-search__section">
                                <h4 class="global-search__section-title">{{ __('search_module.ui.landing.sections') }}</h4>
                                <div class="global-search__rows">
                                    @foreach ($gsNav as $gsItem)
                                        <a hx-boost="true" hx-target="#main" hx-swap="outerHTML transition:true" class="global-search__row" href="{{ $gsItem['url'] }}"@if ($gsItem['new_tab']) target="_blank" rel="noopener"@endif
                                            data-global-search-recent
                                            data-gs-title="{{ $gsItem['title'] }}"
                                            data-gs-sub="{{ $gsItem['desc'] !== '' ? $gsItem['desc'] : $gsItem['url'] }}">
                                            <span class="global-search__row-icon">
                                                @if ($gsItem['icon'] && Validators::isUrl($gsItem['icon']))
                                                    <img src="{{ $gsItem['icon'] }}" alt="" loading="lazy">
                                                @else
                                                    <x-icon :path="$gsItem['icon'] ?: 'sl.linear.compass'" />
                                                @endif
                                            </span>
                                            <span class="global-search__row-label">{{ $gsItem['title'] }}</span>
                                            <span class="global-search__item-hint" aria-hidden="true">&#9166;</span>
                                        </a>
                                    @endforeach
                                </div>
                            </section>
                        @endif

                        @if (!empty($gsActions))
                            <section class="global-search__section">
                                <h4 class="global-search__section-title">{{ __('search_module.ui.landing.quick_actions') }}</h4>
                                <div class="global-search__rows">
                                    @foreach ($gsActions as $gsAction)
                                        <a hx-boost="true" hx-target="#main" hx-swap="outerHTML transition:true" class="global-search__row" href="{{ $gsAction['url'] }}"
                                            data-global-search-recent
                                            data-gs-title="{{ $gsAction['title'] }}"
                                            data-gs-sub="{{ $gsAction['url'] }}">
                                            <span class="global-search__row-icon"><x-icon :path="$gsAction['icon']" /></span>
                                            <span class="global-search__row-label">{{ $gsAction['title'] }}</span>
                                            <span class="global-search__item-hint" aria-hidden="true">&#9166;</span>
                                        </a>
                                    @endforeach
                                </div>
                            </section>
                        @endif

                        @if (!empty($gsSuggestions))
                            <section class="global-search__section">
                                <h4 class="global-search__section-title">{{ __('search_module.ui.landing.popular') }}</h4>
                                <div class="global-search__chips">
                                    @foreach ($gsSuggestions as $gsTerm)
                                        <button type="button" class="global-search__chip" data-global-search-suggest="{{ $gsTerm }}">
                                            <x-icon path="sl.linear.magnifer" class="global-search__chip-icon" />
                                            <span>{{ $gsTerm }}</span>
                                        </button>
                                    @endforeach
                                </div>
                            </section>
                        @endif
                    </div>

                    <div class="global-search__no-results" id="global-search-no-results" style="display: none;">
                        <x-icon path="sl.linear.magnifer" />
                        <p>{{ __('search_module.ui.no_results') }}</p>
                        <small>{{ __('search_module.ui.try_different') }}</small>
                    </div>

                    <div class="global-search__no-results" id="global-search-unavailable" style="display: none;">
                        <x-icon path="sl.linear.danger-circle" />
                        <p>{{ __('search_module.ui.unavailable') }}</p>
                        <small>{{ __('search_module.ui.unavailable_desc') }}</small>
                    </div>

                    <div class="global-search__results" id="global-search-results"></div>
                </div>

                <aside class="global-search__preview" id="global-search-preview" aria-hidden="true">
                    <div class="global-search__preview-empty" id="global-search-preview-empty">
                        <x-icon path="sl.linear.layers-minimalistic" />
                        <p>{{ __('search_module.ui.landing.preview_empty') }}</p>
                    </div>
                    <div class="global-search__preview-card" id="global-search-preview-card" hidden>
                        <div class="global-search__preview-banner" id="global-search-preview-banner" hidden></div>
                        <div class="global-search__preview-visual" id="global-search-preview-visual"></div>
                        <div class="global-search__preview-title" id="global-search-preview-title"></div>
                        <div class="global-search__preview-subtitle" id="global-search-preview-subtitle"></div>
                        <dl class="global-search__preview-meta" id="global-search-preview-meta" hidden></dl>
                        <div class="global-search__preview-effect" id="global-search-preview-effect" aria-hidden="true" hidden></div>
                    </div>
                </aside>
            </div>
        </div>

        <footer class="global-search__footer" aria-hidden="true">
            <span class="global-search__hint"><x-kbd>&uarr;</x-kbd><x-kbd>&darr;</x-kbd>{{ __('search_module.ui.hints.navigate') }}</span>
            <span class="global-search__hint"><x-kbd>&#9166;</x-kbd>{{ __('search_module.ui.hints.select') }}</span>
            <span class="global-search__hint"><x-kbd>Tab</x-kbd>{{ __('search_module.ui.hints.filter') }}</span>
            <span class="global-search__hint"><x-kbd>Esc</x-kbd>{{ __('search_module.ui.hints.close') }}</span>
        </footer>
    </div>
</div>

<template id="global-search-group-template">
    <section class="global-search__group" data-group>
        <h4 class="global-search__group-title"></h4>
        <ul class="global-search__group-items"></ul>
    </section>
</template>

<template id="global-search-recent-icon">
    <x-icon path="sl.linear.history" />
</template>

<template id="global-search-item-template">
    <li class="global-search__item" data-item>
        <a class="global-search__item-link" href="#">
            <span class="global-search__item-icon"></span>
            <span class="global-search__item-content">
                <span class="global-search__item-title"></span>
                <span class="global-search__item-subtitle"></span>
            </span>
            <span class="global-search__item-hint" aria-hidden="true">&#9166;</span>
        </a>
    </li>
</template>
