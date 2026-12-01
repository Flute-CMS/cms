{{-- "Accept the terms" step of the login surface; shown from session state only (LoginFlow). --}}
@php($endpoint = url(route('wire.action')) . '?_surface=auth.login&_action=acceptConsent')
<div class="auth-login-native" yoyo:ignore data-wire-fragment="form" data-wire-surface="auth.login">
    <form class="legal-consent-step" method="post" novalidate yoyo:ignore action="{{ $endpoint }}"
        data-wire-surface="auth.login" data-wire-action="acceptConsent" data-auth-step="consent">
        <input type="hidden" name="_csrf_token" value="{{ csrf_token() }}">
        <x-typography variant="h4" as="h2" class="legal-consent-step__title">{{ __('legal.consent.step_title') }}</x-typography>
        <p class="legal-consent-step__text">{{ __('legal.consent.step_text') }}</p>
        <x-legal-consent :documents="$documents" id="login-legal-consent" />
        <div class="legal-consent-step__actions">
            <x-button type="tertiary" htmlType="button" data-wire-surface="auth.login" data-wire-action="cancelConsent">
                {{ __('def.back') }}
            </x-button>
            <x-button type="accent" withLoading submit>
                {{ __('legal.consent.accept') }}
            </x-button>
        </div>
    </form>
</div>
