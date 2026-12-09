{{-- Driven by profile-editor.js; uploads and colours reuse cosmetics-picker.js hooks. --}}
@php
    use Flute\Core\Enums\CosmeticKind;
    use Flute\Core\Services\CosmeticShopService;
    use Flute\Core\Services\CosmeticsService;
    use Flute\Core\Services\ProfileColorService;

    $canEquip = CosmeticsService::userCanEquip($user);
    $framesOn = CosmeticsService::framesEnabled();
    $colorsOn = CosmeticsService::colorsEnabled();

    $defaultAvatar = (string) config('profile.default_avatar', 'assets/img/no_avatar.webp');
    $defaultBanner = (string) config('profile.default_banner', 'assets/img/no_banner.webp');
    $avatarUrl = $user->getAvatarUrl() ?: asset($defaultAvatar);
    $hasBanner = !empty($user->banner) && $user->banner !== $defaultBanner;
    $hasAvatar = !empty($user->avatar) && $user->avatar !== $defaultAvatar;
    $bannerUrl = $hasBanner ? asset($user->banner) : '';
    $autoSrc = $hasBanner ? $bannerUrl : ($hasAvatar ? $avatarUrl : '');

    $frameUrl = $user->getAvatarFrame();
    $effectUrl = $user->getProfileEffectUrl();
    $uploadUrl = url('profile/cosmetics/image');
    $equipUrl = url('profile/cosmetics');
    $csrf = csrf_token();

    $roleColor = $user->getPrimaryRole()?->color;
    // A role without a colour leaves the name in the text colour; grey would read as disabled.
    $roleColor = is_string($roleColor) && $roleColor !== '' ? $roleColor : null;
    $curColor = $user->getProfileColor();
    $profileTheme = $user->getProfileTheme();
    $themeStyle = $user->getProfileThemeStyle();
    $nameVariants = $profileTheme['name'] ?? $user->getProfileColorVariants() ?? ($roleColor ? ProfileColorService::variants($roleColor) : null);
    $nameVars = $nameVariants ? '--dc-name-dark:' . $nameVariants['dark'] . ';--dc-name-light:' . $nameVariants['light'] : '';
    $roleVariants = $roleColor ? ProfileColorService::variants($roleColor) : null;
    $pickerColor = $curColor ?: ($roleColor ?? '#8e8e8e');
    $pickerSecondary = $user->getProfileColorSecondary()
        ?: (ProfileColorService::deriveSecondary($pickerColor) ?: $pickerColor);
    $presets = ['#5865F2', '#EB459E', '#F0B232', '#23A55A'];

    $pickerSpecs = [
        'frames' => [CosmeticKind::Frame, 'profile.frames.frames_section', 'avatar-frame', 'avatar', 'frames_empty'],
        'profile-frames' => [CosmeticKind::ProfileFrame, 'profile.edit.shell.sec_card_frame', 'card-frame', 'card', 'card_frames_empty'],
        'effects' => [CosmeticKind::Effect, 'profile.frames.effects_section', 'card-effect', 'effect', 'effects_empty'],
        'name-styles' => [CosmeticKind::NickStyle, 'profile.edit.shell.sec_nick_style', 'name-style', 'name', 'nick_styles_empty'],
    ];
    $pickers = [];
    foreach ($pickerSpecs as $pickerKind => [$cosKind, $titleKey, $mode, $tile, $emptyKey]) {
        if (!$cosKind->enabled()) {
            continue;
        }
        $catalog = $canEquip ? CosmeticShopService::catalog($user, $cosKind) : [];
        $pickers[$pickerKind] = [
            'kind' => $pickerKind, 'cosKind' => $cosKind->value, 'title' => __($titleKey), 'mode' => $mode, 'tile' => $tile,
            'selected' => $user->{$cosKind->userField()},
            'items' => array_map(static fn (array $i) => [
                'id' => $i['id'], 'name' => $i['name'], 'img' => $i['image'], 'class' => $i['class'],
                'price' => $i['price'], 'owned' => $i['equippable'],
                // Layer timeline for the card try-on (profile-fx.js); thumbnails keep `img`.
                'fx' => $cosKind === CosmeticKind::Effect
                    ? json_encode(\Flute\Core\Services\ProfileEffectService::resolveSpec((int) $i['id']) ?? [], JSON_UNESCAPED_SLASHES)
                    : '',
            ], $catalog),
            'empty' => __('profile.edit.shell.' . $emptyKey),
        ];
    }
    $profileFrameUrl = $user->getProfileFrame();
    $nickClass = $user->getNicknameStyleClass();

    $themedAttrs = 'data-cos-preview-card data-profile-theme-user="' . e($user->id) . '" data-auto-src="' . e($autoSrc) . '"'
        . ($profileTheme ? '' : ' data-profile-auto="' . e($autoSrc) . '"');
