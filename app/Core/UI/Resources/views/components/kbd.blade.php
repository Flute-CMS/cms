@props(['variant' => 'default', 'abbr' => null, 'title' => null])
@php($abbrTitle = $abbr ?? $title)
<kbd {{ $attributes->merge(['class' => 'kbd' . ((string) $variant === 'light' ? ' kbd--light' : '')]) }}><span class="kbd__content">@if($abbrTitle)<abbr class="kbd__abbr" title="{{ $abbrTitle }}">{{ $slot }}</abbr>@else{{ $slot }}@endif</span></kbd>
