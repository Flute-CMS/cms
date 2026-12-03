@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    $id = $component->getId();
    $cards = $component->getChildren();
@endphp
<div class="flute-qa" @if($id) data-flute-component="{{ $id }}" @endif>
    @foreach($cards as $card)
        @php
            $title   = (string) $card->getProp('title', '');
            $desc    = (string) $card->getProp('desc', '');
            $href    = (string) $card->getProp('href', '');
            $cta     = (string) $card->getProp('cta', 'def.open');
            $variant = (string) $card->getProp('variant', 'secondary');
            $tag     = $href !== '' ? 'a' : 'div';
            $isLink  = $href !== '';
        @endphp
        <{{ $tag }}
            class="flute-qc @if($isLink) flute-qc--link flute-qc--{{ $variant }} @endif"
            @if($isLink) href="{{ $href }}" title="{{ __($cta) }}" @endif
            @if($card->getId()) data-flute-component="{{ $card->getId() }}" @endif
        >
            <div class="flute-qc__body">
                <b class="flute-qc__title">{{ __($title) }}</b>
                @if($desc !== '')<p class="flute-qc__desc">{{ __($desc) }}</p>@endif
            </div>
            @if($isLink)
                <span class="flute-qc__go" aria-hidden="true">
                    <x-icon path="sl.linear.arrow-right" />
                </span>
            @endif
        </{{ $tag }}>
    @endforeach
</div>
