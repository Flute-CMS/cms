@php
    /**
     * A plugin shows only when an installed module registers it for this game.
     *
     * @var string $game
     * @var array<string, array<string, mixed>> $plugins
     * @var array<string, bool> $connected
     * @var callable(string): string $connectUrl
     * @var ?string $otherUrl
     * @var ?string $linkUrl
     * @var bool $hasLink
     */
    $link = [
        'key' => 'flute-link',
        'label' => 'GameLink',
        'logo' => asset('assets/img/flute_logo.svg'),
        'hint' => 'admin-server.plugins.hint.link',
    ];
@endphp
<div class="sv-plugin-picker" data-tile-scope>
    @if(count($plugins) > 5)
        <label class="sv-plugin-search">
            <x-icon path="sl.linear.magnifer" />
            <input type="search" placeholder="{{ __('admin-server.plugins.picker.search') }}" aria-label="{{ __('admin-server.plugins.picker.search') }}" data-tile-search autocomplete="off">
        </label>
    @endif

    <div class="sv-plugin-grid">
        @if($linkUrl)
            @include('admin-server::plugins.card', ['plugin' => $link, 'href' => $linkUrl, 'connected' => $hasLink, 'connectedText' => 'admin-server.plugins.link.token_on'])
        @endif
        @foreach($plugins as $key => $plugin)
            @include('admin-server::plugins.card', ['plugin' => $plugin, 'href' => $connectUrl((string) $key), 'connected' => !empty($connected[$key])])
        @endforeach
        @if($otherUrl)
            <a class="sv-plugin-card sv-plugin-card--other" href="{{ $otherUrl }}" data-tile-name="*">
                <span class="sv-plugin-card__text">
                    <span class="sv-plugin-card__name">{{ __('admin-server.plugins.picker.other') }}</span>
                    <span class="sv-plugin-card__hint">{{ __('admin-server.plugins.picker.other_hint') }}</span>
                </span>
            </a>
        @endif
    </div>

    @if($plugins === [])
        <p class="sv-plugin-picker__empty">
            {{ __('admin-server.plugins.picker.none', ['%game%' => $game]) }}
            <a href="{{ url('/admin/modules') }}">{{ __('admin-server.plugins.picker.extensions') }}</a>
        </p>
    @endif
</div>
<script src="@at('Core/Modules/Admin/Packages/Server/Resources/assets/js/server-plugins.js', true)" defer @nonce></script>
