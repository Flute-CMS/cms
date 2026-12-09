@php
    /**
     * @var string $version
     * @var string $channel
     * @var string|null $checkedAgo
     * @var bool $backupsEnabled
     * @var list<string> $restorable
     */
@endphp
<div class="up-side">
    <section class="up-card" aria-labelledby="up-facts-title">
        <h3 class="up-card__title" id="up-facts-title">{{ __('admin-update.facts.title') }}</h3>
        <dl class="flute-facts up-facts">
            <div class="flute-facts__row">
                <dt class="flute-facts__label">{{ __('admin-update.current_version') }}</dt>
                <dd class="flute-facts__value">Flute {{ $version }}</dd>
            </div>
            <div class="flute-facts__row">
                <dt class="flute-facts__label">{{ __('admin-update.facts.checked') }}</dt>
                <dd class="flute-facts__value">{{ $checkedAgo ?? __('admin-update.never_checked') }}</dd>
            </div>
        </dl>

        <div class="up-channel">
            <span class="up-channel__label" id="up-channel-label">{{ __('admin-update.update_channel') }}</span>
            <div class="up-seg" role="group" aria-labelledby="up-channel-label">
                @foreach(['stable', 'early'] as $option)
                    <button
                        type="button"
                        class="up-seg__btn @if($channel === $option) is-active @endif"
                        data-flute-action="switchChannel"
                        data-action-params='@json(['channel' => $option])'
                        @if($option === 'early') data-confirm="{{ __('admin-update.channel_early_confirm') }}" data-confirm-tone="danger" @endif
                        @if($channel === $option) aria-pressed="true" disabled @else aria-pressed="false" @endif
                    >{{ __('admin-update.channel_' . $option) }}</button>
                @endforeach
            </div>
            <p class="up-channel__hint">{{ __('admin-update.channel_' . $channel . '_hint') }}</p>
        </div>
    </section>

    <section class="up-card" aria-labelledby="up-rollback-title">
        <h3 class="up-card__title" id="up-rollback-title">{{ __('admin-update.rollback.title') }}</h3>
        @if($restorable !== [])
            <ul class="up-restore">
                @foreach($restorable as $previous)
                    <li class="up-restore__row">
                        <span class="up-restore__version">Flute {{ $previous }}</span>
                        <button
                            type="button"
                            class="flute-ui-button flute-ui-button--secondary flute-ui-button--small"
                            data-flute-action="restoreCoreVersion"
                            data-action-params='@json(['version' => $previous])'
                            data-confirm="{{ __('admin-update.rollback.confirm', ['version' => $previous]) }}"
                        >
                            <span class="flute-ui-button__label">{{ __('admin-update.rollback.restore') }}</span>
                        </button>
                    </li>
                @endforeach
            </ul>
            <p class="up-card__text">{{ __('admin-update.rollback.restore_hint') }}</p>
            <template data-update-frame>
                @include('admin-update::hero.runner', [
                    'runner' => ['mode' => 'restore', 'from' => $version, 'to' => '', 'phase' => 'switch', 'step' => 'drain', 'done' => 0, 'total' => 0, 'error' => null, 'log' => []],
                    'token' => '',
                ])
            </template>
        @endif
        @if($restorable === [])
            <p class="up-card__text">{{ __($backupsEnabled ? 'admin-update.rollback.how' : 'admin-update.rollback.off') }}</p>
        @endif
        <a class="flute-ui-button flute-ui-button--secondary flute-ui-button--small" href="{{ url('/admin/backups') }}">
            <span class="flute-ui-button__label">{{ __($backupsEnabled ? 'admin-update.rollback.open' : 'admin-update.rollback.create') }}</span>
        </a>
        @if(!$backupsEnabled)
            <a class="flute-ui-button flute-ui-button--ghost flute-ui-button--small" href="{{ \Flute\Admin\Packages\MainSettings\Support\SettingsPlacement::urlOf('platform') }}~create_backup">
                <span class="flute-ui-button__label">{{ __('admin-update.rollback.enable') }}</span>
            </a>
        @endif
    </section>
</div>
