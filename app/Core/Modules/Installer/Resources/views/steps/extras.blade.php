<section class="step" data-step="key">
    <h1>{{ __('install.key.title') }}</h1>
    <p class="lead">{{ __('install.key.lead') }}</p>

    <div class="field">
        <label class="label" for="key-input">{{ __('install.key.label') }}</label>
        <div class="inp"><input class="input" id="key-input" autocomplete="off" spellcheck="false" maxlength="128"></div>
    </div>
    <p class="state" id="key-state" role="status" hidden></p>

    <div class="actions">
        <button class="btn btn--quiet" type="button" data-back>{{ __('install.common.back') }}</button>
        <button class="btn" type="button" data-next data-skip="{{ __('install.common.skip') }}" data-go="{{ __('install.common.next') }}"><span>{{ __('install.common.skip') }}</span><x-icon path="sl.linear.arrow-right" /></button>
    </div>
</section>

<section class="step" data-step="server">
    <h1>{{ __('install.server.title') }}</h1>
    <p class="lead">{{ __('install.server.lead') }}</p>

    <div class="field">
        <label class="label" for="srv-input">{{ __('install.server.address') }}</label>
        <div class="inp"><input class="input" id="srv-input" placeholder="1.2.3.4:27015" autocomplete="off" spellcheck="false" maxlength="260"></div>
    </div>
    <p class="state" id="srv-state" role="status" hidden></p>

    <div class="actions">
        <button class="btn btn--quiet" type="button" data-back>{{ __('install.common.back') }}</button>
        <button class="btn" type="button" data-next data-skip="{{ __('install.common.skip') }}" data-go="{{ __('install.common.next') }}"><span>{{ __('install.common.skip') }}</span><x-icon path="sl.linear.arrow-right" /></button>
    </div>
</section>

<section class="step" data-step="steam">
    <h1>{{ __('install.steam.title') }}</h1>
    <p class="lead">{{ __('install.steam.lead') }}</p>

    <div class="field">
        <label class="label" for="steam-input">{{ __('install.steam.label') }}</label>
        <div class="inp"><input class="input" id="steam-input" autocomplete="off" spellcheck="false" maxlength="32"></div>
    </div>
    <p class="note"><a class="link" href="https://steamcommunity.com/dev/apikey" target="_blank" rel="noopener">{{ __('install.steam.get') }}</a>. {{ __('install.steam.domain', ['host' => request()->getHost()]) }}</p>
    <p class="state" id="steam-state" role="status" hidden></p>

    <div class="actions">
        <button class="btn btn--quiet" type="button" data-back>{{ __('install.common.back') }}</button>
        <button class="btn" type="button" data-next data-skip="{{ __('install.game.install') }}" data-go="{{ __('install.game.install') }}"><span>{{ __('install.game.install') }}</span><x-icon path="sl.linear.arrow-right" /></button>
    </div>
</section>

<section class="step" data-step="cron">
    <h1>{{ __('install.cron.title') }}</h1>
    <p class="lead">{{ __('install.cron.lead') }}</p>

    <div class="codebox"><code id="cron-line">{{ $cron }}</code><button type="button" data-copy title="{{ __('install.common.copy') }}"><x-icon path="sl.linear.copy" /></button></div>
    <p class="state" id="cron-state" role="status" hidden></p>
    <p class="note note--after">{{ __('install.cron.later') }}</p>

    <div class="actions">
        <button class="btn btn--quiet" type="button" data-back>{{ __('install.common.back') }}</button>
        <button class="btn" type="button" data-next data-skip="{{ __('install.cron.skip') }}" data-go="{{ __('install.common.next') }}"><span>{{ __('install.cron.skip') }}</span><x-icon path="sl.linear.arrow-right" /></button>
    </div>
</section>
