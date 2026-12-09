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
     * @var bool $linkLive
     */
    $link = [
        'key' => 'flute-link',
        'label' => 'GameLink',
        'logo' => asset('assets/img/flute_logo.svg'),
        'hint' => 'admin-server.plugins.hint.link',
    ];
    // Plugins sharing a hint do the same job (a module registers them with one hint): that hint titles their group.
    // A plugin alone with its hint keeps it on the card, among the rest.
    $groups = [];
    foreach ($plugins as $key => $plugin) {
        $groups[$plugin['hint'] ?: 'admin-server.plugins.hint.other'][$key] = $plugin;
    }
    $rest = [];
    foreach ($groups as $hint => $items) {
        if (count($items) < 2) {
            $rest += $items;
            unset($groups[$hint]);
        }
    }
@endphp
<div class="sv-plugin-picker" data-tile-scope>
    @if(count($plugins) > 5)
        <label class="sv-plugin-search">
            <x-icon path="sl.linear.magnifer" />
            <input type="search" placeholder="{{ __('admin-server.plugins.picker.search') }}" aria-label="{{ __('admin-server.plugins.picker.search') }}" data-tile-search autocomplete="off">
        </label>
    @endif

    @if($linkUrl)
        <section class="sv-plugin-group" data-tile-group>
            <h3 class="sv-plugin-group__title">{{ __('admin-server.plugins.picker.recommended') }}</h3>
            <div class="sv-plugin-grid">
                @include('admin-server::plugins.card', ['plugin' => $link, 'href' => $linkUrl, 'connected' => $hasLink, 'connectedTone' => $linkLive ? 'success' : 'warning', 'connectedText' => $linkLive ? 'admin-server.plugins.link.status_on' : 'admin-server.plugins.link.token_waiting'])
            </div>
        </section>
    @endif
    @foreach($groups as $hint => $items)
        <section class="sv-plugin-group" data-tile-group>
            <h3 class="sv-plugin-group__title">{{ __($hint) }}</h3>
            <div class="sv-plugin-grid">
                @foreach($items as $key => $plugin)
                    @include('admin-server::plugins.card', ['plugin' => $plugin, 'href' => $connectUrl((string) $key), 'connected' => !empty($connected[$key]), 'grouped' => true])
                @endforeach
            </div>
        </section>
    @endforeach
    @if($rest !== [])
        <section class="sv-plugin-group" data-tile-group>
            @if($groups !== [] || $linkUrl)
                <h3 class="sv-plugin-group__title">{{ __('admin-server.plugins.picker.more') }}</h3>
            @endif
            <div class="sv-plugin-grid">
                @foreach($rest as $key => $plugin)
                    @include('admin-server::plugins.card', ['plugin' => $plugin, 'href' => $connectUrl((string) $key), 'connected' => !empty($connected[$key])])
                @endforeach
            </div>
        </section>
    @endif
    @if($otherUrl)
        <div class="sv-plugin-grid sv-plugin-group">
            <a class="sv-plugin-card sv-plugin-card--other" href="{{ $otherUrl }}" data-tile-name="*">
                <span class="sv-plugin-card__text">
                    <span class="sv-plugin-card__name">{{ __('admin-server.plugins.picker.other') }}</span>
                    <span class="sv-plugin-card__hint">{{ __('admin-server.plugins.picker.other_hint') }}</span>
                </span>
            </a>
        </div>
    @endif

    @if($plugins === [])
        <p class="sv-plugin-picker__empty">
            {{ __('admin-server.plugins.picker.none', ['%game%' => $game]) }}
            <a href="{{ url('/admin/modules') }}">{{ __('admin-server.plugins.picker.extensions') }}</a>
        </p>
    @endif
</div>
<script src="@at('Core/Modules/Admin/Packages/Server/Resources/assets/js/server-plugins.js', true)" defer @nonce></script>
