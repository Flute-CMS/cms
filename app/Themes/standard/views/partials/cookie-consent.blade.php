@php
    $ccText = \Flute\Core\Legal\CookieConsent::text();
    $ccPrivacy = app(\Flute\Core\Legal\LegalDocuments::class)->url('privacy');
@endphp
{{-- Rendered for every visitor (anonymous pages may be cached); consent.js reveals it while undecided. --}}
<section class="cookie-consent" data-cookie-consent role="region" aria-label="{{ __('legal.cookie.label') }}" hidden>
    <p class="cookie-consent__text">
        {{ $ccText }}
        <a hx-boost="true" hx-target="#main" hx-swap="outerHTML transition:true" href="{{ $ccPrivacy }}">{{ __('legal.cookie.more') }}</a>
    </p>
    <div class="cookie-consent__actions">
        <x-button type="tertiary" size="small" data-consent-choice="necessary">
            {{ __('legal.cookie.necessary') }}
        </x-button>
        <x-button type="primary" size="small" data-consent-choice="all">
            {{ __('legal.cookie.accept') }}
        </x-button>
    </div>
</section>
