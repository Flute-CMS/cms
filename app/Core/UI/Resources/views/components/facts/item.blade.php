@props(['label' => ''])
<div {{ $attributes->merge(['class' => 'facts__item']) }}><dt class="facts__label">{{ $label }}</dt><dd class="facts__value">{{ $slot }}</dd></div>
