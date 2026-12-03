{{-- 2FA: status line with one action; setup is two numbered steps, recovery codes shown once. --}}
@php($tfaIdle = !$showSetup && !$showRecoveryCodes)
<div class="tfa" id="two-factor-settings">
    <div class="us-row tfa__status">
        <div class="us-row__label">
            <span class="us-row__name">{{ __('profile.two_factor.title') }}</span>
            <span class="tfa__state {{ $isEnabled ? 'is-on' : '' }}">
                {{ __($isEnabled ? 'profile.two_factor.status_enabled' : 'profile.two_factor.status_disabled') }}
                @if ($isEnabled && $user->two_factor_confirmed_at)
                    <span class="tfa__state-meta">· {{ __('profile.two_factor.last_enabled', ['date' => carbon($user->two_factor_confirmed_at)->diffForHumans()]) }}</span>
                @endif
            </span>
            <span class="us-row__hint">{{ __('profile.edit.shell.two_factor_hint') }}</span>
        </div>

        @if ($tfaIdle && !$isEnabled)
            <x-button type="primary" size="small" class="w-auto" yoyo:ignore
                data-wire-surface="profile.two-factor" data-wire-action="startSetup">
                {{ __('auth.two_factor.enable') }}
            </x-button>
        @elseif ($tfaIdle && $isEnabled)
            <div class="us-row__actions">
                <x-button type="tertiary" size="small" class="w-auto" yoyo:ignore
                    data-wire-surface="profile.two-factor" data-wire-action="regenerateRecoveryCodes"
                    data-wire-prompt="{{ __('auth.two_factor.enter_code_description') }}">
                    {{ __('auth.two_factor.regenerate_codes') }}
                </x-button>
                <x-button type="danger-soft" size="small" class="w-auto" yoyo:ignore
                    data-wire-surface="profile.two-factor" data-wire-action="disable" data-wire-param-confirmed="1"
                    data-wire-confirm="{{ __('auth.two_factor.confirm_disable') }}"
                    data-wire-prompt="{{ __('auth.two_factor.enter_code_description') }}">
                    {{ __('auth.two_factor.disable') }}
                </x-button>
            </div>
        @endif
    </div>

    @if ($showSetup && $tempSecret)
        <ol class="tfa__steps">
            <li class="tfa__step">
                <span class="tfa__step-num" aria-hidden="true">1</span>
                <div class="tfa__step-body">
                    <p class="tfa__step-text">{{ __('auth.two_factor.setup_description') }}</p>
                    <div class="tfa__scan">
                        <div class="tfa__qr" data-qr-uri="{{ $qrCodeUri }}" role="img"
                            aria-label="{{ __('auth.two_factor.setup') }}"></div>
                        <script @nonce>
                            (function () {
                                var el = document.querySelector('.tfa__qr[data-qr-uri]');
                                if (el && window.QRCode) {
                                    new QRCode(el, { text: el.dataset.qrUri, width: 152, height: 152, correctLevel: QRCode.CorrectLevel.M });
                                }
                            })();
                        </script>
                        <div class="tfa__key">
                            <span class="tfa__label">{{ __('auth.two_factor.secret_key') }}</span>
                            <div class="tfa__secret-row">
                                <code class="tfa__secret">{{ $tempSecret }}</code>
                                <x-button type="tertiary" size="small" iconOnly :data-copy="$tempSecret"
                                    :data-tooltip="__('def.copy')" :aria-label="__('def.copy')">
                                    <x-icon path="sl.linear.copy" aria-hidden="true" />
                                </x-button>
                            </div>
                        </div>
                    </div>
                </div>
            </li>

            <li class="tfa__step">
                <span class="tfa__step-num" aria-hidden="true">2</span>
                <div class="tfa__step-body">
                    <x-wire.form surface="profile.two-factor" action="confirmSetup" class="tfa__confirm">
                        <span class="tfa__label">{{ __('auth.two_factor.verify_code') }}</span>
                        <span class="us-row__hint">{{ __('auth.two_factor.enter_code_description') }}</span>
                        <x-fields.otp-input name="verificationCode" :length="6" value="{{ $verificationCode ?? '' }}" />
                        <span class="tfa__error" data-field-error="verificationCode"></span>

                        <div class="tfa__actions">
                            <x-button type="ghost" size="small" class="w-auto" yoyo:ignore
                                data-wire-surface="profile.two-factor" data-wire-action="cancelSetup">
                                {{ __('def.cancel') }}
                            </x-button>
                            <x-button type="primary" size="small" class="w-auto" submit>
                                {{ __('auth.two_factor.verify') }}
                            </x-button>
                        </div>
                    </x-wire.form>
                </div>
            </li>
        </ol>
    @endif

    @if ($showRecoveryCodes && $tempRecoveryCodes)
        <div class="tfa__recovery">
            <span class="tfa__label">{{ __('auth.two_factor.recovery_codes') }}</span>
            <p class="tfa__step-text">
                {{ __('auth.two_factor.recovery_codes_description') }}
                {{ __('auth.two_factor.recovery_codes_warning') }}
            </p>

            <div class="tfa__codes">
                @foreach ($tempRecoveryCodes as $code)
                    <code>{{ $code }}</code>
                @endforeach
            </div>

            @php($tfaCodesText = implode("\n", $tempRecoveryCodes))
            <div class="tfa__actions">
                <x-button type="tertiary" size="small" class="w-auto" :data-copy="$tfaCodesText">
                    <x-icon path="sl.linear.copy" aria-hidden="true" />
                    {{ __('auth.two_factor.copy_codes') }}
                </x-button>
                <x-button type="tertiary" size="small" class="w-auto" download="2fa-recovery-codes.txt"
                    :href="'data:text/plain;charset=utf-8,' . rawurlencode($tfaCodesText)">
                    <x-icon path="sl.linear.download-minimalistic" aria-hidden="true" />
                    {{ __('auth.two_factor.download_codes') }}
                </x-button>
                <x-button type="primary" size="small" class="w-auto tfa__done" yoyo:ignore
                    data-wire-surface="profile.two-factor" data-wire-action="closeRecoveryCodes">
                    {{ __('def.done') }}
                </x-button>
            </div>
        </div>
    @endif
</div>
