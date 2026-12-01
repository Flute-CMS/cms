{{-- Must match the loaded tiles layout (data-pe-mode="tiles") so nothing jumps on swap. --}}
@php
    $skUser = user()->getCurrentUser();
    $skTheme = $skUser->getProfileTheme();
    $skDefaultBanner = (string) config('profile.default_banner', 'assets/img/no_banner.webp');
    $skDefaultAvatar = (string) config('profile.default_avatar', 'assets/img/no_avatar.webp');
    $skAutoSrc = !empty($skUser->banner) && $skUser->banner !== $skDefaultBanner
        ? asset($skUser->banner)
        : (!empty($skUser->avatar) && $skUser->avatar !== $skDefaultAvatar ? $skUser->getAvatarUrl() : '');
    // Sections of the tiles screen: [square tiles, wide tiles].
    $skSections = [[2, 0], [0, 2], [2, 0], [2, 0]];
@endphp
<div class="pe pe--skeleton" data-pe-mode="tiles" aria-hidden="true">
    <div class="pe__panel">
        <div class="pe__tiles">
            <div class="pe__panel-head"><div class="skeleton pe-skel__title"></div></div>
            @foreach ($skSections as [$square, $wide])
                <div class="pe-sec">
                    <div class="skeleton pe-skel__label"></div>
                    <div class="pe-sec__tiles">
                        @for ($i = 0; $i < $square; $i++)
                            <div class="skeleton pe-skel__tile"></div>
                        @endfor
                        @for ($i = 0; $i < $wide; $i++)
                            <div class="skeleton pe-skel__tile pe-skel__tile--wide"></div>
                        @endfor
                    </div>
                </div>
            @endforeach
        </div>
    </div>
    <div class="pe__stage" style="{{ $skUser->getProfileThemeStyle() }}"
        @if (!$skTheme) data-profile-auto="{{ $skAutoSrc }}" @endif>
        <div class="pe__card">
            <div class="pe-skel__card">
                <div class="pe-skel__banner"></div>
                <div class="skeleton pe-skel__avatar"></div>
                <div class="pe-skel__body">
                    <div class="skeleton pe-skel__line pe-skel__line--name"></div>
                    <div class="skeleton pe-skel__line"></div>
                    <div class="skeleton pe-skel__line pe-skel__line--short"></div>
                    <div class="pe-skel__chips">
                        <div class="skeleton"></div>
                        <div class="skeleton"></div>
                    </div>
                    <div class="pe-skel__rows">
                        <div class="skeleton"></div>
                        <div class="skeleton"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
