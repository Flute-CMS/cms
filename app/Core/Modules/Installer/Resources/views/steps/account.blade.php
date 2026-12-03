<section class="step" data-step="you">
    <h1>{{ __('install.you.title') }}</h1>
    <p class="lead">{{ __('install.you.lead') }}</p>

    <div class="field">
        <label class="label" for="you-email">{{ __('install.you.email') }}</label>
        <div class="inp"><input class="input" id="you-email" type="email" value="{{ $email }}" placeholder="you@example.com" autocomplete="email" spellcheck="false"></div>
    </div>
    <div class="field">
        <label class="label" for="you-pass">{{ __('install.you.password') }}</label>
        <div class="inp inp--action">
            <input class="input" id="you-pass" type="text" placeholder="{{ __('install.you.password_ph') }}" autocomplete="new-password" spellcheck="false">
            <button type="button" class="inp__btn" id="you-generate">{{ __('install.you.generate') }}</button>
        </div>
    </div>
    <div class="field">
        <label class="label" for="you-site">{{ __('install.you.site') }}</label>
        <div class="inp"><input class="input" id="you-site" value="{{ $siteName }}" placeholder="{{ __('install.you.site_ph') }}" autocomplete="off" maxlength="100"></div>
    </div>

    <div class="facts">
        <div data-fact="login">
            {{ __('install.you.login') }}<b id="you-login-value"></b>
            <button class="link" type="button" data-reveal="you-login-row">{{ __('install.common.change') }}</button>
        </div>
        <div data-fact="url">
            {{ __('install.you.url') }}<b id="you-url-value">{{ $siteUrl }}</b>
            <button class="link" type="button" data-reveal="you-url-row">{{ __('install.common.change') }}</button>
        </div>
    </div>
    <div class="field field--revealed" id="you-login-row" hidden>
        <label class="label" for="you-login">{{ __('install.you.login') }}</label>
        <div class="inp"><input class="input" id="you-login" value="{{ $login }}" autocomplete="off" spellcheck="false" maxlength="20"></div>
    </div>
    <div class="field field--revealed" id="you-url-row" hidden>
        <label class="label" for="you-url">{{ __('install.you.url') }}</label>
        <div class="inp"><input class="input" id="you-url" value="{{ $siteUrl }}" autocomplete="off" spellcheck="false"></div>
    </div>

    <p class="state" id="you-state" role="status" hidden></p>
    <div class="actions">
        <button class="btn btn--quiet" type="button" data-back>{{ __('install.common.back') }}</button>
        <button class="btn" type="button" data-next id="you-next" disabled>{{ __('install.common.next') }}<x-icon path="sl.linear.arrow-right" /></button>
    </div>
</section>
