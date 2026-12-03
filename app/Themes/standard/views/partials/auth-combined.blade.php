@php
    $active = ($active ?? 'login') === 'register' ? 'register' : 'login';
    $layout = $layout ?? 'modal';
    $allowStandardAuth =
        $allowStandardAuth ??
        (!config('auth.only_social', false) || (config('auth.only_social', false) && sizeof(social()->getAll()) === 0));
    $hasSocial = !empty(social()->getAll());
    // Up to three providers read best as full-width buttons; more collapse to one icon row.
    $socialVariant = count(social()->getAll()) > 3 ? 'icons' : 'stack';
    $appName = transConfig('app.name');
    $brand = site_brand();

    $legalDocs = app(\Flute\Core\Legal\LegalDocuments::class);
    $termsLink = '<a href="' . e($legalDocs->url('terms')) . '" target="_blank" rel="noopener">' . e(__('auth.modal.terms')) . '</a>';
    $privacyLink = '<a href="' . e($legalDocs->url('privacy')) . '" target="_blank" rel="noopener">' . e(__('auth.modal.privacy')) . '</a>';
    $terms = __('auth.modal.terms_agree', [':terms' => $termsLink, ':privacy' => $privacyLink]);
    // An explicit tick replaces the passive line.
    $consentAsked = app(\Flute\Core\Legal\Consents::class)->required() !== [];
    // A parked login (second factor, consent) is finished here even when password sign-in is off.
    $loginFlow = app(\Flute\Core\Modules\Auth\Wire\LoginFlow::class);
    $pendingStep = $loginFlow->isConsentPending() || $loginFlow->isTwoFactorPending();
@endphp

@if (!$allowStandardAuth && $hasSocial && $pendingStep)
    <div class="auth-social-only">
        {!! app(\Flute\Core\Modules\Auth\Wire\LoginWireSurface::class)->renderFragment('form', \Flute\Core\Wire\WireContext::fromRequest()) !!}
    </div>
@elseif (!$allowStandardAuth && $hasSocial)
    <div class="auth-social-only">
        @if (!empty($brand['logo']['dark']))
            <img class="auth-brand auth-brand--dark" src="{{ asset($brand['logo']['dark']) }}" alt="{{ $appName }}" />
            <img class="auth-brand auth-brand--light" src="{{ asset($brand['logo']['light']) }}" alt="{{ $appName }}" />
        @endif

        <header class="auth-pane__header">
            <h2>@t('auth.modal.social_only_title')</h2>
            <p>@t('auth.modal.social_only_subtitle')</p>
        </header>

        @include('flute::partials.social-login', ['variant' => 'stack'])

        <p class="auth-terms">@t('auth.modal.social_only_note')</p>
    </div>
@else
    <div class="auth-combined auth-combined--{{ $layout }}">
        <div class="auth-combined__form">
            @if (!empty($brand['logo']['dark']))
                <img class="auth-brand auth-brand--dark" src="{{ asset($brand['logo']['dark']) }}" alt="{{ $appName }}" />
                <img class="auth-brand auth-brand--light" src="{{ asset($brand['logo']['light']) }}" alt="{{ $appName }}" />
            @endif

            <section class="auth-pane" data-auth-pane="login" @if ($active !== 'login') hidden @endif>
                <header class="auth-pane__header">
                    <h2>@t('auth.header.login')</h2>
                    <p>
                        @t('auth.no_account')
                        <button type="button" class="auth-switch" data-auth-switch="register">@t('def.register')</button>
                    </p>
                </header>

                @php
                    // LoginWireSurface: the step (credentials with the social buttons, 2FA, consent)
                    // comes from the session only, never from the client.
                    $loginSurface = app(\Flute\Core\Modules\Auth\Wire\LoginWireSurface::class);
                    $loginContext = \Flute\Core\Wire\WireContext::fromRequest();
                @endphp
                {!! $loginSurface->renderFragment('form', $loginContext) !!}

                @if ($hasSocial && !$consentAsked)
                    <p class="auth-terms">{!! $terms !!}</p>
                @endif
            </section>

            <section class="auth-pane" data-auth-pane="register" @if ($active !== 'register') hidden @endif>
                <header class="auth-pane__header">
                    <h2>@t('auth.header.register')</h2>
                    <p>
                        @t('auth.have_account')
                        <button type="button" class="auth-switch" data-auth-switch="login">@t('def.login')</button>
                    </p>
                </header>

                @if ($hasSocial)
                    @include('flute::partials.social-login', ['variant' => $socialVariant])
                    <div class="auth-divider">@t('def.or')</div>
                @endif

                @php
                    // RegisterFormRenderingEvent fills module slots before native partial.
                    $registerFormEvent = new \Flute\Core\Modules\Auth\Events\RegisterFormRenderingEvent([
                        'name' => '',
                        'email' => '',
                        'login' => '',
                    ]);
                    events()->dispatch($registerFormEvent, \Flute\Core\Modules\Auth\Events\RegisterFormRenderingEvent::NAME);
                @endphp
                @include('flute::components.auth.register-native', [
                    'native' => true,
                    'formEvent' => $registerFormEvent,
                    'token' => request()->input('token'),
                ])

                @if (!$consentAsked)
                    <p class="auth-terms">{!! $terms !!}</p>
                @endif
            </section>
        </div>

        @if ($layout === 'page')
            @include('flute::partials.auth-aside')
        @endif
    </div>
@endif
