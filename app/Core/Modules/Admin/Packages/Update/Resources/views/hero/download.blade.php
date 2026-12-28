@php
    /**
     * @var array<string, mixed> $offer the platform's engine release
     * @var array{started: bool, received: int, error: ?string} $download
     * @var array<string, mixed>|null $cms
     * @var string $version
     * @var string $channel
     */
    $to = (string) $offer['version'];
    $size = (int) $offer['sidecar']['size'];
    $mb = static fn(int $bytes): string => number_format($bytes / 1048576, 1, ',', ' ');
    $part = $size > 0 ? min(1, $download['received'] / $size) : 0;
@endphp
<div class="up-hero__head">
    <p class="up-hero__eyebrow">
        <img class="up-hero__mark" src="@asset('assets/img/logo.svg')" alt="" aria-hidden="true">
        <span>{{ __('admin-update.hero.available') }}</span>
    </p>
    <h2 class="up-hero__title">Flute {{ $to }}</h2>
    <p class="up-hero__jump">
        <span class="up-hero__from">{{ $version }}</span>
        <x-icon path="sl.linear.arrow-right" />
        <span class="up-hero__to">{{ $to }}</span>
    </p>
    <p class="up-hero__meta">
        @if($download['started'])
            <span>{{ __('admin-update.download.progress', ['done' => $mb($download['received']), 'total' => $mb($size)]) }}</span>
        @else
            @if(!empty($cms['release_date']))
                <span>{{ __('admin-update.hero.released', ['date' => $cms['release_date']]) }}</span>
            @endif
            <span>{{ __('admin-update.hero.size', ['size' => $mb($size)]) }}</span>
            <span>{{ __('admin-update.update_channel') }}: {{ __('admin-update.channel_' . $channel) }}</span>
        @endif
    </p>
</div>

@if($download['started'])
    <div
        class="up-bar"
        role="progressbar"
        aria-label="{{ __('admin-update.runner.steps.fetch') }}"
        aria-valuemin="0"
        aria-valuemax="100"
        aria-valuenow="{{ (int) round($part * 100) }}"
    >
        <span class="up-bar__fill" style="--up-progress: {{ round($part, 3) }}"></span>
    </div>
@endif

@if($download['error'] !== null)
    <p class="up-hero__text">{{ __('admin-update.download.failed', ['reason' => $download['error']]) }}</p>
@elseif($download['started'])
    <p class="up-hero__text" data-update-lost hidden>{{ __('admin-update.runner.lost') }}</p>
@endif

<div class="up-hero__actions">
    @if(!$download['started'] || $download['error'] !== null)
        <button type="button" class="flute-ui-button flute-ui-button--primary" data-flute-action="fetchCoreUpdate">
            <span class="flute-ui-button__label">
                {{ $download['error'] !== null ? __('admin-update.download.resume') : __('admin-update.download.start', ['version' => $to]) }}
            </span>
        </button>
    @endif
    @if($download['started'])
        <button
            type="button"
            class="flute-ui-button flute-ui-button--ghost"
            data-flute-action="fetchCoreUpdate"
            data-action-params='@json(['cancel' => '1'])'
        >
            <span class="flute-ui-button__label">{{ __('admin-update.runner.cancel') }}</span>
        </button>
    @elseif($cms !== null)
        <a class="flute-ui-button flute-ui-button--ghost" href="#whats-new" data-update-scroll>
            <span class="flute-ui-button__label">{{ __('admin-update.hero.whats_new') }}</span>
        </a>
    @endif
</div>
