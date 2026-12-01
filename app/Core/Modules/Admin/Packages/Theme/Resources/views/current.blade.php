@php
    /** @var array<string, mixed> $theme the active theme, with `skins` */
    $skins = (array) ($theme['skins'] ?? []);
    $studio = url(\Flute\Core\Modules\Studio\Http\StudioInjector::urlOf('/', [], \Flute\Core\Modules\Studio\Http\StudioInjector::SHELL));
@endphp
<section class="th-current" aria-labelledby="th-current-title">
    <a class="th-current__preview" href="{{ url('/') }}" target="_blank" rel="noopener noreferrer" aria-label="{{ __('admin-theme.index.open_site') }}">
        <iframe src="{{ url('/') }}" loading="lazy" tabindex="-1" aria-hidden="true" title="{{ __('admin-theme.index.preview_title') }}"></iframe>
    </a>

    <div class="th-current__info">
        <p class="th-current__eyebrow">
            <span class="mp-state mp-state--active">{{ __('admin-theme.index.current') }}</span>
            @if(!empty($update))
                <a class="mp-state mp-state--update" href="{{ $theme['url'] }}">{{ __('admin-modules.updates.chip', ['version' => $update]) }}</a>
            @endif
        </p>
        <h2 class="th-current__title" id="th-current-title">{{ $theme['name'] }}</h2>
        <p class="th-current__meta">
            @if(!empty($theme['version']))<span>v{{ $theme['version'] }}</span>@endif
            @if(!empty($theme['author']))<span>{{ $theme['author'] }}</span>@endif
        </p>
        @if(trim((string) ($theme['description'] ?? '')) !== '')
            <p class="th-current__desc">{{ __($theme['description']) }}</p>
        @endif

        @if($skins !== [])
            <div class="th-current__skins">
                <p class="th-current__label">{{ __('admin-marketplace.labels.variants', ['count' => count($skins)]) }}</p>
                <ul class="th-skins">
                    @foreach($skins as $skin)
                        <li class="th-skins__item" data-tooltip="{{ __($skin['label']) }}">
                            @foreach(array_slice($skin['colors'], 0, 3) as $color)
                                <span style="--swatch-color: {{ $color }}"></span>
                            @endforeach
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="th-current__actions">
            <a class="flute-ui-button flute-ui-button--primary" href="{{ $studio }}">
                <x-icon path="sl.linear.palette" />
                <span class="flute-ui-button__label">{{ __('admin-marketplace.actions.customize') }}</span>
            </a>
            <a class="flute-ui-button flute-ui-button--secondary" href="{{ $theme['url'] }}">
                <span class="flute-ui-button__label">{{ __('admin-theme.index.details') }}</span>
            </a>
        </div>
    </div>
</section>
