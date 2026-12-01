@php
    /** @var array<string, mixed> $theme a local theme row (not the active one) */
    $installed = $theme['status'] !== \Flute\Core\Theme\ThemeManager::NOTINSTALLED;
    $skins = \Flute\Admin\Packages\Theme\Support\ThemeSkins::for((string) $theme['key']);
    $preview = \Flute\Admin\Packages\Theme\Support\ThemePreviewImage::url((string) $theme['key']);
    $more = [];
    if (empty($theme['isDefault'])) {
        $more[] = [
            'label' => 'admin-theme.buttons.delete',
            'icon' => 'sl.linear.trash-bin-trash',
            'action' => 'uninstallTheme',
            'rowId' => $theme['key'],
            'confirm' => 'admin-theme.confirms.delete',
            'danger' => true,
        ];
    }
@endphp
<article class="th-card">
    <a @class(['th-card__preview', 'th-card__preview--blank' => $preview === null]) href="{{ $theme['url'] }}" tabindex="-1" aria-hidden="true">
        @if($preview !== null)
            <img class="is-shown" src="{{ $preview }}" alt="" loading="lazy" decoding="async">
        @else
            <span class="th-card__word">{{ $theme['name'] }}</span>
        @endif
        @if($skins !== [])
            <span class="th-skins th-skins--overlay">
                @foreach(array_slice($skins, 0, 5) as $skin)
                    <span class="th-skins__item">
                        @foreach(array_slice($skin['colors'], 0, 3) as $color)
                            <span style="--swatch-color: {{ $color }}"></span>
                        @endforeach
                    </span>
                @endforeach
            </span>
        @endif
    </a>
    <div class="th-card__body">
        <a class="th-card__name" href="{{ $theme['url'] }}">
            {{ $theme['name'] }}
            @if(!empty($update))
                <span class="mp-state mp-state--update">{{ __('admin-modules.updates.chip', ['version' => $update]) }}</span>
            @endif
        </a>
        <p class="th-card__meta">
            @if(!empty($theme['version']))<span>v{{ $theme['version'] }}</span>@endif
            @if(!empty($theme['author']))<span>{{ $theme['author'] }}</span>@endif
            @if(!$installed)<span>{{ __('admin-theme.status.not_installed') }}</span>@endif
        </p>
        <div class="th-card__actions">
            @if($installed)
                <button type="button" class="flute-ui-button flute-ui-button--secondary flute-ui-button--small" data-flute-action="activateTheme" data-row-id="{{ $theme['key'] }}" data-confirm="{{ __('admin-marketplace.messages.apply_confirm', ['theme' => $theme['name']]) }}">
                    <x-icon path="sl.linear.check-circle" />
                    <span class="flute-ui-button__label">{{ __('admin-marketplace.actions.apply') }}</span>
                </button>
            @else
                <button type="button" class="flute-ui-button flute-ui-button--secondary flute-ui-button--small" data-flute-action="installTheme" data-row-id="{{ $theme['key'] }}" data-confirm="{{ __('admin-theme.confirms.install') }}">
                    <x-icon path="sl.linear.download" />
                    <span class="flute-ui-button__label">{{ __('admin-theme.buttons.install') }}</span>
                </button>
            @endif
            <x-admin::more-menu :items="$more" :quiet="true" />
        </div>
    </div>
</article>
