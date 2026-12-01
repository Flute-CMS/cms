@php
    /** @var array<string, mixed> $plugin */
    /** @var string $href */
    /** @var bool $connected */
@endphp
<a class="sv-plugin-card @if($connected) is-connected @endif" href="{{ $href }}" data-tile-name="{{ mb_strtolower($plugin['label'] . ' ' . $plugin['key']) }}">
    @include('admin-server::plugins.logo', ['plugin' => $plugin])
    <span class="sv-plugin-card__text">
        <span class="sv-plugin-card__name">{{ $plugin['label'] }}</span>
        <span class="sv-plugin-card__hint">
            @if($connected)
                <span class="flute-dot flute-dot--success" aria-hidden="true"></span>{{ __($connectedText ?? 'admin-server.plugins.picker.connected') }}
            @else
                {{ __($plugin['hint'] ?: 'admin-server.plugins.hint.other') }}
            @endif
        </span>
    </span>
</a>
