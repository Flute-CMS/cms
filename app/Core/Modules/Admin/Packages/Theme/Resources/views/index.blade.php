@php
    /** @var array<string, mixed>|null $current */
    /** @var list<array<string, mixed>> $library */
    /** @var list<array<string, mixed>> $market */
    /** @var bool $hasKey */
    /** @var string $keySurface */
    /** @var array<string, string> $updates theme key => newer catalogue version */
    $storeUrl = rtrim((string) config('platform.cabinet_url', ''), '/') . '/market?category=themes';
@endphp
<div class="th-page" data-flute-component="themes-body">
    @if($current !== null)
        @include('admin-theme::current', ['theme' => $current, 'update' => $updates[$current['key']] ?? null])
    @endif

    <section class="th-block">
        <header class="th-block__head">
            <h2 class="th-block__title">{{ __('admin-theme.index.library') }}</h2>
        </header>
        @if($library !== [])
            <div class="th-grid">
                @foreach($library as $theme)
                    @include('admin-theme::card', ['theme' => $theme, 'update' => $updates[$theme['key']] ?? null])
                @endforeach
            </div>
        @else
            <p class="th-block__empty">{{ __('admin-theme.index.library_empty') }}</p>
        @endif
    </section>

    <section class="th-block">
        <header class="th-block__head">
            <h2 class="th-block__title">{{ __('admin-theme.index.catalog') }}</h2>
            <a class="th-block__link" href="{{ $storeUrl }}" target="_blank" rel="noopener noreferrer">
                {{ __('admin-theme.index.catalog_site') }}<x-icon path="sl.linear.square-arrow-right-up" />
            </a>
        </header>

        @if(!$hasKey)
            <div class="th-panel">
                <p class="th-panel__title">{{ __('admin-theme.index.locked_title') }}</p>
                <p class="th-panel__text">{{ __('admin-theme.index.locked_text') }}</p>
                <button type="button" class="flute-ui-button flute-ui-button--secondary" data-flute-surface-open="{{ $keySurface }}" data-surface-params='@json(['type' => 'modal'])' data-platform-key-lock>
                    <x-icon path="sl.linear.key" />
                    <span class="flute-ui-button__label">{{ __('admin-marketplace.connect.action') }}</span>
                </button>
            </div>
        @elseif($allInstalled)
            <p class="th-block__empty">{{ __('admin-theme.index.catalog_all_installed') }}</p>
        @elseif($market === [])
            <div class="th-panel">
                <p class="th-panel__title">{{ __('admin-theme.index.catalog_empty_title') }}</p>
                <p class="th-panel__text">{{ __('admin-theme.index.catalog_empty_text') }}</p>
                <a class="flute-ui-button flute-ui-button--secondary" href="{{ $storeUrl }}" target="_blank" rel="noopener noreferrer">
                    <x-icon path="sl.linear.square-arrow-right-up" />
                    <span class="flute-ui-button__label">{{ __('admin-theme.index.catalog_site') }}</span>
                </a>
            </div>
        @else
            <div class="th-grid th-grid--market">
                @foreach($market as $row)
                    @include('admin-theme::market-card', ['row' => $row])
                @endforeach
            </div>
        @endif
    </section>
</div>
@include('admin-marketplace::script')
