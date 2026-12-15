@php
    $endpoint = $endpoint ?? null;
    $class = $class ?? null;
    $dialog = !empty($dialog) ? 'flute-elevation' : null;
    $social = app(\Flute\Core\Authorization\ElevationService::class)->socialProvider();
@endphp
<div hidden
    data-flute-elevation-i18n
    @if ($endpoint) data-endpoint="{{ $endpoint }}" @endif
    @if ($class) data-class="{{ $class }}" @endif
    @if ($dialog) data-dialog="{{ $dialog }}" @endif
    data-title="{{ __('auth.reauth.title') }}"
    data-description-password="{{ __('auth.reauth.description_password') }}"
    data-description-2fa="{{ __('auth.reauth.description_2fa') }}"
    data-description-none="{{ __('auth.reauth.description_none') }}"
    @if ($social)
        data-social-url="{{ url('/reauth/social/' . rawurlencode($social)) }}"
        data-social-label="{{ __('auth.reauth.social_button', ['provider' => $social]) }}"
        data-description-social="{{ __('auth.reauth.description_social', ['provider' => $social]) }}"
    @endif
    data-instruction-password="{{ __('auth.reauth.instruction_password') }}"
    data-instruction-2fa="{{ __('auth.reauth.instruction_2fa') }}"
    data-password-label="{{ __('auth.reauth.password_label') }}"
    data-code-label="{{ __('auth.reauth.code_label') }}"
    data-submit="{{ __('auth.reauth.submit') }}"
    data-cancel="{{ __('auth.reauth.cancel') }}"></div>
@includeWhen($dialog, 'ui::partials.elevation-dialog', ['dialog' => $dialog, 'social' => $social])
