@php
    $driver = $db['driver'] ?? ($drivers[0] ?? 'mysql');
    $kinds = ['mysql' => 'MySQL / MariaDB', 'pgsql' => 'PostgreSQL'];
@endphp
<section class="step" data-step="db">
    <h1>{{ __('install.db.title') }}</h1>
    <p class="lead" id="db-lead" data-manual="{{ __('install.db.lead') }}" data-auto="{{ __('install.connect.lead') }}">{{ __('install.db.lead') }}</p>

    <div class="seg" id="db-mode" role="group" hidden>
        <button type="button" data-mode="auto" aria-pressed="false"></button>
        <button type="button" data-mode="manual" aria-pressed="true">{{ __('install.connect.manual') }}</button>
    </div>
    @include('installer::steps.connect', ['at' => 'db'])

    <div id="db-manual">
    <div id="db-form">
        <div class="field">
            <label class="label" for="db-name">{{ __('install.db.name') }}</label>
            <div class="inp"><input class="input" id="db-name" name="database" value="{{ $db['database'] ?? '' }}" placeholder="flute" autocomplete="off" spellcheck="false"></div>
        </div>
        <div class="field">
            <label class="label" for="db-user">{{ __('install.db.user') }}</label>
            <div class="inp"><input class="input" id="db-user" name="username" value="{{ $db['username'] ?? '' }}" placeholder="flute" autocomplete="off" spellcheck="false"></div>
        </div>
        <div class="field">
            <label class="label" for="db-pass">{{ __('install.db.password') }}</label>
            <div class="inp"><input class="input" id="db-pass" name="password" type="password" placeholder="{{ __('install.db.password_ph') }}" autocomplete="new-password"></div>
        </div>
        <div class="facts facts--tight" id="db-host-fact">
            <div>{{ __('install.db.host') }}<b id="db-host-value"></b><button class="link" type="button" data-reveal="db-more">{{ __('install.common.change') }}</button></div>
        </div>
        <div id="db-more" hidden>
            @if (count($drivers) > 1)
            <div class="seg" role="group" aria-label="{{ __('install.db.kind') }}">
                @foreach ($kinds as $key => $name)
                    @if (in_array($key, $drivers, true))
                        <button type="button" data-db="{{ $key }}" aria-pressed="{{ $key === $driver ? 'true' : 'false' }}">{{ $name }}</button>
                    @endif
                @endforeach
            </div>
            @endif
            <div class="row">
                <div class="field">
                    <label class="label" for="db-host">{{ __('install.db.host') }}</label>
                    <div class="inp"><input class="input" id="db-host" name="host" value="{{ $db['host'] ?? 'localhost' }}" autocomplete="off" spellcheck="false"></div>
                </div>
                <div class="field">
                    <label class="label" for="db-port">{{ __('install.db.port') }}</label>
                    <div class="inp"><input class="input" id="db-port" name="port" value="{{ $db['port'] ?? ($driver === 'pgsql' ? '5432' : '3306') }}" inputmode="numeric" autocomplete="off"></div>
                </div>
            </div>
        </div>
        <div class="field" id="db-owner-field" @if (empty($dbLost)) hidden @endif>
            <label class="label" for="db-owner">{{ __('install.db.owner_password') }}</label>
            <div class="inp"><input class="input" id="db-owner" name="owner_password" type="password" autocomplete="current-password"></div>
        </div>
    </div>

    <p class="state" id="db-state" role="status"></p>
    <div class="actions">
        <button class="btn btn--quiet" type="button" data-goto="host">{{ __('install.common.back') }}</button>
        <button class="btn" type="button" data-next id="db-next" disabled>{{ __('install.common.next') }}<x-icon path="sl.linear.arrow-right" /></button>
    </div>
    </div>
</section>
