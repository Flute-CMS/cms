@props(['placement' => 'bottom-start', 'menuId' => 'langs', 'as' => 'li'])
@if (count(config('lang.available')) > 1)
    @php($currentLang = app()->getLang())
    {{-- A list item in the header's action list; a Studio block wraps it in a div, so it passes as="div". --}}
    <{{ $as === 'div' ? 'div' : 'li' }} hx-boost="false">
        <button type="button"
            class="navbar__lang"
            data-dropdown-open="{{ $menuId }}"
            aria-label="{{ __('def.language') }}: {{ __('langs.' . $currentLang) }}"
            data-tooltip="{{ __('def.language') }}"
            aria-haspopup="true"
            aria-expanded="false">
            <span class="navbar__lang-flag" aria-hidden="true">
                <img src="{{ \Flute\Core\Localization\LocaleText::flag($currentLang) }}"
                    alt=""
                    loading="lazy"
                    width="20"
                    height="20">
            </span>
            <span class="navbar__lang-name">{{ __('langs.' . $currentLang) }}</span>
        </button>
        <div class="popover menu navbar__langs"
            data-dropdown="{{ $menuId }}"
            data-dropdown-placement="{{ $placement }}"
            aria-label="{{ __('def.language_select') }}"
            role="menu">
            @foreach (config('lang.available') as $lang)
                <a href="{{ url()->addParams(['lang' => $lang]) }}"
                    @class(['active' => $lang === $currentLang])
                    hreflang="{{ $lang }}"
                    lang="{{ $lang }}"
                    role="menuitem"
                    aria-current="{{ $lang === $currentLang ? 'page' : 'false' }}">
                    <span class="navbar__lang-flag" aria-hidden="true">
                        <img src="{{ \Flute\Core\Localization\LocaleText::flag($lang) }}"
                            alt=""
                            loading="lazy"
                            width="20"
                            height="20">
                    </span>
                    <span class="navbar__langs-name">{{ __('langs.' . $lang) }}</span>
                    @if ($lang === $currentLang)
                        <x-icon path="sl.linear.unread" class="navbar__langs-check" aria-hidden="true" />
                    @endif
                </a>
            @endforeach
        </div>
    </{{ $as === 'div' ? 'div' : 'li' }}>
@endif
