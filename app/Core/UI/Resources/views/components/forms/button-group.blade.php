@props(['orientation' => 'horizontal', 'fullWidth' => false])
@php($classes = trim('button-group button-group--' . ($orientation === 'vertical' ? 'vertical' : 'horizontal') . ($fullWidth ? ' button-group--full-width' : '')))
{{-- Layout only — selection is `<x-toggle-button-group>`; separator sits inside a button. --}}
<div {{ $attributes->merge(['class' => $classes]) }} role="group">{{ $slot }}</div>
