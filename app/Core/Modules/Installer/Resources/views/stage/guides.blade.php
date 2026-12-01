@php
    $version = PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION;
    $missing = [];
    foreach ($check['problems'] as $row) {
        if ($row['kind'] === 'ext') {
            $missing[] = \Flute\Core\Modules\Installer\Services\PanelConnect::package($row['name']);
        }
    }
    $missing = implode(' ', array_unique($missing));
    $shell = ['hestia', 'own'];
    $ini = implode("\n", array_column(array_filter($check['advice'], static fn (array $row): bool => $row['target'] === 'php.ini'), 'fix'));
@endphp
@foreach ($panels as $row)
    @php
        $key = $row['key'];
        $shot = $panelService->shot($key, 'db', $lang);
        $clip = $panelService->clip($key, 'db', $lang);
        $extShot = $panelService->shot($key, 'php', $lang);
        $extClip = $panelService->clip($key, 'php', $lang);
    @endphp
    <div class="guide" data-guide="db" data-for="{{ $key }}" hidden>
        <p class="guide__over">{{ __('install.db.guide') }}</p>
        <h2>@if ($row['logo'])<img src="@asset($row['logo'])" alt="" width="22" height="22">@endif{{ $row['name'] }}<button class="link" type="button" data-goto="host">{{ __('install.common.change') }}</button></h2>
        <ol>
            @foreach ($panelService->steps($key, 'db') as $line)
                <li>{{ $line }}</li>
            @endforeach
            <li>{{ __('install.panels.last') }}</li>
        </ol>
        @if ($row['prefix'] !== '')
            <p class="guide__note">{{ __('install.db.prefix_note', ['prefix' => $row['prefix']]) }}</p>
        @endif
        @if ($clip)
            @include('installer::stage.clip', ['clip' => $clip, 'poster' => $clip['poster'] ?? $shot])
        @elseif ($shot)
            <figure class="shot"><img src="@asset($shot)" alt="" loading="lazy"></figure>
        @elseif ($key === 'own')
            <div class="codebox"><code id="guide-sql"></code><button type="button" data-copy title="{{ __('install.common.copy') }}"><x-icon path="sl.linear.copy" /></button></div>
        @endif
        @if ($key !== 'own')
            <p class="guide__foot">{{ __('install.db.guide_note') }}</p>
        @endif
    </div>

    <div class="guide" data-guide="ext" data-for="{{ $key }}" hidden>
        <p class="guide__over">{{ __('install.check.guide') }}</p>
        <h2>@if ($row['logo'])<img src="@asset($row['logo'])" alt="" width="22" height="22">@endif{{ $row['name'] }}<button class="link" type="button" data-goto="host">{{ __('install.common.change') }}</button></h2>
        <ol>
            @foreach ($panelService->steps($key, 'ext') as $line)
                <li>{{ $line }}</li>
            @endforeach
            <li>{{ __('install.panels.back') }}</li>
        </ol>
        @if (in_array($key, $shell, true) && $missing)
            <div class="codebox"><code>sudo apt install {{ $missing }} && sudo systemctl restart php{{ $version }}-fpm</code><button type="button" data-copy title="{{ __('install.common.copy') }}"><x-icon path="sl.linear.copy" /></button></div>
        @elseif ($extClip)
            @include('installer::stage.clip', ['clip' => $extClip, 'poster' => $extClip['poster'] ?? $extShot])
        @elseif ($extShot)
            <figure class="shot"><img src="@asset($extShot)" alt="" loading="lazy"></figure>
        @endif
    </div>

    <div class="guide" data-guide="speed" data-for="{{ $key }}" hidden>
        <p class="guide__over">{{ __('install.check.speed_guide') }}</p>
        <h2>@if ($row['logo'])<img src="@asset($row['logo'])" alt="" width="22" height="22">@endif{{ $row['name'] }}<button class="link" type="button" data-goto="host">{{ __('install.common.change') }}</button></h2>
        <ol>
            @foreach ($panelService->steps($key, 'speed') as $line)
                <li>{{ $line }}</li>
            @endforeach
        </ol>
        @if (in_array($key, $shell, true) && $ini !== '')
            <div class="codebox"><code>{{ $ini }}</code><button type="button" data-copy title="{{ __('install.common.copy') }}"><x-icon path="sl.linear.copy" /></button></div>
        @endif
    </div>

    @php $cronClip = $panelService->clip($key, 'cron', $lang); @endphp
    <div class="guide" data-guide="cron" data-for="{{ $key }}" hidden>
        <p class="guide__over">{{ __('install.cron.guide') }}</p>
        <h2>@if ($row['logo'])<img src="@asset($row['logo'])" alt="" width="22" height="22">@endif{{ $row['name'] }}<button class="link" type="button" data-goto="host">{{ __('install.common.change') }}</button></h2>
        <ol>
            @foreach ($panelService->steps($key, 'cron') as $line)
                <li>{{ $line }}</li>
            @endforeach
        </ol>
        @if ($cronClip)
            @include('installer::stage.clip', ['clip' => $cronClip, 'poster' => $cronClip['poster']])
        @endif
    </div>
@endforeach

<div class="guide" data-guide="auto" hidden>
    <p class="guide__over">{{ __('install.connect.guide') }}</p>
    <h2 id="auto-panel"></h2>
    <ol>
        @foreach (explode("\n", __('install.connect.steps')) as $line)
            <li>{{ $line }}</li>
        @endforeach
    </ol>
</div>
