@props(['id' => 'drawer', 'placement' => 'right', 'title' => null, 'footer' => null, 'backdrop' => 'opaque', 'handle' => null, 'closeOnOverlay' => true])
@php
    $placement = in_array((string) $placement, ['left', 'right', 'top', 'bottom'], true) ? (string) $placement : 'right';
    $backdrop = in_array((string) $backdrop, ['opaque', 'blur', 'transparent'], true) ? (string) $backdrop : 'opaque';
    // Upstream shows the drag handle on sheet-style (vertical) drawers by default.
    $handle = $handle === null ? in_array($placement, ['top', 'bottom'], true) : filter_var($handle, FILTER_VALIDATE_BOOLEAN);
@endphp
<dialog {{ $attributes->merge(['id' => $id, 'class' => 'drawer']) }} data-overlay="drawer" data-close-on-overlay="{{ $closeOnOverlay ? 'true' : 'false' }}" @if($title) aria-labelledby="{{ $id }}-title" @endif>
    <div class="drawer__backdrop drawer__backdrop--{{ $backdrop }}" data-overlay-backdrop></div>
    <div class="drawer__content drawer__content--{{ $placement }}" data-placement="{{ $placement }}">
        <section class="drawer__dialog{{ $placement === 'top' ? ' drawer__dialog--top' : '' }}" data-placement="{{ $placement }}" role="document">
            @if($handle)<div class="drawer__handle" aria-hidden="true"><span data-slot="drawer-handle-bar"></span></div>@endif
            <button type="button" class="close-button close-button--default drawer__close-trigger" aria-label="{{ __('def.close') }}" data-modal-close="{{ $id }}"><x-icon path="tb.outline.x" /></button>
            @if($title)<header class="drawer__header"><h2 class="drawer__heading" id="{{ $id }}-title">{{ $title }}</h2></header>@endif
            <div class="drawer__body">{{ $slot }}</div>
            @if($footer)<footer class="drawer__footer">{{ $footer }}</footer>@endif
        </section>
    </div>
</dialog>
