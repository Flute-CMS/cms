@php($attributes = $attributes ?? new \Illuminate\View\ComponentAttributeBag())
<span {{ $attributes->class(['description']) }}>{{ $slot }}</span>
