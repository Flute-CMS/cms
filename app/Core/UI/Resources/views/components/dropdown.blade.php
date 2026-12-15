@props(['id' => 'dropdown', 'label' => null, 'placement' => 'bottom-start', 'icon' => null])
@php
    // Nested <x-icon> would take the class from $attributes: keep the trigger's own copy.
    $trigger = $attributes;
    $attributes = new \Illuminate\View\ComponentAttributeBag();
@endphp
<button {{ $trigger->merge(['type' => 'button', 'class' => 'button button--secondary dropdown__trigger' . ($icon ? ' button--icon-only' : '')]) }} data-dropdown-open="{{ $id }}" aria-expanded="false" aria-controls="{{ $id }}" @if ($label) data-sheet-title="{{ $label }}" @endif @if ($icon) aria-label="{{ $label ?: $id }}" title="{{ $label ?: $id }}" @endif>@if ($icon)<x-icon :path="$icon" aria-hidden="true" />@else{{ $label ?: $id }}@endif</button>
<div id="{{ $id }}" class="dropdown__popover" data-dropdown="{{ $id }}" data-dropdown-placement="{{ $placement }}" role="menu" hidden><div class="dropdown__menu" data-slot="dropdown-menu">{{ $slot }}</div></div>
