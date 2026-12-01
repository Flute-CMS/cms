@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    /** @var callable $render */
    $kind        = $kind ?? 'modal';
    $tag         = $kind === 'sidebar' ? 'aside' : 'div';
    $id          = $component->getId() ?? '';
    $title       = $component->getProp('title');
    $width       = $component->getProp('width', $kind === 'popover' ? 'sm' : 'md');
    $url         = $component->getProp('url');
    $dirtyGuard  = (bool) $component->getProp('dirtyGuard', false);
    $dirtyMsg    = $component->getProp('dirtyMessage');
    $anchor      = $kind === 'popover' ? $component->getProp('anchor') : null;
    $mode        = $kind === 'sidebar' ? $component->getProp('mode', 'overlay') : null;
    // A fixed sidebar is a permanent column, not a dismissable dialog.
    $isFixed     = $mode === 'fixed';

    $placementDefaults = ['popover' => 'bottom', 'sidebar' => 'left'];
    $placement = isset($placementDefaults[$kind])
        ? $component->getProp('placement', $placementDefaults[$kind])
        : null;

    $classes = trim(implode(' ', array_filter([
        'flute-surface',
        'flute-surface--' . $kind,
        $placement ? 'flute-surface--' . $placement : null,
        $mode ? 'flute-surface--' . $mode : null,
    ])));

    // A popover is not modal; a fixed sidebar is a landmark, not a dialog.
    $role = $isFixed ? 'complementary' : 'dialog';
    $modal = $kind === 'modal' || ($kind === 'sidebar' && $mode === 'overlay');
    $hasBackdrop = $kind !== 'popover' && !$isFixed;
    $hasClose = $kind !== 'popover' && !$isFixed;
@endphp
<{{ $tag }}
    class="{{ $classes }}"
    data-flute-surface="{{ $id }}"
    data-surface-type="{{ $kind }}"
    @if($placement) data-placement="{{ $placement }}" @endif
    @if($mode) data-mode="{{ $mode }}" @endif
    data-width="{{ $width }}"
    @if($anchor) data-anchor="{{ $anchor }}" @endif
    @if($url) data-url="{{ $url }}" @endif
    @if($dirtyGuard) data-dirty-guard="true" @endif
    @if($dirtyGuard && $dirtyMsg) data-dirty-message="{{ $dirtyMsg }}" @endif
    role="{{ $role }}"
    @if($modal) aria-modal="true" @elseif($kind === 'sidebar' && !$isFixed) aria-modal="false" @endif
    @if($title) aria-label="{{ $title }}" @endif
    @unless($isFixed) hidden @endunless
>
    @if($hasBackdrop)
        <div class="flute-surface__backdrop" data-surface-dismiss="{{ $id }}"></div>
    @endif
    <div class="flute-surface__panel" data-focus-trap>
        @if($title)
            <header class="flute-surface__header">
                <h2 class="flute-surface__title">{{ $title }}</h2>
                @if($hasClose)
                    <button type="button" class="flute-surface__close" data-surface-dismiss="{{ $id }}" aria-label="{{ __('def.close') }}">
                        <x-icon path="sl.linear.close-circle" />
                    </button>
                @endif
            </header>
        @endif
        <div class="flute-surface__body">
            @foreach($component->getChildren() as $child)
                {!! $render($child) !!}
            @endforeach
        </div>
    </div>
</{{ $tag }}>
