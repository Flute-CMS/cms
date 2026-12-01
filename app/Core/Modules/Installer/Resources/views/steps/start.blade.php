@php $current = array_column($languages, null, 'code')[$lang] ?? $languages[0]; @endphp
<section class="step" data-step="lang">
    <h1 id="lang-title">{{ $current['title'] }}</h1>
    <div class="wheel">
        <ul class="wheel__drum" aria-hidden="true">
            @foreach ($languages as $row)
                <li>@if ($row['flag'])<img src="{{ $row['flag'] }}" alt="" width="40" height="28">@endif{{ $row['name'] }}</li>
            @endforeach
        </ul>
        <div class="wheel__band" aria-hidden="true">
            <ul class="wheel__flat">
                @foreach ($languages as $row)
                    <li>@if ($row['flag'])<img src="{{ $row['flag'] }}" alt="" width="40" height="28">@endif{{ $row['name'] }}</li>
                @endforeach
            </ul>
        </div>
        <div class="wheel__list" id="lang-wheel" role="listbox" tabindex="0" aria-labelledby="lang-title">
            @foreach ($languages as $row)
                <button type="button" class="wheel__item" role="option" tabindex="-1" data-lang-pick="{{ $row['code'] }}" data-title="{{ $row['title'] }}" data-cta="{{ $row['next'] }}" aria-selected="{{ $row['code'] === $lang ? 'true' : 'false' }}">{{ $row['name'] }}</button>
            @endforeach
        </div>
    </div>
    <div class="actions">
        <button class="btn" type="button" id="lang-next"><span>{{ $current['next'] }}</span><x-icon path="sl.linear.arrow-right" /></button>
    </div>
</section>

<section class="step" data-step="host">
    <h1>{{ __('install.host.title') }}</h1>
    <p class="lead">{{ $panelDetected ? __('install.host.detected', ['panel' => $panelNames[$panel]]) : __('install.host.lead') }}</p>
    <div class="hosts">
        @foreach ($panels as $row)
            <button type="button" class="host" data-panel="{{ $row['key'] }}" aria-pressed="{{ $panelDetected && $row['key'] === $panel ? 'true' : 'false' }}">
                @if ($row['logo'])
                    <img src="@asset($row['logo'])" alt="" width="120" height="120">
                @else
                    <x-icon path="sl.linear.server" />
                @endif
                <b>{{ $row['name'] }}</b>
                @if ($row['key'] === 'own')
                    <small>{{ __('install.host.own_hint') }}</small>
                @endif
            </button>
        @endforeach
    </div>
    <p class="note note--after">{{ __('install.host.unsure') }}</p>
    <div class="actions">
        <button class="btn btn--quiet" type="button" data-goto="lang">{{ __('install.common.back') }}</button>
    </div>
</section>
