@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    /** @var callable $render */
    // First child is the main column, the rest stack in the side. Collapses on the container's own width, not the viewport.
    $id        = $component->getId();
    $children  = $component->getChildren();
    $main      = array_shift($children);
    $side      = in_array($component->getProp('side', 'md'), ['sm', 'md', 'lg', 'half'], true) ? $component->getProp('side', 'md') : 'md';
    $sticky    = (bool) $component->getProp('sticky', false);
    $sideFirst = (bool) $component->getProp('sideFirst', false);
    $compact   = (bool) $component->getProp('compact', false);
@endphp
<div class="flute-ui-split" @if($id) data-flute-component="{{ $id }}" @endif>
    <div
        class="flute-ui-split__grid flute-ui-split__grid--{{ $side }} @if($sticky) is-sticky @endif @if($sideFirst) is-side-first @endif @if($compact) is-compact @endif"
    >
        <div class="flute-ui-split__main">
            @if($main){!! $render($main) !!}@endif
        </div>
        <div class="flute-ui-split__side">
            @foreach($children as $child)
                {!! $render($child) !!}
            @endforeach
        </div>
    </div>
</div>
