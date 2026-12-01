@php
    $panelNames = array_column($panels, 'name', 'key');
    $problem = $check['problems'][0] ?? null;
    $resume = $db !== null && in_array('database', $done, true);
    $boot = [
        'csrf' => csrf_token(),
        'lang' => $lang,
        'ok' => $check['ok'],
        'groups' => $check['groups'],
        'advice' => $check['advice'] !== [],
        'panel' => $panel,
        'panels' => array_column($panels, null, 'key'),
        'drivers' => $drivers,
        'driver' => $db['driver'] ?? ($drivers[0] ?? 'mysql'),
        'resume' => $resume,
        'cron' => $cron,
        'connect' => $connect,
        'missing' => in_array('ext', array_column($check['problems'], 'kind'), true),
        'timezone' => $timezone,
        'done' => $done,
        'signedIn' => $signedIn,
        'dbLost' => $dbLost ?? false,
        'starters' => array_column($starters, null, 'key'),
        'covers' => array_map(static fn (array $s): ?string => $s['cover'] ? asset($s['cover']) : null, array_column($starters, null, 'key')),
        'routes' => [
            'check' => route('installer.check'),
            'database' => route('installer.database'),
            'language' => route('installer.language'),
            'key' => route('installer.key'),
            'modules' => route('installer.modules'),
            'server' => route('installer.server'),
            'cron' => route('installer.cron'),
            'panel' => route('installer.panel'),
            'run' => url('/install/run')->get(),
        ],
        't' => [
            'busy' => __('install.db.busy'),
            'checking' => __('install.common.checking'),
            'saved' => __('install.db.saved'),
            'lost' => __('install.common.lost'),
            'still' => __('install.check.still'),
            'welcome' => __('install.game.welcome'),
            'preview' => __('install.you.preview'),
            'building' => __('install.run.building'),
            'slow' => __('install.run.slow'),
            'done' => __('install.done.title'),
            'ready' => __('install.done.ready'),
            'connect' => [
                'via' => __('install.connect.via'),
                'pick' => __('install.connect.pick'),
                'no_sites' => __('install.connect.no_sites'),
                'hint' => ['hestia' => __('install.connect.hint_hestia'), 'plesk' => __('install.connect.hint_plesk')],
                'note' => __('install.connect.note'),
                'busy' => __('install.connect.busy'),
                'made' => __('install.connect.made'),
                'made_cron' => __('install.connect.made_cron'),
                'ext_via' => __('install.connect.ext_via'),
                'ext_busy' => __('install.connect.ext_busy'),
                'ext_left' => __('install.connect.ext_left'),
            ],
            'x' => [
                'online' => __('install.server.online'),
                'offline' => __('install.server.offline'),
                'bad' => __('install.server.bad'),
                'steam_ok' => __('install.steam.ok'),
                'steam_bad' => __('install.steam.bad'),
                'cron_wait' => __('install.cron.waiting'),
                'cron_ok' => __('install.cron.ok'),
                'cron_added' => __('install.cron.added'),
                'mods_run' => __('install.done.mods_run'),
                'mods_ok' => __('install.done.mods_ok'),
                'mods_unbound' => __('install.done.mods_unbound'),
                'mods_bad' => __('install.done.mods_bad'),
                'recommended' => __('install.key.mods_recommended'),
            ],
            'err' => ['email' => __('install.you.err.email'), 'password' => __('install.you.err.password'), 'login' => __('install.you.err.login')],
            'draft' => __('install.done.draft'),
            'owner' => __('install.you.owner'),
            'stages' => [
                'database' => __('install.run.database'),
                'schema' => __('install.run.schema'),
                'tables' => __('install.run.tables'),
                'account' => __('install.run.account'),
                'starter' => __('install.run.starter'),
                'extras' => __('install.run.extras'),
                'finish' => __('install.run.finish'),
            ],
        ],
    ];
@endphp
<!DOCTYPE html>
<html lang="{{ $lang }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ __('install.title') }}</title>
    <link rel="icon" type="image/x-icon" href="@asset('favicon.ico')">
    <link rel="stylesheet" href="@asset('assets/fonts/onest/onest.css')">
    @at(path('app/Core/Modules/Installer/Resources/assets/sass/installer.scss'))
</head>
<body class="installer-app is-intro">
    <div class="backdrop" id="backdrop" aria-hidden="true"></div>
    <div class="aura" data-src="@asset('assets/js/libs/paper-shaders.js')" aria-hidden="true"></div>
    <div class="brand">
        <x-flute-logo uid="install-logo" :size="40" speed="0.9" title="Flute" class="brand__mark" />
        <span class="brand__word" aria-hidden="true">@foreach (str_split('Flute') as $i => $letter)<i style="--i: {{ $i }}">{{ $letter }}</i>@endforeach</span>
    </div>

    <ul class="intro" id="intro" aria-live="polite">
        @foreach ($check['groups'] as $i => $group)
            <li class="intro__item {{ $group['ok'] ? '' : 'is-bad' }}" style="--i: {{ $i }}">
                <x-icon path="{{ $group['ok'] ? 'sl.linear.check-circle' : 'sl.linear.danger-circle' }}" />
                {{ $group['label'] }}
            </li>
        @endforeach
    </ul>

    <div class="topbar">
        @php $now = array_column($languages, null, 'code')[$lang] ?? null; @endphp
        <button type="button" class="langbtn" data-goto="lang" title="{{ __('install.common.language') }}">
            @if ($now && $now['flag'])
                <img src="{{ $now['flag'] }}" alt="" width="20" height="14">
            @endif
            {{ $now['name'] ?? strtoupper($lang) }}
        </button>
    </div>

    <div class="app">
        <main class="left">
            <ol class="rail" id="rail" aria-hidden="true">
                @foreach (['db', 'you', 'game', 'key', 'server', 'steam', 'cron', 'run'] as $key)
                    <li data-rail="{{ $key }}"></li>
                @endforeach
            </ol>

            @include('installer::steps.start')
            @include('installer::steps.check')
            @include('installer::steps.database')
            @include('installer::steps.account')
            @include('installer::steps.game')
            @include('installer::steps.extras')
            @include('installer::steps.run')
        </main>

        <aside class="stage">
            <div class="layer" id="layer-guide">@include('installer::stage.guides')</div>
            <div class="layer" id="layer-pass">@include('installer::stage.pass')</div>
            @include('installer::stage.extras')
            <div class="layer" id="layer-preview">@include('installer::stage.preview')</div>
        </aside>

        @include('installer::stage.link')
    </div>

    @foreach (['ok' => 'check-circle', 'bad' => 'danger-circle', 'busy' => 'refresh', 'info' => 'info-circle', 'copied' => 'check-read', 'tick' => 'unread', 'copy' => 'copy'] as $name => $icon)
        <template id="ic-{{ $name }}"><x-icon path="sl.linear.{{ $icon }}" /></template>
    @endforeach

    <script type="application/json" id="install-boot">@json($boot)</script>
    @at(path('app/Core/UI/Resources/assets/fx/shader.js'))
    @at(path('app/Core/Modules/Installer/Resources/assets/js/installer-core.js'))
    @at(path('app/Core/Modules/Installer/Resources/assets/js/installer-steps.js'))
    @at(path('app/Core/Modules/Installer/Resources/assets/js/installer-panel.js'))
    @at(path('app/Core/Modules/Installer/Resources/assets/js/installer-scenes.js'))
    @at(path('app/Core/Modules/Installer/Resources/assets/js/installer-extras.js'))
    @at(path('app/Core/Modules/Installer/Resources/assets/js/installer-run.js'))
</body>
</html>
