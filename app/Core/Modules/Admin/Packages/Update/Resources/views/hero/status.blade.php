@php
    /**
     * Both halves are rendered so update.js can flip to "checking" without a round trip.
     *
     * @var string $state clear|checking|error
     * @var string $version
     * @var array{at: int, ok: bool, error: ?string}|null $check
     * @var string|null $checkedAgo
     * @var list<array<string, mixed>> $components
     */
    $pending = count($components);
@endphp
<div class="up-hero__idle" @if($state === 'checking') hidden @endif>
    @if($state === 'error')
        <h2 class="up-hero__title up-hero__title--sm">
            <span class="flute-dot flute-dot--danger" aria-hidden="true"></span>
            {{ __('admin-update.error.title') }}
        </h2>
        <p class="up-hero__text">{{ __('admin-update.error.cause', ['error' => $check['error'] ?? __('def.unknown')]) }}</p>
        <p class="up-hero__text up-hero__text--muted">{{ __('admin-update.error.safe') }}</p>
        <div class="up-hero__actions">
            <button type="button" class="flute-ui-button flute-ui-button--secondary" data-flute-action="checkUpdates" data-update-check>
                <span class="flute-ui-button__label">{{ __('admin-update.error.retry') }}</span>
            </button>
        </div>
    @else
        <h2 class="up-hero__title up-hero__title--sm">
            <span class="flute-dot flute-dot--success" aria-hidden="true"></span>
            {{ __('admin-update.hero_clear') }}
        </h2>
        <p class="up-hero__line">
            <span>Flute {{ $version }}</span>
            <span>{{ $checkedAgo !== null ? __('admin-update.checked_ago', ['ago' => $checkedAgo]) : __('admin-update.never_checked') }}</span>
            @if($pending > 0)
                <span>{{ __('admin-update.components_pending', ['count' => $pending]) }}</span>
            @endif
            <button type="button" class="up-hero__link" data-flute-action="checkUpdates" data-update-check>
                {{ __('admin-update.check_again') }}
            </button>
        </p>
    @endif
</div>

<div class="up-hero__busy" @if($state !== 'checking') hidden @endif>
    <h2 class="up-hero__title up-hero__title--sm">
        <span class="up-spinner" aria-hidden="true"></span>
        {{ __('admin-update.checking.title') }}
    </h2>
    <p class="up-hero__line">
        <span>Flute {{ $version }}</span>
        <span>{{ __('admin-update.checking.text') }}</span>
    </p>
</div>
