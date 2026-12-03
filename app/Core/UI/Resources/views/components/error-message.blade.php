@php($attributes = $attributes ?? new \Illuminate\View\ComponentAttributeBag())
<span {{ $attributes->class(['error-message']) }}>{{ $slot }}</span>
