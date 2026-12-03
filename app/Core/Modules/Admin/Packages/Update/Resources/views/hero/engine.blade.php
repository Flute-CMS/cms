@php
    /**
     * @var \Flute\Core\Update\Runner\FeedRelease $release
     * @var list<array{code: string, blocking: bool, text: string}> $issues
     * @var array<string, mixed>|null $cms
     * @var string $version
     * @var string $channel
     */
    use Flute\Admin\Packages\Update\Support\CoreUpdate;

    $to = $release->version;
    $size = (int) ($release->sidecar['size'] ?? 0);
    $blocking = array_column(array_filter($issues, static fn(array $i): bool => $i['blocking']), 'code');
    $docker = in_array('docker_image', $blocking, true);
    $dumpOnly = $blocking !== [] && array_diff($blocking, CoreUpdate::DUMP_ISSUES) === [];
    $cliOnly = !$docker && $blocking !== [] && array_diff($blocking, CoreUpdate::CLI_FIXES) === [];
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
        @if(!empty($cms['release_date']))
            <span>{{ __('admin-update.hero.released', ['date' => $cms['release_date']]) }}</span>
        @endif
        @if($size > 0)
            <span>{{ __('admin-update.hero.size', ['size' => number_format($size / 1048576, 1, ',', ' ')]) }}</span>
        @endif
        <span>{{ __('admin-update.update_channel') }}: {{ __('admin-update.channel_' . $channel) }}</span>
    </p>
</div>

@if($issues !== [])
    <ul class="up-checks" aria-label="{{ __('admin-update.core.checks') }}">
        @foreach($issues as $issue)
            <li class="up-checks__item">
                <span class="flute-dot flute-dot--{{ $issue['blocking'] ? 'danger' : 'warning' }}" aria-hidden="true"></span>
                <span>{{ $issue['text'] }}</span>
            </li>
        @endforeach
    </ul>
@endif

@if($docker)
    <div class="up-hero__cli">
        <p class="up-hero__text">{{ __('admin-update.core.docker') }}</p>
        <x-copy-value value="docker compose pull && docker compose up -d" />
    </div>
@elseif($dumpOnly || $cliOnly)
    <div class="up-hero__cli">
        <p class="up-hero__text">{{ __('admin-update.core.cli') }}</p>
        <x-copy-value value="php flute update:core" />
    </div>
@endif

@unless($docker)
    <div class="up-hero__actions">
        @if($dumpOnly)
            <button
                type="button"
                class="flute-ui-button flute-ui-button--secondary"
                data-flute-action="startCoreUpdate"
                data-action-params='@json(['skip_dump' => '1'])'
                data-confirm="{{ __('admin-update.core.skip_dump_confirm', ['version' => $to]) }}"
                data-confirm-tone="danger"
            >
                <span class="flute-ui-button__label">{{ __('admin-update.core.skip_dump') }}</span>
            </button>
        @else
            <button
                type="button"
                class="flute-ui-button flute-ui-button--primary"
                data-flute-action="startCoreUpdate"
                data-confirm="{{ __('admin-update.hero.confirm', ['version' => $to]) }}"
                data-confirm-tone="primary"
                @disabled($blocking !== [])
            >
                <span class="flute-ui-button__label">{{ __('admin-update.update_to', ['version' => $to]) }}</span>
            </button>
        @endif
        @if($issues !== [])
            <button type="button" class="flute-ui-button flute-ui-button--ghost" data-flute-action="checkCoreUpdate">
                <span class="flute-ui-button__label">{{ __('admin-update.check_again') }}</span>
            </button>
        @endif
        @if($cms !== null)
            <a class="flute-ui-button flute-ui-button--ghost" href="#whats-new" data-update-scroll>
                <span class="flute-ui-button__label">{{ __('admin-update.hero.whats_new') }}</span>
            </a>
        @endif
    </div>
@endunless

@if($blocking === [])
    <ul class="up-hero__steps-note">
        <li>{{ __('admin-update.hero.note_backup') }}</li>
        <li>{{ __('admin-update.hero.note_maintenance') }}</li>
        <li>{{ __('admin-update.hero.note_stay') }}</li>
    </ul>
@endif
