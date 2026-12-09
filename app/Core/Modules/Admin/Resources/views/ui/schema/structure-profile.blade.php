@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    // profile-layout.js moves the tiles and writes the form's hidden `layout` value; nothing is posted from here.
    $cards = (array) $component->getProp('cards', []);
    $auto = intdiv(12, max(1, (int) $component->getProp('columns', 3)));
    $t = 'admin-structure.profile.';
@endphp
<section class="pboard" data-profile-layout data-flute-component="{{ $component->getId() }}" data-full="{{ __($t . 'full') }}">
    <header class="pboard__head">
        <h2 class="pboard__title">{{ __($t . 'board') }}</h2>
        <p class="pboard__hint">{{ __($t . 'hint') }}</p>
        <p class="pboard__hint pboard__narrow">{{ __($t . 'narrow_note') }}</p>
        @if($cards !== [])
            <button type="button" class="flute-ui-button flute-ui-button--secondary flute-ui-button--small pboard__even" data-op="even">
                <span>{{ __($t . 'even') }}</span>
            </button>
        @endif
    </header>

    @if($cards === [])
        <div class="pboard__empty">
            <p class="pboard__empty-title">{{ __($t . 'empty') }}</p>
            <p class="pboard__empty-text">{{ __($t . 'empty_hint') }}</p>
        </div>
    @else
        <ol class="pboard__grid">
            @foreach($cards as $card)
                @php
                    $eff = $card['span'] ?: ($card['wide'] ? 12 : $auto);
                    $width = [3 => '¼', 4 => '⅓', 6 => '½', 8 => '⅔'][$eff] ?? __($t . 'full');
                @endphp
                <li class="pboard__tile" draggable="true" data-profile-tile data-id="{{ $card['id'] }}" data-span="{{ $card['span'] }}" data-eff="{{ $eff }}" data-wide="{{ $card['wide'] ? 1 : 0 }}" @if($card['hidden']) data-hidden @endif>
                    <div class="pboard__name">
                        @if($card['icon'])
                            <x-icon :path="$card['icon']" class="pboard__icon" aria-hidden="true" />
                        @endif
                        <span class="pboard__label">{{ $card['title'] }}</span>
                        <span class="pboard__off">{{ __($t . 'hidden') }}</span>
                    </div>
                    <div class="pboard__tools">
                        <button type="button" class="pboard__btn" data-op="left" aria-label="{{ __($t . 'left') }}" data-tooltip="{{ __($t . 'left') }}"><x-icon path="sl.linear.alt-arrow-left" /></button>
                        <button type="button" class="pboard__btn" data-op="right" aria-label="{{ __($t . 'right') }}" data-tooltip="{{ __($t . 'right') }}"><x-icon path="sl.linear.alt-arrow-right" /></button>
                        <span class="pboard__gap"></span>
                        <button type="button" class="pboard__btn" data-op="narrow" aria-label="{{ __($t . 'narrow') }}" data-tooltip="{{ __($t . 'narrow') }}"><x-icon path="tb.outline.minus" /></button>
                        <button type="button" class="pboard__width" data-op="auto" data-tooltip="{{ __($t . 'auto') }}" aria-label="{{ __($t . 'auto') }}" @if(!$card['span']) data-auto @endif>{{ $width }}</button>
                        <button type="button" class="pboard__btn" data-op="wide" aria-label="{{ __($t . 'wide') }}" data-tooltip="{{ __($t . 'wide') }}"><x-icon path="tb.outline.plus" /></button>
                        <button type="button" class="pboard__btn pboard__eye" data-op="toggle" aria-pressed="{{ $card['hidden'] ? 'true' : 'false' }}" aria-label="{{ __($t . 'hide') }}" data-tooltip="{{ __($t . 'hide') }}">
                            <x-icon path="sl.linear.eye" class="pboard__eye-on" />
                            <x-icon path="sl.linear.eye-closed" class="pboard__eye-off" />
                        </button>
                    </div>
                </li>
            @endforeach
        </ol>
    @endif
</section>
@bundle(['Core/Modules/Admin/Packages/Structure/Resources/assets/js/profile-layout.js'], 'js')
