@props(['label' => 'Menu', 'id' => null, 'name' => ''])
@php
    $menuCounter = ($GLOBALS['__fluteUiMenuCounter'] ?? 0) + 1;
    $GLOBALS['__fluteUiMenuCounter'] = $menuCounter;
    $menuId = $id ?: 'menu-' . substr(md5($label), 0, 8) . '-' . $menuCounter;
@endphp
<div {{ $attributes->merge(['class' => 'ui-menu']) }} data-ui-menu data-name="{{ $name }}">
    <button type="button" class="button button--secondary menu__trigger" data-menu-trigger aria-haspopup="menu" aria-controls="{{ $menuId }}" aria-expanded="false">{{ $label }}</button>
    {{-- Static data-placement: menu.css pins below trigger (dropdown flips via menu.js). --}}
    <div class="menu__popover popover" id="{{ $menuId }}" data-placement="bottom" role="menu" hidden><div class="menu">{{ $slot }}</div></div>
    @if($name !== '')<input type="hidden" name="{{ $name }}" data-menu-input>@endif
</div>
