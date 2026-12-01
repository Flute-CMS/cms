@php
    /*
     * Shared native-<dialog> body for `modal` and `alert-dialog`. $block picks the BEM block, so each keeps its own skin.
     */
    $block = ($block ?? 'modal') === 'alert-dialog' ? 'alert-dialog' : 'modal';
    $size = in_array((string) ($size ?? 'md'), ['xs', 'sm', 'md', 'lg', 'cover', 'full'], true) ? (string) ($size ?? 'md') : 'md';
    if ($block === 'alert-dialog' && $size === 'full') { $size = 'cover'; }
    $placement = in_array((string) ($placement ?? 'auto'), ['auto', 'center', 'top', 'bottom'], true) ? (string) ($placement ?? 'auto') : 'auto';
    $backdrop = in_array((string) ($backdrop ?? 'opaque'), ['opaque', 'blur', 'transparent'], true) ? (string) ($backdrop ?? 'opaque') : 'opaque';
    $scroll = in_array((string) ($scroll ?? 'inside'), ['inside', 'outside'], true) ? (string) ($scroll ?? 'inside') : 'inside';
    $icon = $icon ?? null;
    $iconVariant = in_array((string) ($iconVariant ?? 'default'), ['default', 'accent', 'success', 'warning', 'danger'], true) ? (string) ($iconVariant ?? 'default') : 'default';
    $role = $block === 'alert-dialog' ? 'alertdialog' : 'document';
    $closeOnOverlay = ($closeOnOverlay ?? null) ?? ($block === 'alert-dialog' ? false : true);
    $keyboardDismiss = ($keyboardDismiss ?? null) ?? ($block === 'alert-dialog' ? false : true);

    $containerClasses = trim(implode(' ', array_filter([
        $block . '__container',
        $scroll === 'outside' ? $block . '__container--scroll-outside' : null,
        $block === 'modal' && $size === 'full' ? 'modal__container--full' : null,
    ])));
    $dialogClasses = trim(implode(' ', array_filter([
        $block . '__dialog',
        $block . '__dialog--' . $size,
        $block . '__dialog--scroll-' . $scroll,
    ])));
@endphp
<dialog {{ $attributes->merge(['id' => $id, 'class' => $block]) }} data-overlay="dialog" data-close-on-overlay="{{ $closeOnOverlay ? 'true' : 'false' }}" data-keyboard-dismiss="{{ $keyboardDismiss ? 'true' : 'false' }}" @if($title) aria-labelledby="{{ $id }}-title" @endif>
    <div class="{{ $block }}__backdrop {{ $block }}__backdrop--{{ $backdrop }}" data-overlay-backdrop>
        <div class="{{ $containerClasses }}" data-placement="{{ $placement }}">
            <section class="{{ $dialogClasses }}" data-placement="{{ $placement }}" role="{{ $role }}">
                <button type="button" class="close-button close-button--default {{ $block }}__close-trigger" aria-label="{{ __('def.close') }}" data-modal-close="{{ $id }}"><x-icon path="tb.outline.x" /></button>
                @if($title || $icon)
                    <header class="{{ $block }}__header">
                        @if($icon)<span class="{{ $block }}__icon {{ $block }}__icon--{{ $iconVariant }}" aria-hidden="true">{{ $icon }}</span>@endif
                        @if($title)<h2 class="{{ $block }}__heading" id="{{ $id }}-title">{{ $title }}</h2>@endif
                    </header>
                @endif
                <div class="{{ $block }}__body {{ $block }}__body--scroll-{{ $scroll }}" id="{{ $id }}-content">
                    @if($loadUrl ?? null)
                        <div hx-get="{{ $loadUrl }}" hx-target="{{ $loadTarget ?? '#'.$id.'-content' }}" hx-trigger="intersect" hx-swap="innerHTML focus-scroll:false" hx-select="unset" hx-disinherit="*" yoyo:ignore data-no-prefetch>
                            @if ($skeleton ?? null){!! $skeleton !!}@else @include('ui::partials.modal-skeleton')@endif
                        </div>
                    @else
                        {{ $slot }}
                    @endif
                </div>
                @if($footer ?? null)<footer class="{{ $block }}__footer">{{ $footer }}</footer>@endif
            </section>
        </div>
    </div>
</dialog>
