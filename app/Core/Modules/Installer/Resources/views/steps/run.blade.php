<section class="step" data-step="run">
    <h1 id="run-title" data-running="{{ __('install.run.title') }}" data-failed="{{ __('install.run.failed') }}">{{ __('install.run.title') }}</h1>
    <p class="lead">{{ __('install.run.lead') }}</p>

    <div class="meter" aria-hidden="true"><b id="run-pct">0</b><i>%</i></div>
    <p class="meter__now" id="run-now" role="status"></p>
    <ul class="stages" id="stages" aria-hidden="true">
        @foreach (['database', 'schema', 'tables', 'account', 'starter', 'extras', 'finish'] as $stage)
            <li data-stage="{{ $stage }}"></li>
        @endforeach
    </ul>

    <p class="state" id="run-state" role="alert" hidden></p>
    <div class="actions" id="run-actions" hidden>
        <button class="btn" type="button" data-retry><x-icon path="sl.linear.refresh" />{{ __('install.run.retry') }}</button>
        <button class="btn btn--quiet" type="button" data-fix>{{ __('install.run.fix') }}</button>
    </div>
</section>

<section class="step" data-step="done">
    <h1 id="done-title"></h1>
    <p class="lead" id="done-lead" data-in="{{ __('install.done.lead_in') }}" data-out="{{ __('install.done.lead_out') }}"></p>

    <p class="note" id="done-draft" hidden></p>
    <p class="state" id="done-mods" role="status" hidden></p>
    <p class="note">{{ __('install.done.next') }}</p>
    <div class="actions actions--first">
        <a class="btn" id="done-site" href="/" hidden>{{ __('install.done.site') }}<x-icon path="sl.linear.arrow-right" /></a>
        <a class="btn" id="done-admin" href="/admin">{{ __('install.done.admin') }}<x-icon path="sl.linear.arrow-right" /></a>
        <a class="btn btn--quiet" id="done-studio" href="/?studio=1" hidden>{{ __('install.done.studio') }}</a>
        <a class="btn btn--quiet" id="done-steam" href="{{ url('/profile/social/bind/Steam') }}" hidden>{{ __('install.done.steam') }}</a>
    </div>
</section>
