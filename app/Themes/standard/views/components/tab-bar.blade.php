@php
    $_tabbarLimit = 4;
    $_tabItems = navbar()->topLevel($_tabbarLimit);
    $_overflowItems = navbar()->overflow($_tabbarLimit);

    $_hasOverflow = count($_overflowItems) > 0;
    $_socials = footer()->socials()->all();
    $_availableLangs = (array) config('lang.available', []);
    $_hasLangs = count($_availableLangs) > 1;
    $_hasThemeSwitch = config('app.change_theme', true) && theme_scheme() === null;
    $_authEnabled = (bool) config('app.auth_enabled', true);
    $_onlyModal = (bool) config('auth.only_modal');
    $_onlySocial = (bool) config('auth.only_social', false);
    $_singleSocial = $_onlySocial && sizeof(social()->getAll()) === 1;
    $_singleSocialKey = $_singleSocial ? key(social()->toDisplay()) : null;
    $_isMaintenance = (bool) config('app.maintenance_mode');
    $_showAuth = $_authEnabled && !user()->isLoggedIn();

    $_hasMoreSecondary = $_hasOverflow || $_hasLangs || $_hasThemeSwitch || !empty($_socials) || $_showAuth;

    $_renderTabbar = count($_tabItems) > 0 || $_hasMoreSecondary;
@endphp

