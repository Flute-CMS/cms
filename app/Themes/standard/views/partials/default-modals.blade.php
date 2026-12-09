{{-- The shared sheet anchored popovers borrow on a phone (FluteSheet.present). --}}
<x-modal id="flute-sheet" title=" " :inline="true"><div data-sheet-slot></div></x-modal>

{{-- Guests only: a signed-in user would hit the guest-gated /login. --}}
@if (config('auth.only_modal') && !user()->isLoggedIn())
    @php
        $authSocialOnly = config('auth.only_social', false) && !empty(social()->getAll());
    @endphp

    <x-modal id="auth-modal" class="auth-modal {{ $authSocialOnly ? 'auth-modal--social' : '' }}"
        aria-label="{{ __('auth.header.login') }}" loadUrl="{{ '/login' }}" :inline="true">
        <x-slot:skeleton>
            @if ($authSocialOnly)
                <div class="modal-skeleton modal-skeleton--auth-social">
                    <div class="skeleton modal-skeleton__auth-logo"></div>
                    <div class="skeleton modal-skeleton__auth-title"></div>
                    <div class="skeleton modal-skeleton__auth-subtitle"></div>

                    <div class="modal-skeleton__social-stack">
                        <div class="skeleton modal-skeleton__social-btn"></div>
                        <div class="skeleton modal-skeleton__social-btn"></div>
                    </div>

                    <div class="skeleton modal-skeleton__auth-note"></div>
                </div>
            @else
                <div class="modal-skeleton modal-skeleton--auth-combined">
                    <div class="skeleton modal-skeleton__auth-logo"></div>
                    <div class="skeleton modal-skeleton__auth-title"></div>
                    <div class="skeleton modal-skeleton__auth-subtitle"></div>

                    @for ($i = 0; $i < 2; $i++)
                        <div class="skeleton modal-skeleton__input"></div>
                    @endfor

                    <div class="skeleton modal-skeleton__submit"></div>
                </div>
            @endif
        </x-slot:skeleton>
    </x-modal>
@endif

@if (config('lk.only_modal'))
    <x-modal id="lk-modal" size="lk" loadUrl="{{ '/lk' }}" :inline="true">
        <x-slot:skeleton>
            <div class="modal-skeleton modal-skeleton--lk">
                <div class="skeleton modal-skeleton__lk-title"></div>

                <div class="modal-skeleton__lk-main">
                    <div class="modal-skeleton__lk-gw">
                        @for ($i = 0; $i < 4; $i++)
                            <div class="skeleton modal-skeleton__lk-gw-card"></div>
                        @endfor
                    </div>
                </div>

                <div class="modal-skeleton__lk-aside">
                    <div class="modal-skeleton__lk-presets">
                        @for ($i = 0; $i < 5; $i++)
                            <div class="skeleton modal-skeleton__lk-preset"></div>
                        @endfor
                    </div>
                    <div class="skeleton modal-skeleton__lk-amount"></div>
                    <div class="skeleton modal-skeleton__lk-submit"></div>
                </div>
            </div>
        </x-slot:skeleton>
    </x-modal>
@endif

@if (user()->isLoggedIn() && config('app.profile_enabled', true))
    <x-modal id="user-settings-modal" size="settings" class="user-settings-modal"
        aria-label="{{ __('profile.edit.settings.title') }}"
        loadUrl="{{ url('profile/settings') }}" :inline="true">
        <x-slot:skeleton>
            <div class="modal-skeleton modal-skeleton--settings" aria-hidden="true">
                <div class="modal-skeleton__settings-sidebar">
                    <div class="skeleton modal-skeleton__settings-title"></div>
                    @foreach ([3, 3, 1] as $navCount)
                        <div class="skeleton modal-skeleton__settings-group"></div>
                        @for ($i = 0; $i < $navCount; $i++)
                            <div class="skeleton modal-skeleton__settings-navitem"></div>
                        @endfor
                    @endforeach
                </div>
                <div class="modal-skeleton__settings-content">
                    <div class="modal-skeleton__settings-head">
                        <div class="skeleton modal-skeleton__settings-heading"></div>
                        <div class="skeleton modal-skeleton__settings-sub"></div>
                    </div>
                    <div class="us-skel">
                        @foreach ([2, 2] as $rowCount)
                            <div class="us-skel__group">
                                <div class="skeleton us-skel__title"></div>
                                @for ($i = 0; $i < $rowCount; $i++)
                                    <div class="us-skel__row">
                                        <div class="us-skel__label">
                                            <div class="skeleton us-skel__name"></div>
                                            <div class="skeleton us-skel__hint"></div>
                                        </div>
                                        <div class="skeleton us-skel__control"></div>
                                    </div>
                                @endfor
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </x-slot:skeleton>
    </x-modal>

    {{-- Profile editor: opened from the Cosmetics tab and the profile card; body lazy-loads. --}}
    <x-modal id="profile-editor-modal" class="profile-editor-modal"
        aria-label="{{ __('profile.edit.shell.editor_title') }}" loadUrl="{{ url('profile/editor') }}" :inline="true">
        <x-slot:skeleton>
            @include('flute::partials.profile-editor.skeleton')
        </x-slot:skeleton>
    </x-modal>

    @if (\Flute\Core\Modules\Payments\Services\BalanceTransferService::enabled())
        <x-modal id="wallet-transfer-modal" :title="__('wallet.transfer.title')" size="small"
            loadUrl="{{ url('wallet/transfer') }}" :inline="true" />
    @endif

    @push('scripts')
        @at(tt('assets/scripts/ui/user-settings.js'))
        @at(tt('assets/scripts/pages/profile-edit.js'))
        @at(tt('assets/scripts/pages/cosmetics-picker.js'))
        @at(tt('assets/scripts/pages/profile-editor.js'))
    @endpush
@endif
