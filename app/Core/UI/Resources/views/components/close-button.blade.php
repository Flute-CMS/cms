@props(['class' => '', 'ariaLabel' => 'Close', 'disabled' => false])
@php($attributes = $attributes ?? new \Illuminate\View\ComponentAttributeBag())
<button type="button" aria-label="{{ $ariaLabel }}" @disabled($disabled) {{ $attributes->class(['close-button', 'close-button--default']) }}>{{ trim($slot) !== '' ? $slot : '' }}@if(trim($slot) === '')<x-icon path="tb.outline.x" />@endif</button>
