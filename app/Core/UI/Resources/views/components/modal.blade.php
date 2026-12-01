@props(['id' => 'default-modal', 'title' => null, 'loadUrl' => null, 'loadTarget' => null, 'footer' => null, 'skeleton' => null, 'closeOnOverlay' => true, 'boosted' => false, 'inline' => false, 'size' => 'md', 'placement' => 'auto', 'backdrop' => 'opaque', 'scroll' => 'inside', 'icon' => null, 'iconVariant' => 'default'])

@php($block = 'modal')
@if ($inline)
    @include('ui::components._overlay-dialog')
@elseif ($boosted)
    <div hx-swap-oob="beforeend:#modals" hx-trigger="none">@include('ui::components._overlay-dialog')</div>
@else
    @push('modals')@include('ui::components._overlay-dialog')@endpush
@endif
