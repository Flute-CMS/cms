@php
    /**
     * Game picker cards; hover on a desktop pointer loads previewUrl (server-plugins.js).
     *
     * @var list<array{mod: string, name: string, aliases: string, about: string, art: ?array{webp: string, webp2x: string, avif: string, avif2x: string}}> $games
     * @var string $current
     * @var string $previewUrl
     */
@endphp
<div class="sv-game-picker" data-tile-scope data-game-preview="{{ $previewUrl }}">
    <label class="sv-plugin-search">
        <x-icon path="sl.linear.magnifer" />
        <input type="search" placeholder="{{ __('admin-server.add.game.search') }}" aria-label="{{ __('admin-server.add.game.search') }}" data-tile-search autocomplete="off">
    </label>
    <div class="flute-game-tiles" role="radiogroup" aria-label="{{ __('admin-server.add.steps.game') }}">
        @foreach($games as $game)
            @php $art = $game['art']; @endphp
            <label @class(['flute-game-tile', 'is-bare' => !$art]) data-tile-name="{{ mb_strtolower($game['name'] . ' ' . $game['mod'] . ' ' . $game['aliases']) }}" data-game="{{ $game['mod'] }}" data-game-about="{{ $game['about'] }}">
                <input type="radio" name="mod" value="{{ $game['mod'] }}" data-game-pick @if($current === $game['mod']) checked @endif>
                @if($art)
                    <picture class="flute-game-tile__art">
                        <source type="image/avif" srcset="{{ $art['avif'] }} 1x, {{ $art['avif2x'] }} 2x">
                        <img src="{{ $art['webp'] }}" srcset="{{ $art['webp'] }} 1x, {{ $art['webp2x'] }} 2x" width="300" height="450" alt="" loading="lazy" decoding="async">
                    </picture>
                @else
                    <span class="flute-game-tile__glyph" aria-hidden="true"><x-icon path="sl.linear.gamepad" /></span>
                @endif
                <span class="flute-game-tile__check" aria-hidden="true"></span>
                <span @class(['flute-game-tile__name', 'notch notch--bottom-start' => $art])>{{ $game['name'] }}</span>
                @if($game['mod'] === 'other')
                    <span class="flute-game-tile__hint">{{ __('admin-server.add.game.other_hint') }}</span>
                @endif
            </label>
        @endforeach
    </div>
    <p class="sv-tiles-empty" data-tile-empty hidden>{{ __('admin-server.add.game.not_found') }}</p>
    <div class="flute-game-preview" data-game-preview-card hidden aria-hidden="true">
        <div class="flute-game-preview__media">
            <img class="flute-game-preview__poster" alt="" data-game-preview-poster>
            <video class="flute-game-preview__video" muted loop playsinline preload="none"></video>
        </div>
        <div class="flute-game-preview__text">
            <strong data-game-preview-name></strong>
            <span data-game-preview-about></span>
        </div>
    </div>
</div>
<script src="@at('Core/Modules/Admin/Packages/Server/Resources/assets/js/server-plugins.js', true)" defer @nonce></script>
