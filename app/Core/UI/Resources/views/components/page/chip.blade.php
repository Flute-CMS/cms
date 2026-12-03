@props(['href' => '#', 'active' => false, 'count' => null])
@php($active = filter_var($active, FILTER_VALIDATE_BOOLEAN))
<a {{ $attributes->merge(['class' => 'page-chip' . ($active ? ' is-active' : ''), 'href' => $href]) }} @if ($active) aria-current="true" @endif>{{ $slot }}@if ($count !== null)<span class="page-chip__count">{{ $count }}</span>@endif</a>
