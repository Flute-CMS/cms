@php
    /**
     * data-wire-surface/fragment for FluteUI.components.reload; initial HTML is the server's (TwoFactorWireSurface::renderFragment()).
     */
    $tfaUser = $user ?? user()->getCurrentUser();
    $tfaService = app(\Flute\Core\Services\TwoFactorService::class);
    $tfaTempSecret = session()->get('2fa_temp_secret');
    $tfaTempCodes = session()->get('2fa_temp_codes');
@endphp

<div yoyo:ignore
     data-wire-surface="{{ \Flute\Core\Wire\Surfaces\TwoFactorWireSurface::SURFACE_ID }}"
     data-wire-fragment="{{ \Flute\Core\Wire\Surfaces\TwoFactorWireSurface::FRAGMENT_ID }}">
    @include('flute::components.profile-tabs.edit.two-factor', [
        'user' => $tfaUser,
        'isEnabled' => $tfaUser->hasTwoFactorEnabled(),
        'native' => true,
        'showSetup' => (bool) session()->get('2fa_setup_active', false) && $tfaTempSecret,
        'tempSecret' => $tfaTempSecret,
        'tempRecoveryCodes' => $tfaTempCodes,
        'showRecoveryCodes' => (bool) session()->get('2fa_show_recovery', false) && $tfaTempCodes,
        'qrCodeUri' => $tfaTempSecret ? $tfaService->getQrCodeUri($tfaUser, $tfaTempSecret) : null,
        'verificationCode' => null,
    ])
</div>
