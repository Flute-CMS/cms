@props(['name' => 'tab', 'active' => false])
@aware(['orientation' => 'horizontal'])
@php
    $name = preg_replace('/[^\w-]/', '_', (string) $name);
    $orientation = $orientation === 'vertical' ? 'vertical' : 'horizontal';
@endphp
<div id="tab__{{ $name }}" {{ $attributes->merge(['class' => 'tabs__panel']) }} role="tabpanel" aria-labelledby="tab-{{ $name }}" tabindex="0" data-orientation="{{ $orientation }}" @if(!filter_var($active, FILTER_VALIDATE_BOOLEAN)) hidden @endif>
    {{ $slot }}
</div>
