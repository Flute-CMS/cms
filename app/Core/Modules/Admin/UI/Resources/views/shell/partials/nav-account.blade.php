@php
    try {
        $navLangs = (array) config('lang.available', []);
        $navLang = (string) app()->getLang();
    } catch (\Throwable) {
        $navLangs = [];
        $navLang = '';
    }
@endphp
<div class="flute-shell__navfoot">
    @if ($shellAccount)
        <div class="flute-shell__popwrap flute-shell__userwrap">
            <button
                type="button"
                class="flute-shell__navuser"
                data-shell-pop-toggle="account"
                aria-haspopup="true"
                aria-expanded="false"
                aria-label="{{ __('admin.shell.nav.account') }}"
            >
                @if ($shellAccount->avatar)
                    <img class="flute-shell__navuser-img" src="{{ url($shellAccount->avatar) }}" alt="" width="22" height="22">
                @else
                    <x-icon path="sl.linear.user-circle" class="flute-shell__menu-icon" />
                @endif
                <span class="flute-shell__menu-label">{{ $shellAccount->name ?? $shellAccount->login }}</span>
                <x-icon path="sl.linear.sort-vertical" class="flute-shell__brand-chev" />
            </button>
            <div class="flute-shell__pop flute-shell__accountmenu" data-shell-pop="account" hidden>
                <div class="flute-shell__profile-hero">
                    <div class="flute-shell__profile-info">
                        <span class="flute-shell__profile-name">{{ $shellAccount->name ?? $shellAccount->login }}</span>
                        @if ($shellAccount->email || $shellAccount->login)
                            <span class="flute-shell__profile-sub">{{ $shellAccount->email ?: '@' . $shellAccount->login }}</span>
                        @endif
                    </div>
                </div>
                <div class="flute-shell__pop-menu">
                    <a class="flute-shell__pop-item" href="{{ url(route('profile.show', ['id' => user()->getUrl()])) }}">
                        <x-icon path="sl.linear.user-circle" />
                        <span>{{ __('admin.shell.nav.profile') }}</span>
                    </a>
                    <a class="flute-shell__pop-item" href="{{ url('/admin/notification-preferences') }}" hx-get="{{ url('/admin/notification-preferences') }}" hx-target="#screen-container" hx-swap="outerHTML show:window:top" hx-push-url="true">
                        <x-icon path="sl.linear.bell" />
                        <span>{{ __('admin-notifications.prefs.title') }}</span>
                    </a>
                    @if (!empty($shellOnboarding['release']))
                        <button type="button" class="flute-shell__pop-item" data-announce-open="{{ $shellOnboarding['release'] }}"
                            data-announce-url="{{ url('/admin/onboarding/announcement') }}">
                            <x-icon path="sl.linear.magic-stick-3" />
                            <span>{{ __('admin-onboarding.menu.whats_new') }}</span>
                        </button>
                    @endif
                    <button type="button" class="flute-shell__pop-item" data-onboarding-replay="{{ url('/admin/onboarding/replay') }}">
                        <x-icon path="sl.linear.lightbulb" />
                        <span>{{ __('admin-onboarding.menu.replay') }}</span>
                    </button>
                    <a class="flute-shell__pop-item" href="{{ \Flute\Admin\UI\Onboarding\Docs::url('') }}" target="_blank" rel="noopener">
                        <x-icon path="sl.linear.book" />
                        <span>{{ __('admin-onboarding.menu.docs') }}</span>
                    </a>
                    <div class="flute-shell__pop-field">
                        <span class="flute-shell__pop-field-label">{{ __('admin.shell.nav.theme') }}</span>
                        <div class="flute-shell__seg" data-shell-pref="theme">
                            <button type="button" class="flute-shell__seg-btn" data-pref-value="light" aria-label="{{ __('admin.shell.nav.theme_light') }}">
                                <x-icon path="sl.linear.sun-2" />
                            </button>
                            <button type="button" class="flute-shell__seg-btn" data-pref-value="dark" aria-label="{{ __('admin.shell.nav.theme_dark') }}">
                                <x-icon path="sl.linear.moon" />
                            </button>
                        </div>
                    </div>
                    @if (count($navLangs) > 1)
                        <div class="flute-shell__pop-field">
                            <span class="flute-shell__pop-field-label">{{ __('admin.shell.nav.language') }}</span>
                            <div class="flute-shell__langs">
                                @foreach ($navLangs as $lang)
                                    <a
                                        class="flute-shell__lang {{ $lang === $navLang ? 'is-active' : '' }}"
                                        href="?lang={{ $lang }}"
                                        hreflang="{{ $lang }}"
                                        lang="{{ $lang }}"
                                        @if ($lang === $navLang) aria-current="true" @endif
                                    >{{ strtoupper($lang) }}</a>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </div>
                <div class="flute-shell__pop-footer">
                    <form action="{{ url('logout') }}" method="POST">
                        @csrf
                        <button type="submit" class="flute-shell__pop-item">
                            <x-icon path="sl.linear.logout-2" />
                            <span>{{ __('admin.shell.nav.sign_out') }}</span>
                        </button>
                    </form>
                </div>
            </div>
        </div>
    @endif
    <button type="button" class="flute-shell__navbtn flute-shell__navcollapse" data-nav-collapse
        data-label-collapse="{{ __('admin.shell.nav.collapse') }}"
        data-label-expand="{{ __('admin.shell.nav.expand') }}"
        data-tooltip="{{ $navCollapsed ? __('admin.shell.nav.expand') : __('admin.shell.nav.collapse') }} · ["
        aria-label="{{ $navCollapsed ? __('admin.shell.nav.expand') : __('admin.shell.nav.collapse') }}"
        aria-pressed="{{ $navCollapsed ? 'true' : 'false' }}">
        <x-icon path="sl.linear.sidebar-minimalistic" class="flute-shell__navbtn-icon" />
    </button>
</div>
