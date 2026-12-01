@props(['for' => null, 'required' => false, 'disabled' => false, 'invalid' => false, 'class' => ''])
@php($attributes = $attributes ?? new \Illuminate\View\ComponentAttributeBag())
<label for="{{ $for }}" data-slot="label" @if($required) data-required="true" @endif @if($disabled) data-disabled="true" @endif @if($invalid) data-invalid="true" @endif {{ $attributes->class(['label', 'label--required' => $required, 'label--disabled' => $disabled, 'label--invalid' => $invalid]) }}>{{ $slot }}</label>