@endphp

<div class="pe" data-pe data-pe-mode="tiles" data-csrf="{{ $csrf }}" data-balance="{{ (float) $user->balance }}"
    data-l-unavailable="{{ __('profile.edit.shell.purchase_unavailable') }}"
    data-l-failed="{{ __('profile.edit.shell.save_failed') }}"
    data-l-purchased="{{ __('profile.edit.shell.purchased') }}">
    <aside class="pe__panel" aria-label="{{ __('profile.edit.shell.editor_title') }}">
        <div class="pe__tiles" data-pe-tiles>
            <header class="pe__panel-head">
                <h2 class="pe__title">{{ __('profile.edit.shell.editor_title') }}</h2>
            </header>
            <p class="pe__hint">{{ __('profile.edit.shell.autosave_hint') }}</p>

            <section class="pe-sec">
                <h3 class="pe-sec__title">{{ __('profile.edit.shell.sec_avatar') }}</h3>
                <div class="pe-sec__tiles">
                    <button type="button" class="pe-tile" data-cos-upload="avatar" data-url="{{ $uploadUrl }}"
                        data-csrf="{{ $csrf }}" data-tooltip="{{ __('profile.frames.change_avatar') }}"
                        aria-label="{{ __('profile.frames.change_avatar') }}">
                        <span class="pe-tile__caption" aria-hidden="true">{{ __('profile.frames.avatar') }}</span>
                        <img class="pe-tile__avatar" src="{{ $avatarUrl }}" alt="" data-us-avatar-preview>
                        <span class="pe-tile__badge"><x-icon path="sl.linear.pen" /></span>
                    </button>
                    @if ($framesOn)
                        <button type="button" class="pe-tile" data-pe-open="frames" @disabled(!$canEquip)
                            aria-label="{{ __('profile.frames.frames_section') }}" data-tooltip="{{ __('profile.frames.frames_section') }}">
                            <span class="pe-tile__caption" aria-hidden="true">{{ __('profile.frames.frames_section') }}</span>
                            <span class="pe-tile__frame-wrap">
                                <span class="pe-tile__placeholder"></span>
                                <img class="pe-tile__frame" data-pe-layer="avatar-frame" alt=""
                                    @if ($frameUrl) src="{{ $frameUrl }}" @else hidden @endif>
                            </span>
                            <span class="pe-tile__badge"><x-icon path="tb.outline.plus" /></span>
                        </button>
                    @endif
                </div>
            </section>

            <section class="pe-sec">
                <h3 class="pe-sec__title">{{ __('profile.edit.shell.sec_name') }}</h3>
                <div class="pe-sec__tiles">
                    <button type="button" class="pe-tile pe-tile--wide pe-tile--row" data-pe-open="name"
                        aria-label="{{ __('profile.edit.main.basic_information.fields.name') }}"
                        data-tooltip="{{ __('profile.edit.main.basic_information.fields.name') }}">
                        <span class="pe-tile__name {{ $nickClass }}" data-cos-preview-name data-user-name="{{ $user->id }}"
                            data-cos-role-color="{{ $roleColor }}"
                            @if ($roleVariants) data-role-dark="{{ $roleVariants['dark'] }}" data-role-light="{{ $roleVariants['light'] }}" @endif
                            style="{{ $roleColor ? '--dc-role:' . $roleColor . ';' : '' }}{{ $nameVars }}">{{ $user->name }}</span>
                        <x-icon path="sl.linear.pen" class="pe-tile__chevron" />
                    </button>
                    @isset($pickers['name-styles'])
                        <button type="button" class="pe-tile pe-tile--wide pe-tile--row" data-pe-open="name-styles" @disabled(!$canEquip)>
                            <span class="pe-tile__label">{{ __('profile.edit.shell.sec_nick_style') }}</span>
                            <x-icon path="sl.linear.alt-arrow-right" class="pe-tile__chevron" />
                        </button>
                    @endisset
                </div>
            </section>

            <section class="pe-sec">
                <h3 class="pe-sec__title">{{ __('profile.edit.shell.sec_theme') }}</h3>
                <div class="pe-sec__tiles">
                    @if ($colorsOn && $canEquip)
                        <div class="pe-tile pe-tile--theme" {!! $themedAttrs !!} style="{{ $themeStyle }}">
                            <div class="cos-color pe-colors" data-cos-color-root data-url="{{ url('profile/cosmetics/color') }}"
                                data-csrf="{{ $csrf }}" data-role-color="{{ $roleColor }}"
                                data-has-custom="{{ $curColor ? '1' : '0' }}">
                                <span class="cos-color__dot" data-cos-color-default hidden></span>
                                <div class="cos-color__custom pe-colors__stack{{ $curColor ? ' is-active' : '' }}" data-cos-color-custom-wrap>
                                    @foreach (['primary' => [$pickerColor, 'color_main'], 'secondary' => [$pickerSecondary, 'color_accent']] as $slot => [$slotValue, $slotLabel])
                                        <div class="cos-color__slot" data-cos-color-slot="{{ $slot }}"
                                            data-tooltip="{{ __('profile.edit.shell.' . $slotLabel) }}">
                                            <x-color-picker compact class="cos-color__picker" :value="$slotValue"
                                                :label="__('profile.edit.shell.' . $slotLabel)" data-cos-color-picker />
                                        </div>
                                    @endforeach
                                </div>
                                {{-- Moved into each colour popover by profile-editor.js. --}}
                                <template data-pe-color-extras>
                                    <div class="pe-color-extras">
                                        <div class="pe-color-extras__presets">
                                            <button type="button" class="pe-preset pe-preset--auto" data-cos-color-default
                                                data-tooltip="{{ __('profile.edit.shell.color_auto_hint') }}"
                                                aria-label="{{ __('profile.edit.shell.color_auto') }}">
                                                <x-icon path="sl.linear.stars-minimalistic" />
                                            </button>
                                            @foreach ($presets as $preset)
                                                <button type="button" class="pe-preset" data-pe-preset="{{ $preset }}"
                                                    style="--c:{{ $preset }}" aria-label="{{ $preset }}"></button>
                                            @endforeach
                                            <button type="button" class="pe-preset pe-eyedropper" data-pe-eyedropper hidden
                                                aria-label="{{ __('profile.edit.shell.eyedropper') }}"
                                                data-tooltip="{{ __('profile.edit.shell.eyedropper') }}">
                                                <x-icon path="sl.linear.pipette" />
                                            </button>
                                        </div>
                                        <button type="button" class="pe-color-extras__reset" data-cos-color-default>
                                            {{ __('profile.edit.shell.color_reset') }}
                                        </button>
                                    </div>
                                </template>
                            </div>
                        </div>
                    @endif
                    <div class="pe-tile pe-tile--banner" data-cos-banner-preview
                        @if ($hasBanner) style="background-image:url('{{ $bannerUrl }}')" @endif>
                        <button type="button" class="pe-tile__hit" data-cos-upload="banner" data-url="{{ $uploadUrl }}"
                            data-csrf="{{ $csrf }}" aria-label="{{ __('profile.frames.change_banner') }}"
                            data-tooltip="{{ __('profile.frames.change_banner') }}">
                            <x-icon path="sl.linear.gallery" />
                        </button>
                        @if ($hasBanner)
                            <button type="button" class="pe-tile__remove" data-cos-remove="banner" data-url="{{ $uploadUrl }}"
                                data-csrf="{{ $csrf }}" aria-label="{{ __('profile.frames.reset') }}"
                                data-tooltip="{{ __('profile.frames.reset') }}">
                                <x-icon path="tb.outline.x" />
                            </button>
                        @endif
                    </div>
                </div>
            </section>

            <section class="pe-sec">
                <h3 class="pe-sec__title">{{ __('profile.edit.shell.sec_effects') }}</h3>
                <div class="pe-sec__tiles">
                    @isset($pickers['effects'])
                        <button type="button" class="pe-tile pe-tile--effect" data-pe-open="effects" @disabled(!$canEquip)
                            aria-label="{{ __('profile.frames.effects_section') }}" data-tooltip="{{ __('profile.frames.effects_section') }}">
                            <span class="pe-tile__caption" aria-hidden="true">{{ __('profile.frames.effects_section') }}</span>
                            <span class="cos-tile__card" aria-hidden="true">
                                <span class="cos-tile__banner"></span>
                                <span class="cos-tile__dot"></span>
                                <span class="cos-tile__line"></span>
                            </span>
                            <img class="cos-tile__effect" data-pe-layer="card-effect" alt=""
                                @if ($effectUrl) src="{{ $effectUrl }}" @else hidden @endif>
                            <span class="pe-tile__badge"><x-icon path="sl.linear.stars-minimalistic" /></span>
                        </button>
                    @endisset
                    @isset($pickers['profile-frames'])
                        <button type="button" class="pe-tile pe-tile--effect" data-pe-open="profile-frames" @disabled(!$canEquip)
                            aria-label="{{ __('profile.edit.shell.sec_card_frame') }}" data-tooltip="{{ __('profile.edit.shell.sec_card_frame') }}">
                            <span class="pe-tile__caption" aria-hidden="true">{{ __('profile.edit.shell.sec_card_frame') }}</span>
                            <span class="cos-tile__mini-card" aria-hidden="true"></span>
                            <img class="cos-tile__effect" data-pe-layer="card-frame" alt=""
                                @if ($profileFrameUrl) src="{{ $profileFrameUrl }}" @else hidden @endif>
                            <span class="pe-tile__badge"><x-icon path="sl.linear.full-screen" /></span>
                        </button>
                    @endisset
                </div>
            </section>

            @if (!$canEquip)
                <p class="pe__locked">{{ __('profile.frames.locked') }}</p>
            @endif
        </div>

        <div class="pe-picker" data-pe-picker="name" hidden>
            <header class="pe-picker__head">
                <button type="button" class="pe__icon-btn" data-pe-back aria-label="{{ __('profile.edit.shell.picker_back') }}">
                    <x-icon path="sl.linear.alt-arrow-left" />
                </button>
                <h3 class="pe-picker__title">{{ __(config('profile.change_uri', true) ? 'profile.edit.shell.sec_name_address' : 'profile.edit.shell.sec_name') }}</h3>
            </header>
            <x-wire.form surface="profile.edit" action="saveProfile" data-us-dirty class="us-form pe-picker__body">
                <p class="cos-sec__hint">{{ __('profile.edit.main.basic_information.fields.name_info') }}</p>
                <div class="pe-field">
                    <label class="us-row__name" for="pe-name">{{ __('profile.edit.main.basic_information.fields.name') }}</label>
                    <x-fields.input name="name" id="pe-name" value="{{ $user->name }}" required data-field="name"
                        placeholder="{{ __('profile.edit.main.basic_information.fields.name_placeholder') }}" />
                    <span class="field-error" data-field-error="name"></span>
                </div>
                @if (config('profile.change_uri', true))
                <div class="pe-field">
                    <label class="us-row__name" for="pe-uri">{{ __('profile.edit.main.basic_information.fields.uri') }}</label>
                    <x-fields.input name="uri" id="pe-uri" value="{{ $user->uri }}" data-field="uri"
                        autocomplete="off" spellcheck="false"
                        placeholder="{{ __('profile.edit.main.basic_information.fields.uri_placeholder') }}" />
                    <span class="us-row__hint us-row__hint--url">{{ preg_replace('~^https?://~', '', rtrim((string) url('profile'), '/')) . '/' }}<b data-us-slug-preview data-fallback="{{ $user->id }}">{{ $user->uri ?: $user->id }}</b></span>
                    <span class="field-error" data-field-error="uri"></span>
                </div>
                @endif
                @include('flute::partials.profile-tabs.edit.savebar')
            </x-wire.form>
        </div>

        @foreach ($pickers as $picker)
            @include('flute::partials.profile-editor.picker', [
                'kind' => $picker['kind'], 'cosKind' => $picker['cosKind'], 'title' => $picker['title'],
                'mode' => $picker['mode'], 'endpoint' => $equipUrl, 'purchaseEndpoint' => url('profile/cosmetics/buy'),
                'items' => $picker['items'], 'selected' => $picker['selected'], 'tile' => $picker['tile'],
                'avatarUrl' => $avatarUrl, 'userName' => $user->name, 'emptyText' => $picker['empty'],
            ])
        @endforeach
    </aside>

    <div class="pe__stage" {!! $themedAttrs !!} style="{{ $themeStyle }}">
        <button type="button" class="pe__icon-btn pe__close" data-modal-close aria-label="{{ __('def.close') }}">
            <x-icon path="tb.outline.x" />
        </button>
        <div class="pe__card profile" data-profile-id="{{ $user->id }}" inert>
            @include('flute::partials.profile.header', ['user' => $user, 'sections' => [], 'statusBadges' => []])
        </div>
        <p class="pe__caption" data-pe-caption aria-live="polite" hidden>
            <span class="pe__caption-name" data-pe-caption-name></span>
            <span class="pe__caption-kind" data-pe-caption-kind></span>
        </p>
    </div>
</div>
