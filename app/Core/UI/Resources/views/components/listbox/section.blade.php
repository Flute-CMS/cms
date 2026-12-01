@props(['label' => null])
<div {{ $attributes->merge(['class' => 'list-box-section']) }} role="group" @if($label) aria-label="{{ $label }}" @endif>@if($label)<div class="label" data-slot="heading">{{ $label }}</div>@endif{{ $slot }}</div>
