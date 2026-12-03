{{-- The panel's login, asked where the wizard can do a chore itself: `$at` is the step it sits on. --}}
<div id="{{ $at }}-auto" hidden>
    <div class="field">
        <label class="label" for="{{ $at }}-address">{{ __('install.connect.address') }}</label>
        <div class="inp"><input class="input" id="{{ $at }}-address" autocomplete="off" spellcheck="false" maxlength="80"></div>
    </div>
    <div class="field">
        <label class="label" for="{{ $at }}-login">{{ __('install.connect.login') }}</label>
        <div class="inp"><input class="input" id="{{ $at }}-login" autocomplete="off" spellcheck="false" maxlength="64"></div>
    </div>
    <div class="field">
        <label class="label" for="{{ $at }}-secret">{{ __('install.connect.secret') }}</label>
        <div class="inp"><input class="input" id="{{ $at }}-secret" type="password" autocomplete="off" maxlength="128"></div>
    </div>
    @if ($at === 'db')
        <div class="field" id="db-site-row" hidden>
            <span class="label" id="db-site-label">{{ __('install.connect.site') }}</span>
            <div class="pick" id="db-site">
                <button class="pick__now" type="button" aria-haspopup="listbox" aria-expanded="false" aria-labelledby="db-site-label"><span></span><x-icon path="sl.linear.alt-arrow-down" /></button>
                <div class="pick__list" role="listbox" aria-labelledby="db-site-label" hidden></div>
            </div>
        </div>
    @endif
    <p class="note" id="{{ $at }}-hint"></p>
    <p class="state" id="{{ $at }}-auto-state" role="status" hidden></p>
    <div class="actions">
        @if ($at === 'db')
            <button class="btn btn--quiet" type="button" data-goto="host">{{ __('install.common.back') }}</button>
        @endif
        <button class="btn" type="button" id="{{ $at }}-auto-go">{{ __($at === 'db' ? 'install.connect.go' : 'install.connect.ext_go') }}<x-icon path="sl.linear.arrow-right" /></button>
    </div>
</div>
