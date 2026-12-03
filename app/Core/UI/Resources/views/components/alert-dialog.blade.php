@props(['id' => 'alert-dialog', 'title' => null, 'footer' => null, 'size' => 'md', 'placement' => 'auto', 'backdrop' => 'opaque', 'scroll' => 'inside', 'icon' => null, 'iconVariant' => 'default', 'closeOnOverlay' => false, 'keyboardDismiss' => false, 'loadUrl' => null, 'loadTarget' => null, 'skeleton' => null])

@php($block = 'alert-dialog')
@include('ui::components._overlay-dialog')
