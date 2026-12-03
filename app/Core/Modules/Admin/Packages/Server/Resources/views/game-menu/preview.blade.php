@php
    /** @var array<string, mixed>|null $preview */
    /** @var array<string, string> $labels */
    /** @var string $hint */
    // Chest items by the material the plugin picks; tinted in CSS so the slots read like the real items.
    $materials = [
        'PLAYER_HEAD' => 'sl.bold.user',
        'GOLD_NUGGET' => 'sl.bold.dollar-minimalistic',
        'GOLDEN_HELMET' => 'sl.bold.crown',
        'NETHER_STAR' => 'sl.bold.star',
        'CHEST' => 'sl.bold.box',
        'TRIPWIRE_HOOK' => 'sl.bold.key',
        'CHAIN' => 'sl.bold.link',
        'SHIELD' => 'sl.bold.shield',
        'COMPARATOR' => 'sl.bold.settings',
        'EMERALD' => 'sl.bold.shop',
        'BARRIER' => 'sl.bold.forbidden-circle',
        'CLOCK' => 'sl.bold.clock-circle',
        'MAP' => 'sl.bold.map',
        'BOOK' => 'sl.bold.book',
        'REDSTONE_TORCH' => 'sl.bold.fire',
        'OAK_SIGN' => 'sl.bold.signpost',
        'PAPER' => 'sl.bold.document',
        'LIME_DYE' => 'sl.bold.record',
        'GRAY_DYE' => 'sl.bold.record',
        'ARROW' => 'sl.bold.arrow-left',
        'SPECTRAL_ARROW' => 'sl.bold.arrow-right',
        'LIME_CONCRETE' => 'sl.bold.check-square',
        'RED_CONCRETE' => 'sl.bold.close-square',
    ];
@endphp
@if ($preview === null)
    <p class="flute-gm__empty">{{ __('admin-server.menu.preview_none') }}</p>
@else
    <div class="flute-gm" data-game-menu>
        <div class="flute-gm__screen" tabindex="0" data-gm-screen aria-label="{{ __('admin-server.menu.preview_title') }}"></div>
        <div class="flute-gm__bar">
            <p class="flute-gm__hint">{{ $hint }}</p>
            <x-button type="tertiary" size="small" data-gm-reopen>
                <x-icon path="sl.linear.restart" />
                {{ __('admin-server.menu.reopen') }}
            </x-button>
        </div>
        <template data-gm-icons>
            @foreach ($materials as $material => $icon)
                <span data-material="{{ $material }}"><x-icon path="{{ $icon }}" /></span>
            @endforeach
        </template>
        <script type="application/json" data-gm-data>{!! json_encode(['renderer' => $preview, 'labels' => $labels], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}</script>
    </div>
    {{-- Skins register into one namespace; the core mounts them, so it goes last. --}}
    @bundle([
        'Core/Modules/Admin/Packages/Server/Resources/assets/js/game-menu-cs2.js',
        'Core/Modules/Admin/Packages/Server/Resources/assets/js/game-menu-numbered.js',
        'Core/Modules/Admin/Packages/Server/Resources/assets/js/game-menu-chest.js',
        'Core/Modules/Admin/Packages/Server/Resources/assets/js/game-menu-nui.js',
        'Core/Modules/Admin/Packages/Server/Resources/assets/js/game-menu-core.js',
    ], 'js')
@endif