@if ($_renderTabbar)
    <nav class="tabbar" id="tabbar" data-tabbar
        data-overflow-count="{{ count($_overflowItems) }}"
        hx-boost="true" hx-target="#main" hx-swap="outerHTML transition:true"
        aria-label="{{ __('def.menu') }}">
        <div class="tabbar__indicator" data-tabbar-indicator aria-hidden="true"></div>
        <div class="tabbar__content">
            @foreach ($_tabItems as $item)
                @if (count($item['children']) === 0)
                    <x-header.tabbar.link :item="$item" />
                @else
                    <x-header.tabbar.dropdown :item="$item" />
                @endif
            @endforeach

            @if ($_hasMoreSecondary)
                <button type="button" class="tabbar__item tabbar__item--more"
                    data-modal-open="tabbar-more"
                    aria-haspopup="dialog"
                    aria-controls="tabbar-more"
                    aria-label="{{ __('def.more') }}">
                    <span class="tabbar__item-icon">
                        <x-icon path="sl.linear.menu-dots" />
                    </span>
                    <span class="tabbar__item-label">{{ __('def.more') }}</span>
                </button>
            @endif
        </div>
    </nav>

    @if ($_hasMoreSecondary)
        <x-modal id="tabbar-more" title="{{ __('def.menu') }}" :inline="true">
            <div class="tabbar-sheet" hx-boost="true" hx-target="#main" hx-swap="outerHTML transition:true">
                @if ($_showAuth)
                    <section class="tabbar-sheet__section">
                        <div class="tabbar-sheet__auth">
                            @if ($_singleSocial)
                                <a class="tabbar-sheet__auth-primary" href="{{ url('social/' . $_singleSocialKey) }}" hx-boost="false">
                                    <x-icon path="sl.linear.login-2" />
                                    <span>@t('auth.social.auth_via', [':social' => $_singleSocialKey])</span>
                                </a>
                            @elseif ($_onlyModal)
                                <button type="button" class="tabbar-sheet__auth-primary" data-modal-open="auth-modal">
                                    <x-icon path="sl.linear.login-2" />
                                    <span>{{ __('def.login') }}</span>
                                </button>
                                @if (!$_isMaintenance)
                                    <button type="button" class="tabbar-sheet__auth-secondary" data-modal-open="auth-modal" data-auth-tab="register">
                                        {{ __('def.register') }}
                                    </button>
                                @endif
                            @else
                                <a class="tabbar-sheet__auth-primary" href="{{ url('login') }}">
                                    <x-icon path="sl.linear.login-2" />
                                    <span>{{ __('def.login') }}</span>
                                </a>
                                @if (!$_isMaintenance)
                                    <a class="tabbar-sheet__auth-secondary" href="{{ url('register') }}">
                                        {{ __('def.register') }}
                                    </a>
                                @endif
                            @endif
                        </div>
                    </section>
                @endif

                @if (user()->isLoggedIn() && payments()->isTopUpAvailable())
                    <section class="tabbar-sheet__section">
                        <div class="tabbar-sheet__wallet">
                            <span class="tabbar-sheet__wallet-text">
                                <span class="tabbar-sheet__wallet-label">{{ __('def.balance') }}</span>
                                <span class="tabbar-sheet__wallet-amount">
                                    {{ number_format((float) user()->getCurrentUser()->balance, 2, '.', ' ') }}
                                    <small>{{ config('lk.currency_view') }}</small>
                                </span>
                            </span>
                            <x-topup class="button button--primary button--sm tabbar-sheet__wallet-topup">
                                <x-icon path="tb.outline.plus" aria-hidden="true" />
                                @t('def.top_up')
                            </x-topup>
                        </div>
                    </section>
                @endif

                @if ($_hasOverflow)
                    <section class="tabbar-sheet__section">
                        <div class="tabbar-sheet__items">
                            <x-header.tabbar.dropdown-children :children="$_overflowItems" :level="0" />
                        </div>
                    </section>
                @endif

                @if ($_hasLangs || $_hasThemeSwitch)
                    <section class="tabbar-sheet__section tabbar-sheet__section--utility">
                        <h3 class="tabbar-sheet__section-title">{{ __('def.preferences') }}</h3>
                        <div class="tabbar-sheet__card">

                        @if ($_hasThemeSwitch)
                            <button type="button" class="tabbar-sheet__row tabbar-sheet__row--theme"
                                data-tabbar-theme-toggle
                                aria-label="{{ __('def.change_theme') }}">
                                <span class="tabbar-sheet__row-icon">
                                    <x-icon path="sl.linear.sun" class="sun-icon" />
                                    <x-icon path="sl.linear.moon" class="moon-icon" />
                                </span>
                                <span class="tabbar-sheet__row-text">{{ __('def.change_theme') }}</span>
                                <span class="tabbar-sheet__row-toggle" aria-hidden="true">
                                    <span class="tabbar-sheet__row-toggle-thumb"></span>
                                </span>
                            </button>
                        @endif

                        @if ($_hasLangs)
                            <div class="tabbar-sheet__row tabbar-sheet__row--langs" role="group" aria-label="{{ __('def.language') }}">
                                <span class="tabbar-sheet__row-icon">
                                    <x-icon path="tb.outline.language" />
                                </span>
                                <span class="tabbar-sheet__row-text">{{ __('def.language') }}</span>
                                <div class="tabbar-sheet__langs">
                                    @foreach ($_availableLangs as $lang)
                                        <a class="tabbar-sheet__lang {{ $lang === app()->getLang() ? 'is-active' : '' }}"
                                            href="{{ url()->addParams(['lang' => $lang]) }}"
                                            hreflang="{{ $lang }}" lang="{{ $lang }}"
                                            aria-current="{{ $lang === app()->getLang() ? 'page' : 'false' }}"
                                            hx-boost="false">
                                            <img src="{{ \Flute\Core\Localization\LocaleText::flag($lang) }}"
                                                alt="{{ __('langs.' . $lang) }}" loading="lazy" width="18" height="18">
                                            <span>{{ strtoupper($lang) }}</span>
                                        </a>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                        </div>
                    </section>
                @endif

                @if (!empty($_socials))
                    <section class="tabbar-sheet__section">
                        <h3 class="tabbar-sheet__section-title">{{ __('def.socials') }}</h3>
                        <div class="tabbar-sheet__socials">
                            @foreach ($_socials as $social)
                                <a class="tabbar-sheet__social" href="{{ \Flute\Core\Support\UrlSupport::external((string) $social->url) ?? url((string) $social->url) }}"
                                    target="_blank" rel="noopener noreferrer"
                                    aria-label="{{ transValue($social->name) }}">
                                    <x-icon path="{{ $social->icon }}" />
                                </a>
                            @endforeach
                        </div>
                    </section>
                @endif
            </div>
        </x-modal>
    @endif
@endif
