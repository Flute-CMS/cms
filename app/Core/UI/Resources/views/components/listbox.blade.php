@props(['label' => null])
<div {{ $attributes->merge(['class' => 'list-box']) }} role="listbox" @if($label) aria-label="{{ $label }}" @endif>{{ $slot }}</div>
