@props(['type' => 'text', 'name' => '', 'value' => '', 'class' => ''])
@php($attributes = $attributes ?? new \Illuminate\View\ComponentAttributeBag())
<input type="{{ $type }}" name="{{ $name }}" value="{{ $value }}" data-slot="input" {{ $attributes->class(['input']) }}>
