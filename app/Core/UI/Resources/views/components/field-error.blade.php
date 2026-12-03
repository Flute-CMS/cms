@props(['field' => null])
@php($attributes = $attributes ?? new \Illuminate\View\ComponentAttributeBag())
<span data-slot="field-error" @if($field) data-field-error="{{ $field }}" @endif {{ $attributes->class(['field-error']) }}>{{ $slot }}</span>
