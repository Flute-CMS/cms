@php
    /** @var list<string> $locales */
    $lang = static fn(string $code): string => __('langs.' . $code);
    $path = request()->getPathInfo();
    $current = array_filter(['state' => $state, 'q' => $query, 'from' => $wide ? $from : '', 'to' => $wide ? $to : ''], static fn(string $v): bool => $v !== '');
    $href = static function (array $change) use ($path, $current): string {
        $filters = array_filter(array_merge($current, $change), static fn(string $v): bool => $v !== '');

        return url($path) . ($filters !== [] ? '?' . http_build_query(['translations_filters' => $filters]) : '');
    };
    $flag = static fn(string $l): string => (string) view('admin::ui.schema.partials.flag', ['locale' => $l]);
    // "Wrong language" is explained once by the notice above the table when the whole column is off.
    $tabs = ['' => 'def.all', 'missing' => 'admin-translations.tabs.missing'];
    if ($counts['wrong'] > 0 && !$stray) {
        $tabs['wrong'] = 'admin-translations.tabs.wrong';
    }
    $targetsOnScreen = array_values(array_diff($columns, [$source]));
@endphp
<div class="flute-i18n-toolbar" data-i18n-toolbar>
    @if($wide)
        <div class="flute-i18n-toolbar__pair">
            <details class="flute-more">
                <summary aria-label="{{ __('admin-translations.source') }}">{!! $flag($from) !!}<span>{{ $lang($from) }}</span></summary>
                <div class="flute-more__menu" role="menu" popover="manual">
                    @foreach($locales as $l)
                        <a role="menuitemradio" aria-checked="{{ $l === $from ? 'true' : 'false' }}" href="{{ $href(['from' => $l, 'to' => $l === $to ? '' : $to]) }}">{!! $flag($l) !!}{{ $lang($l) }}</a>
                    @endforeach
                </div>
            </details>
            <x-icon path="sl.linear.arrow-right" class="flute-i18n-toolbar__arrow" />
            <details class="flute-more">
                <summary aria-label="{{ __('admin-translations.target') }}" data-i18n-target="{{ $to }}">{!! $flag($to) !!}<span>{{ $lang($to) }}</span><x-icon path="sl.linear.alt-arrow-down" /></summary>
                <div class="flute-more__menu" role="menu" popover="manual">
                    @foreach($targets as $l)
                        <a role="menuitemradio" aria-checked="{{ $l === $to ? 'true' : 'false' }}" href="{{ $href(['to' => $l]) }}">
                            {!! $flag($l) !!}{{ $lang($l) }}
                            <span class="flute-i18n-toolbar__todo">{{ $untranslated[$l] > 0 ? __('admin-translations.untranslated', [':count' => $untranslated[$l]]) : '✓' }}</span>
                        </a>
                    @endforeach
                </div>
            </details>
        </div>
    @endif

    <nav class="flute-i18n-toolbar__filter" aria-label="{{ __('admin-translations.title') }}">
        @foreach($tabs as $value => $label)
            <a href="{{ $href(['state' => $value]) }}" @if($state === $value) aria-current="page" @endif>
                {{ __($label) }}<span>{{ $counts[$value] }}</span>
            </a>
        @endforeach
    </nav>

    <form class="flute-i18n-toolbar__search" method="get" action="{{ url($path) }}" role="search">
        @foreach(array_diff_key($current, ['q' => 1]) as $k => $v)<input type="hidden" name="translations_filters[{{ $k }}]" value="{{ $v }}">@endforeach
        <x-icon path="sl.linear.magnifer" />
        <input type="search" name="translations_filters[q]" value="{{ $query }}" autocomplete="off" data-i18n-search
            placeholder="{{ __($scope === 'interface' ? 'admin-translations.search_interface' : 'admin-translations.search') }}"
            aria-label="{{ __($scope === 'interface' ? 'admin-translations.search_interface' : 'admin-translations.search') }}">
    </form>

    @if($canAi)
        <div class="flute-i18n-toolbar__ai">
            <span class="flute-i18n-toolbar__progress" data-i18n-status role="status" aria-live="polite"></span>
            <button type="button" class="flute-ui-button flute-ui-button--ghost" data-i18n-cancel hidden>{{ __('admin-translations.ai.cancel') }}</button>
            @if($aiOffer !== null)
                <span @if(ai()->offerUrl() !== '') data-tooltip="{{ __('admin-translations.ai.offer_why') }} {{ $aiOffer->text() }}" @endif>@if(ai()->offerUrl() === '') {{ $aiOffer->text() }} @endif @include('admin::ui.schema.partials.ai-offer-link', ['offer' => $aiOffer, 'linkClass' => 'flute-ui-button flute-ui-button--secondary', 'linkLabel' => __('admin-translations.ai.offer_link')])</span>
            @else
                <details class="flute-more" data-i18n-ai-menu>
                    <summary class="flute-ui-button flute-ui-button--primary">
                        <x-icon path="flute.ai" /><span>{{ __('admin-translations.ai.button') }}</span><x-icon path="sl.linear.alt-arrow-down" />
                    </summary>
                    <div class="flute-more__menu" role="menu" popover="manual">
                        @if($wide)
                            <button type="button" role="menuitem" data-i18n-run="missing" data-i18n-column="{{ $to }}">{{ __('admin-translations.ai.fill_into', [':lang' => $lang($to)]) }}</button>
                            <button type="button" role="menuitem" data-i18n-run="missing">{{ __('admin-translations.ai.fill_all') }}</button>
                        @else
                            <button type="button" role="menuitem" data-i18n-run="missing">{{ __('admin-translations.ai.fill_long') }}</button>
                        @endif
                        <hr>
                        @foreach($targetsOnScreen as $target)
                            <button type="button" role="menuitem" data-i18n-run="redo" data-i18n-column="{{ $target }}" data-i18n-source="{{ $source }}">
                                {{ __('admin-translations.ai.redo', [':lang' => $lang($target)]) }}
                            </button>
                        @endforeach
                        @foreach($targetsOnScreen as $target)
                            @foreach($locales as $other)
                                @if($other !== $target && $other !== $source)
                                    <button type="button" role="menuitem" data-i18n-run="fill" data-i18n-column="{{ $target }}" data-i18n-source="{{ $other }}">
                                        {{ __('admin-translations.ai.fill_from', [':lang' => $lang($target), ':source' => $lang($other)]) }}
                                    </button>
                                @endif
                            @endforeach
                        @endforeach
                    </div>
                </details>
            @endif
        </div>
    @endif

    @if(!$wide && count($targetsOnScreen) > 1)
        <div class="flute-i18n-toolbar__langs" role="group" aria-label="{{ __('admin-translations.language') }}" data-i18n-langs>
            @foreach($targetsOnScreen as $locale)
                <button type="button" data-i18n-lang="{{ $locale }}" aria-pressed="{{ $locale === $targetsOnScreen[0] ? 'true' : 'false' }}">{!! $flag($locale) !!}{{ strtoupper($locale) }}</button>
            @endforeach
        </div>
    @endif
</div>
