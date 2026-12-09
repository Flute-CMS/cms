@php
    /** @var array<string, mixed> $plugin */
    /** @var string $href */
    /** @var bool $connected */
    /** @var bool $grouped the group title already says what the plugin does */
@endphp
<a class="sv-plugin-card @if($connected) is-connected @endif" href="{{ $href }}" data-tile-name="{{ mb_strtolower($plugin['label'] . ' ' . $plugin['key']) }}">
    @include('admin-server::plugins.logo', ['plugin' => $plugin])
    <span class="sv-plugin-card__text">
        <span class="sv-plugin-card__name">{{ $plugin['label'] }}</span>
        @if($connected)
            <span class="sv-plugin-card__hint">
                <span class="flute-dot flute-dot--{{ $connectedTone ?? 'success' }}" aria-hidden="true"></span>{{ __($connectedText ?? 'admin-server.plugins.picker.connected') }}
            </span>
        @elseif(empty($grouped))
            <span class="sv-plugin-card__hint">{{ __($plugin['hint'] ?: 'admin-server.plugins.hint.other') }}</span>
        @endif
    </span>
</a>
